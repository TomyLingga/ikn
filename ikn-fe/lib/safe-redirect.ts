// Tujuan setelah login / ganti kata sandi dari parameter `?next=` atau `?redirect=` (bisa diisi siapa saja lewat tautan).
// Hanya path relatif di origin yang sama yang diterima; selain itu dipakai tujuan bawaan pemanggil.
// Ditolak: `//host`, `/\host`, garis miring terbalik di mana pun, karakter kontrol dan spasi (`/<TAB>/host`),
// varian terenkode (`%5C`, `%09`, `%2F%2F`), skema (`javascript:`, `https:`), dan origin lain setelah di-resolve.
// Modul ini murni (tanpa impor) agar bisa diuji `node scripts/check-safe-redirect.mjs`.

export type AdminRule = 'deny' | 'only' | 'allow';

export interface SafeRedirectOptions {
  /** 'deny' = tolak /admin (tujuan customer), 'only' = hanya /admin (tujuan admin), 'allow' = keduanya. Bawaan 'deny'. */
  admin?: AdminRule;
  /** Path yang tidak boleh jadi tujuan (mis. halaman itu sendiri); dicocokkan per segmen. */
  exclude?: string[];
  /** Origin pembanding; bawaan window.location.origin (browser) atau origin tetap (server). */
  origin?: string;
}

const SERVER_ORIGIN = 'http://same-origin.invalid';
const MAX_LENGTH = 2048;
const BACKSLASH = 0x5c;
const WHITESPACE = /\s/; // termasuk spasi Unicode: U+00A0, U+2028, U+2029, U+FEFF

// Karakter kontrol C0/C1, DEL, spasi apa pun, dan garis miring terbalik. Browser membuang TAB/LF/CR dari URL dan
// membaca `\` sebagai `/`, sehingga `/<TAB>/evil.com` dan `/\evil.com` menjadi `//evil.com`.
function hasUnsafeChar(value: string): boolean {
  for (const ch of value) {
    const code = ch.codePointAt(0) ?? 0;
    if (code <= 0x20 || (code >= 0x7f && code <= 0xa0) || code === BACKSLASH || WHITESPACE.test(ch)) return true;
  }
  return false;
}

function decodeAll(value: string): string | null {
  let current = value;
  // Encode berlapis (%252F%252F) dibuka sampai stabil; maksimal beberapa putaran.
  for (let i = 0; i < 4; i += 1) {
    let decoded: string;
    try {
      decoded = decodeURIComponent(current);
    } catch {
      return null;
    }
    if (decoded === current) return current;
    current = decoded;
  }
  return null;
}

function underPath(pathname: string, base: string): boolean {
  const lower = pathname.toLowerCase();
  const prefix = base.toLowerCase().replace(/\/+$/, '');
  return lower === prefix || lower.startsWith(`${prefix}/`);
}

/** Path aman (pathname + search + hash, sudah dinormalkan) atau null bila ditolak. */
export function safeRedirectPath(value: string | null | undefined, options: SafeRedirectOptions = {}): string | null {
  if (typeof value !== 'string' || value === '' || value.length > MAX_LENGTH) return null;
  if (!value.startsWith('/') || value.startsWith('//')) return null;
  if (hasUnsafeChar(value)) return null;

  // Bagian path (sebelum ? dan #) diperiksa juga setelah di-decode: %2F%2F, %5C, %09, dst.
  const rawPath = value.split(/[?#]/, 1)[0] ?? '';
  const decodedPath = decodeAll(rawPath);
  if (decodedPath === null || !decodedPath.startsWith('/') || decodedPath.includes('//') || hasUnsafeChar(decodedPath)) return null;

  const origin = options.origin ?? (typeof window !== 'undefined' && window.location?.origin ? window.location.origin : SERVER_ORIGIN);
  let url: URL;
  let base: URL;
  try {
    base = new URL(`${origin}/`);
    url = new URL(value, base);
  } catch {
    return null;
  }
  if (url.origin !== base.origin || url.username || url.password) return null;

  const pathname = decodeAll(url.pathname) ?? url.pathname;
  const admin = options.admin ?? 'deny';
  const isAdmin = underPath(pathname, '/admin');
  if (admin === 'deny' && isAdmin) return null;
  if (admin === 'only' && !isAdmin) return null;
  if (options.exclude?.some((path) => underPath(pathname, path))) return null;

  return `${url.pathname}${url.search}${url.hash}`;
}

/** Seperti safeRedirectPath, tetapi mengembalikan `fallback` bila ditolak. */
export function safeRedirect(value: string | null | undefined, fallback: string, options: SafeRedirectOptions = {}): string {
  return safeRedirectPath(value, options) ?? fallback;
}
