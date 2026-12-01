/**
 * Pola nomor invoice/proforma per kategori (ASUMSI A-113), cermin `App\Services\Commerce\DocumentNumberTemplate` di API
 * untuk pratinjau dan validasi di form kategori. Server tetap pemeriksa terakhir.
 * Token: {urut} (nomor urut, minimal 3 digit), {romawi} (bulan Romawi), {bulan} (bulan 2 digit), {tahun} (4 digit).
 */

export const NUMBER_TOKENS = ['urut', 'romawi', 'bulan', 'tahun'] as const;
export type NumberToken = (typeof NUMBER_TOKENS)[number];

export const ROMAN_MONTHS = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

/** Panjang maksimum nomor yang dihasilkan (kolom nomor invoice/proforma). */
export const MAX_RENDERED = 64;
export const MAX_TEMPLATE = 100;

export type TemplateError = 'required' | 'too_long' | 'unknown_token' | 'invalid_characters' | 'sequence_count' | 'year_required' | 'sequence_separator';

const TOKEN_RE = /\{(urut|romawi|bulan|tahun)\}/g;

/** Kode galat pola, atau null bila sah (aturan sama dengan server). */
export function templateError(template: string): TemplateError | null {
  if (template.trim() === '') return 'required';
  if (template.length > MAX_TEMPLATE) return 'too_long';
  const tokens = template.match(/\{([^{}]*)\}/g) || [];
  if (tokens.some((token) => !(NUMBER_TOKENS as readonly string[]).includes(token.slice(1, -1)))) return 'unknown_token';
  const literal = template.replace(TOKEN_RE, '');
  if (literal.includes('{') || literal.includes('}')) return 'unknown_token';
  if (!/^[A-Za-z0-9/._ -]*$/.test(literal)) return 'invalid_characters';
  if ((template.match(/\{urut\}/g) || []).length !== 1) return 'sequence_count';
  if (!template.includes('{tahun}')) return 'year_required';
  // {urut} menempel ke angka membuat seri antarkategori bercampur di server.
  const [head, tail] = template.replace(/\{bulan\}/g, '12').replace(/\{tahun\}/g, '2026').replace(/\{romawi\}/g, 'XII').split('{urut}') as [string, string];
  if (/\d$/.test(head) || /^\d/.test(tail)) return 'sequence_separator';
  const worst = template.replace(/\{urut\}/g, '999999').replace(/\{romawi\}/g, 'VIII').replace(/\{bulan\}/g, '12').replace(/\{tahun\}/g, '2026');
  if (worst.length > MAX_RENDERED) return 'too_long';
  return null;
}

export function templateErrorText(error: TemplateError, lang: 'id' | 'en'): string {
  const id: Record<TemplateError, string> = {
    required: 'Wajib diisi.',
    too_long: 'Terlalu panjang: nomor yang dihasilkan maksimal 64 karakter.',
    unknown_token: 'Hanya token {urut}, {romawi}, {bulan}, dan {tahun} yang bisa dipakai.',
    invalid_characters: 'Hanya huruf, angka, spasi, dan tanda . / _ -.',
    sequence_count: 'Harus memuat tepat satu {urut}.',
    year_required: 'Harus memuat {tahun}.',
    sequence_separator: '{urut} harus diapit tanda pemisah atau huruf, bukan angka, {bulan}, atau {tahun}.',
  };
  const en: Record<TemplateError, string> = {
    required: 'Required.',
    too_long: 'Too long: the resulting number may be at most 64 characters.',
    unknown_token: 'Only the tokens {urut}, {romawi}, {bulan} and {tahun} can be used.',
    invalid_characters: 'Only letters, digits, spaces and . / _ -.',
    sequence_count: 'Must contain exactly one {urut}.',
    year_required: 'Must contain {tahun}.',
    sequence_separator: '{urut} must sit next to a separator or a letter, not a digit, {bulan} or {tahun}.',
  };
  return (lang === 'en' ? en : id)[error];
}

/** Pola memuat token bulan: nomor urut mulai lagi dari 001 tiap bulan; tanpa bulan = per tahun. */
export function hasMonthToken(template: string): boolean {
  return template.includes('{romawi}') || template.includes('{bulan}');
}

export function padSequence(sequence: number): string {
  return String(Math.max(1, Math.floor(sequence))).padStart(3, '0');
}

/** Nomor contoh untuk tanggal dan nomor urut tertentu. */
export function renderTemplate(template: string, sequence: number, date: Date = new Date()): string {
  return template
    .replace(/\{urut\}/g, padSequence(sequence))
    .replace(/\{romawi\}/g, ROMAN_MONTHS[date.getMonth()] ?? '')
    .replace(/\{bulan\}/g, String(date.getMonth() + 1).padStart(2, '0'))
    .replace(/\{tahun\}/g, String(date.getFullYear()));
}
