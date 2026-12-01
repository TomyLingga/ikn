// Angka → kata Bahasa Inggris untuk baris "(IN USD: ... ONLY)" di dokumen ekspor (ASUMSI A-113).

const ONES = ['', 'ONE', 'TWO', 'THREE', 'FOUR', 'FIVE', 'SIX', 'SEVEN', 'EIGHT', 'NINE', 'TEN', 'ELEVEN', 'TWELVE', 'THIRTEEN', 'FOURTEEN', 'FIFTEEN', 'SIXTEEN', 'SEVENTEEN', 'EIGHTEEN', 'NINETEEN'];
const TENS = ['', '', 'TWENTY', 'THIRTY', 'FORTY', 'FIFTY', 'SIXTY', 'SEVENTY', 'EIGHTY', 'NINETY'];

function below1000(n: number): string {
  const parts: string[] = [];
  const hundreds = Math.floor(n / 100);
  const rest = n % 100;
  if (hundreds) parts.push(`${ONES[hundreds]} HUNDRED`);
  if (rest >= 20) parts.push(`${TENS[Math.floor(rest / 10)]}${rest % 10 ? ` ${ONES[rest % 10]}` : ''}`);
  else if (rest > 0) parts.push(ONES[rest] ?? '');
  return parts.join(' ');
}

/** englishWords(8300) → "EIGHT THOUSAND THREE HUNDRED". */
export function englishWords(value: number): string {
  let n = Math.floor(Math.abs(value));
  if (n === 0) return 'ZERO';
  const scales: [number, string][] = [
    [1_000_000_000_000, 'TRILLION'],
    [1_000_000_000, 'BILLION'],
    [1_000_000, 'MILLION'],
    [1_000, 'THOUSAND'],
  ];
  const parts: string[] = [];
  for (const [size, name] of scales) {
    const count = Math.floor(n / size);
    if (count) {
      parts.push(`${below1000(count)} ${name}`);
      n %= size;
    }
  }
  if (n) parts.push(below1000(n));
  return parts.join(' ');
}

/** usdWords(830050) → "EIGHT THOUSAND THREE HUNDRED AND CENTS FIFTY ONLY" (masukan dalam sen). */
export function usdWords(minor: number): string {
  const total = Math.round(Math.abs(minor));
  const dollars = Math.floor(total / 100);
  const cents = total % 100;
  return `${englishWords(dollars)}${cents ? ` AND CENTS ${englishWords(cents)}` : ''} ONLY`;
}
