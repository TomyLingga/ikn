// Permintaan penawaran harga (RFQ) dan permintaan sampel (ASUMSI A-100, A-101): tipe, label status, dan helper bersama
// untuk formulir publik/portal, halaman lacak, portal "Permintaan saya", dan panel admin.
import type { I18n } from '@/lib/cms';
import type { Currency, Lang, Tone } from '@/lib/types';

export type RequestKind = 'rfq' | 'sample';

/**
 * Status RFQ. Agen penawaran harga menambah status baru di sini (mis. quoted, accepted, ordered) bersama
 * `QuoteRequest::STATUSES/TRANSITIONS` di API dan labelnya di `REQUEST_STATUS_LABELS`.
 */
export type QuoteRequestStatus = 'new' | 'in_progress' | 'quoted' | 'accepted' | 'ordered' | 'closed' | 'cancelled';
export type SampleRequestStatus = 'new' | 'approved' | 'rejected' | 'shipped' | 'delivered' | 'cancelled';
export type RequestStatus = QuoteRequestStatus | SampleRequestStatus;
export type ShippingPayer = 'ikn' | 'customer';
export type ContactStatus = 'new' | 'in_progress' | 'done';

export const QUOTE_REQUEST_STATUSES: QuoteRequestStatus[] = ['new', 'in_progress', 'quoted', 'accepted', 'ordered', 'closed', 'cancelled'];
export const SAMPLE_REQUEST_STATUSES: SampleRequestStatus[] = ['new', 'approved', 'rejected', 'shipped', 'delivered', 'cancelled'];
export const CONTACT_STATUSES: ContactStatus[] = ['new', 'in_progress', 'done'];

/** Alamat permintaan. Indonesia: kode provinsi + kabupaten/kota (nama diisi server); negara lain: teks bebas. */
export interface RequestAddress {
  countryCode: string;
  provinceCode: string | null;
  regencyCode: string | null;
  province: string | null;
  city: string | null;
  addressLine: string;
  postalCode: string | null;
  lat: number | null;
  lng: number | null;
}

export interface RequestItemInput {
  productId: number | null;
  /** RFQ saja; sampel tidak mengirim jumlah (ditentukan tim IKN saat menyetujui, ASUMSI A-112). */
  quantity: number;
  specNote: string;
}

/** Blok data pemohon bersama RFQ dan sampel. */
export interface RequesterInput {
  companyName: string;
  businessType: string;
  businessTypeOther: string;
  companyAddress: RequestAddress;
  picName: string;
  picPhone: string;
  picEmail: string;
  remark: string;
}

export interface RequestItem {
  id: number;
  productId: number | null;
  productSlug: string | null;
  productName: I18n;
  /** Jumlah dari pemohon. Sampel: null, kecuali data lama sebelum ASUMSI A-112. */
  quantity: number | null;
  unit: string | null;
  specNote: string | null;
  /** Sampel: jumlah dan satuan yang disetujui tim IKN (null sebelum disetujui). */
  approvedQuantity?: number | null;
  approvedUnit?: string | null;
}

export interface RequestHistoryEntry {
  id: number;
  fromStatus: string | null;
  toStatus: string;
  note: string | null;
  actorType: 'admin' | 'customer' | 'guest' | 'system';
  actorName: string | null;
  meta: Record<string, unknown> | null;
  /** Berkas yang dilampirkan admin pada perubahan status ini (mis. Delivery Order, ASUMSI A-112). */
  attachments?: RequestAttachment[];
  createdAt: string;
}

export interface RequestAttachment {
  id: number;
  url: string;
  mime: string;
  size: number;
  originalName: string;
}

export interface RequestSummary {
  number: string;
  kind: RequestKind;
  status: RequestStatus;
  companyName: string;
  businessType: string;
  picName: string;
  picEmail: string;
  countryCode: string | null;
  city: string | null;
  itemCount: number;
  items: { productName: I18n; quantity: number | null; unit: string | null; approvedQuantity?: number | null; approvedUnit?: string | null }[];
  isGuest: boolean;
  createdAt: string;
  statusChangedAt: string | null;
  shippingPayer?: ShippingPayer | null;
}

export interface RequestDetail {
  number: string;
  kind: RequestKind;
  status: RequestStatus;
  companyName: string;
  businessType: string;
  businessTypeOther: string | null;
  businessTypeLabel: I18n;
  companyAddress: RequestAddress;
  picName: string;
  picPhone: string;
  picEmail: string;
  remark: string | null;
  items: RequestItem[];
  history: RequestHistoryEntry[];
  createdAt: string;
  statusChangedAt: string | null;
  attachment?: RequestAttachment | null;
  shippingSameAsCompany?: boolean;
  shippingAddress?: RequestAddress;
  shippingPayer?: ShippingPayer | null;
  decisionNote?: string | null;
  courier?: string | null;
  trackingNumber?: string | null;
  shippedAt?: string | null;
  deliveredAt?: string | null;
  // Hanya admin.
  locale?: string;
  user?: { id: number; name: string; email: string } | null;
  source?: Record<string, unknown> | null;
  allowedTransitions?: RequestStatus[];
  // Penawaran harga RFQ (ASUMSI A-106): semua putaran terbaru dulu + putaran berjalan.
  offers?: RfqOffer[];
  activeOffer?: RfqOffer | null;
  /** Mode pemohon. */
  offerAccess?: RfqOfferAccess;
  /** Hanya admin. */
  offerDefaults?: RfqOfferDefaults;
}

// ---- Penawaran harga dari RFQ (ASUMSI A-106) ----

export type RfqOfferStatus = 'proposed' | 'accepted' | 'rejected' | 'countered' | 'superseded' | 'expired' | 'ordered';

export interface RfqOfferLine {
  id: number;
  productId: number | null;
  productSlug: string | null;
  productCode: string | null;
  productName: I18n;
  unit: string | null;
  categoryId: number | null;
  qty: number;
  /** Satuan terkecil mata uang penawaran (IDR rupiah, USD sen). */
  unitPrice: number;
  lineTotal: number;
  note: string | null;
}

export interface RfqOffer {
  id: number;
  round: number;
  proposedBy: 'admin' | 'customer';
  currency: Currency;
  categoryId: number | null;
  lines: RfqOfferLine[];
  subtotal: number;
  note: string | null;
  responseNote: string | null;
  validUntil: string | null;
  status: RfqOfferStatus;
  expired: boolean;
  /** Hanya panel admin. */
  createdBy: { id: number; name: string } | null;
  createdAt: string;
  respondedAt: string | null;
  acceptedAt: string | null;
  orderedAt: string | null;
  orderNumber: string | null;
}

/** Hak viewer menjawab penawaran (mode pemohon). */
export interface RfqOfferAccess {
  canRespond: boolean;
  reason: 'login_required' | 'email_mismatch' | 'not_active' | 'not_verified' | 'currency_mismatch' | null;
  email: string;
  accountCurrency: Currency | null;
}

export interface RfqOfferDefaultLine {
  productId: number;
  productSlug: string;
  productCode: string | null;
  productName: I18n;
  unit: string | null;
  categoryId: number | null;
  categoryName: I18n | null;
  qty: number;
  unitPrice: number | null;
  note: string | null;
}

/** Isian awal form penawaran admin. */
export interface RfqOfferDefaults {
  currency: Currency | null;
  currencyLocked: boolean;
  /** Setting commerce: false = semua baris wajib dari satu pabrik asal (422 MIXED_FACTORIES). */
  allowMultiFactoryOrders?: boolean;
  customer: { id: number; name: string; email: string; status: string; market: string } | null;
  validDays: number;
  maxDays: number;
  lines: RfqOfferDefaultLine[];
}

export const RFQ_OFFER_STATUS_LABELS: Record<RfqOfferStatus, I18n> = {
  proposed: { id: 'Menunggu jawaban', en: 'Awaiting reply' },
  accepted: { id: 'Disetujui', en: 'Accepted' },
  rejected: { id: 'Ditolak', en: 'Rejected' },
  countered: { id: 'Dibalas', en: 'Countered' },
  superseded: { id: 'Diganti', en: 'Replaced' },
  expired: { id: 'Kedaluwarsa', en: 'Expired' },
  ordered: { id: 'Sudah dipesan', en: 'Ordered' },
};

export const RFQ_OFFER_STATUS_TONES: Record<RfqOfferStatus, Tone> = {
  proposed: 'warn',
  accepted: 'ok',
  rejected: 'bad',
  countered: 'info',
  superseded: 'info',
  expired: 'bad',
  ordered: 'ok',
};

/** Checkout penawaran yang diterima: halaman checkout portal dengan item dan harga terkunci. */
export function offerCheckoutHref(offerId: number, rfqNumber: string): string {
  return `/dashboard/checkout?offer=${offerId}&rfq=${encodeURIComponent(rfqNumber)}`;
}

export interface BusinessType {
  code: string;
  label: I18n;
}

export interface RequestConfig {
  businessTypes: BusinessType[];
  maxItems: number;
  attachmentMimes: string[];
  attachmentMaxKb: number;
}

/** Cadangan bila GET /requests/config gagal; wajib sama dengan config/requests.php. */
export const DEFAULT_BUSINESS_TYPES: BusinessType[] = [
  { code: 'manufacturer', label: { id: 'Manufaktur', en: 'Manufacturer' } },
  { code: 'distributor', label: { id: 'Distributor / Trader', en: 'Distributor / Trader' } },
  { code: 'contractor', label: { id: 'Kontraktor', en: 'Contractor' } },
  { code: 'plantation', label: { id: 'Perkebunan', en: 'Plantation' } },
  { code: 'mining', label: { id: 'Pertambangan', en: 'Mining' } },
  { code: 'government', label: { id: 'Pemerintah / BUMN', en: 'Government / SOE' } },
  { code: 'other', label: { id: 'Lainnya', en: 'Other' } },
];

export const REQUEST_KIND_LABELS: Record<RequestKind, I18n> = {
  rfq: { id: 'Permintaan penawaran', en: 'Quote request' },
  sample: { id: 'Permintaan sampel', en: 'Sample request' },
};

const STATUS_LABELS: Record<RequestKind, Record<string, I18n>> = {
  rfq: {
    new: { id: 'Baru', en: 'New' },
    in_progress: { id: 'Diproses', en: 'In progress' },
    quoted: { id: 'Penawaran dikirim', en: 'Offer sent' },
    accepted: { id: 'Penawaran disetujui', en: 'Offer accepted' },
    ordered: { id: 'Sudah dipesan', en: 'Ordered' },
    closed: { id: 'Selesai', en: 'Closed' },
    cancelled: { id: 'Dibatalkan', en: 'Cancelled' },
  },
  sample: {
    new: { id: 'Baru', en: 'New' },
    approved: { id: 'Disetujui', en: 'Approved' },
    rejected: { id: 'Ditolak', en: 'Rejected' },
    shipped: { id: 'Dikirim', en: 'Shipped' },
    delivered: { id: 'Diterima', en: 'Delivered' },
    cancelled: { id: 'Dibatalkan', en: 'Cancelled' },
  },
};

const STATUS_TONES: Record<string, Tone> = {
  new: 'warn',
  in_progress: 'info',
  quoted: 'info',
  accepted: 'ok',
  ordered: 'ok',
  approved: 'info',
  shipped: 'info',
  closed: 'ok',
  delivered: 'ok',
  rejected: 'bad',
  cancelled: 'bad',
};

export function requestStatusLabel(kind: RequestKind, status: string, lang: Lang): string {
  const label = STATUS_LABELS[kind]?.[status];
  return label ? label[lang] || label.id : status;
}

export function requestStatusTone(status: string): Tone {
  return STATUS_TONES[status] ?? 'info';
}

export const CONTACT_STATUS_LABELS: Record<ContactStatus, I18n> = {
  new: { id: 'Baru', en: 'New' },
  in_progress: { id: 'Diproses', en: 'In progress' },
  done: { id: 'Selesai', en: 'Done' },
};

export const CONTACT_STATUS_TONES: Record<ContactStatus, Tone> = { new: 'warn', in_progress: 'info', done: 'ok' };

export const SHIPPING_PAYER_LABELS: Record<ShippingPayer, I18n> = {
  ikn: { id: 'Ditanggung PT IKN', en: 'Paid by PT IKN' },
  customer: { id: 'Ditanggung pemohon', en: 'Paid by the requester' },
};

export function requestKindFromNumber(number: string): RequestKind | null {
  const prefix = number.trim().toUpperCase().split('-')[0];
  if (prefix === 'RFQ') return 'rfq';
  if (prefix === 'SMP') return 'sample';
  return null;
}

export function emptyAddress(countryCode = 'ID'): RequestAddress {
  return { countryCode, provinceCode: null, regencyCode: null, province: null, city: null, addressLine: '', postalCode: null, lat: null, lng: null };
}

export function emptyRequester(): RequesterInput {
  return {
    companyName: '',
    businessType: '',
    businessTypeOther: '',
    companyAddress: emptyAddress(),
    picName: '',
    picPhone: '',
    picEmail: '',
    remark: '',
  };
}

/** "Jl. ..., Kota Medan, Sumatera Utara, 20242, Indonesia". */
export function addressText(address: RequestAddress | null | undefined, country = ''): string {
  if (!address) return '';
  return [address.addressLine, address.city, address.province, address.postalCode, country || address.countryCode]
    .filter((part) => part != null && String(part).trim() !== '')
    .join(', ');
}

/** Payload alamat yang dikirim: Indonesia tanpa teks provinsi/kota (diisi server), negara lain tanpa kode wilayah. */
export function addressPayload(address: RequestAddress): RequestAddress {
  const isIndonesia = address.countryCode === 'ID';
  return {
    ...address,
    provinceCode: isIndonesia ? address.provinceCode : null,
    regencyCode: isIndonesia ? address.regencyCode : null,
    province: isIndonesia ? null : (address.province || '').trim() || null,
    city: isIndonesia ? null : (address.city || '').trim() || null,
    addressLine: address.addressLine.trim(),
    postalCode: (address.postalCode || '').trim() || null,
  };
}

/** Tautan formulir: di portal customer tetap di /dashboard, di situs publik /permintaan/... */
export function requestFormHref(kind: RequestKind, portal: boolean, productSlug?: string | null): string {
  const base = portal ? '/dashboard/permintaan' : '/permintaan';
  const path = `${base}/${kind === 'rfq' ? 'penawaran' : 'sampel'}`;
  return productSlug ? `${path}?product=${encodeURIComponent(productSlug)}` : path;
}

export function requestTrackHref(portal: boolean, number?: string): string {
  if (portal) return number ? `/dashboard/permintaan/${number}` : '/dashboard/permintaan';
  return '/permintaan';
}

export function formatQuantity(value: number, lang: Lang): string {
  return new Intl.NumberFormat(lang === 'en' ? 'en-US' : 'id-ID', { maximumFractionDigits: 2 }).format(value);
}

/**
 * Teks jumlah satu baris permintaan untuk daftar dan ringkasan. Sampel (ASUMSI A-112): jumlah disetujui tim IKN;
 * sebelum disetujui "Ditentukan tim IKN"; jumlah dari pemohon hanya ada di data lama dan diberi keterangan.
 */
export function itemQuantityText(
  kind: RequestKind,
  item: { quantity: number | null; unit: string | null; approvedQuantity?: number | null; approvedUnit?: string | null },
  lang: Lang,
): string {
  if (kind === 'sample') {
    if (item.approvedQuantity != null) return `${formatQuantity(item.approvedQuantity, lang)} ${item.approvedUnit || item.unit || ''}`.trim();
    if (item.quantity != null) return `${`${formatQuantity(item.quantity, lang)} ${item.unit || ''}`.trim()} (${lang === 'en' ? 'requested, old data' : 'diminta, data lama'})`;
    return lang === 'en' ? 'Set by PT IKN' : 'Ditentukan tim IKN';
  }
  return item.quantity != null ? `${formatQuantity(item.quantity, lang)} ${item.unit || ''}`.trim() : '-';
}
