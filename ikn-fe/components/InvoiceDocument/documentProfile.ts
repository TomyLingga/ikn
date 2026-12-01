import type { SiteData } from '@/lib/cms';
import type { CommerceConfig, InvoiceStyle, Order } from '@/lib/types';

export interface DocumentProfile {
  style: InvoiceStyle;
  headerImage: string;
  footerImage: string;
  showFooter: boolean;
  signerName: string;
  signerTitle: string;
}

/**
 * Data cetakan per kategori order (ASUMSI A-113): format invoice lokal, kop/kaki gambar kategori (kosong = Pengaturan
 * Situs, A-83), tampil/tidaknya kaki halaman, dan penanda tangan (kategori, lalu Pengaturan Checkout). Order lama tanpa
 * `invoiceProfile` memakai pengaturan umum.
 */
export function documentProfile(order: Order, site: SiteData, config: CommerceConfig | null): DocumentProfile {
  const profile = order.invoiceProfile;
  return {
    style: profile?.style ?? 'sp',
    headerImage: profile?.headerImage?.url || site.settings.invoice?.header_image?.url || '',
    footerImage: profile?.footerImage?.url || site.settings.invoice?.footer_image?.url || '',
    showFooter: profile?.showFooter ?? true,
    signerName: (profile ? profile.signerName : config?.invoice?.signerName) || '',
    signerTitle: (profile ? profile.signerTitle : config?.invoice?.signerTitle) || '',
  };
}

const MONTHS_ID = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
const MONTHS_EN_SHORT = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

/** Tanggal polos YYYY-MM-DD dibaca apa adanya; ISO ber-offset dibaca di zona aplikasi (WIB). */
function parts(value: string | null | undefined): { d: number; m: number; y: number } | null {
  if (!value) return null;
  const plain = value.match(/^(\d{4})-(\d{2})-(\d{2})$/);
  if (plain) return { y: Number(plain[1]), m: Number(plain[2]) - 1, d: Number(plain[3]) };
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return null;
  const local = new Date(date.getTime() + 7 * 3600 * 1000);
  return { y: local.getUTCFullYear(), m: local.getUTCMonth(), d: local.getUTCDate() };
}

/** "07 April 2026" */
export function longDateId(value: string | null | undefined): string {
  const p = parts(value);
  return p ? `${String(p.d).padStart(2, '0')} ${MONTHS_ID[p.m]} ${p.y}` : '';
}

/** "09-03-2026" (format "Tgl." invoice barang karet) */
export function shortDateId(value: string | null | undefined): string {
  const p = parts(value);
  return p ? `${String(p.d).padStart(2, '0')}-${String(p.m + 1).padStart(2, '0')}-${p.y}` : '';
}

/** "13-Nov-26" (format dokumen ekspor klien) */
export function shortDateEn(value: string | null | undefined): string {
  const p = parts(value);
  return p ? `${p.d}-${MONTHS_EN_SHORT[p.m]}-${String(p.y).slice(-2)}` : '';
}

/** "Nov-26" (bulan muat di proforma) */
export function monthYearEn(value: string | null | undefined): string {
  const p = parts(value);
  return p ? `${MONTHS_EN_SHORT[p.m]}-${String(p.y).slice(-2)}` : '';
}
