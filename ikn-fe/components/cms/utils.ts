// Helpers and content shapes shared by the CMS section renderers.
// Pure functions only (no React) so both RSC pages and client components can import them.

import type { Metadata } from 'next';
import type { BreadcrumbItem } from '@/components/Breadcrumb';
import type { I18n, MediaSummary, MenuNode, PageData } from '@/lib/cms';
import { tr } from '@/lib/cms';
import { buildMetadata } from '@/lib/seo';
import type { IconName, Lang } from '@/lib/types';

// ---------------------------------------------------------------- Section content shapes
// Field names mirror ikn-api/app/Services/Cms/SectionDefinitions.php.

export interface I18nItem {
  text: I18n;
}

export interface PageHeaderContent {
  label: I18n;
  title: I18n;
  lead: I18n;
  breadcrumb: boolean;
  // Slideshow foto/video (fade): kosong = tata letak teks saja; video berjalan sepanjang durasinya.
  layout?: 'split' | 'cover' | string;
  media?: { file: MediaSummary | null; caption: I18n }[];
  interval?: number | null; // detik per foto
}

export interface HeroSlideItem {
  image: MediaSummary | null;
  alt: I18n;
}

export interface HeroMetaItem {
  text: I18n;
  color?: string; // #rrggbb; kosong = warna bawaan tema
  style?: 'plain' | 'green' | string; // konten lama sebelum migrasi
}

export interface HeroButtonItem {
  label: I18n;
  url: string;
  style: 'solid' | 'outline' | string;
  profile_document?: boolean;
  new_tab?: boolean;
}

export interface HeroContent {
  meta: HeroMetaItem[];
  title: I18n;
  subtitle: I18n;
  buttons?: HeroButtonItem[];
  slides: HeroSlideItem[];
  // Tata letak kisi layar penuh (2026-11-04).
  layout?: 'classic' | 'grid' | '';
  video?: MediaSummary | null;
  overlay?: number | null;
  stats?: { value: string; label: I18n }[];
  card_title?: I18n;
  card_note?: I18n;
  card_image?: MediaSummary | null;
  video_id?: string;
  corner_text?: I18n;
  corner_image?: MediaSummary | null;
  videos?: { file: MediaSummary | null }[];
  links?: { title: I18n; note?: I18n; image?: MediaSummary | null; url: string }[];
  tile_map?: boolean;
  tile_label?: I18n;
  locations?: { name: I18n; note?: I18n; geo?: { lat: number | null; lng: number | null } | null }[];
  // Konten lama (sebelum migrasi ke daftar tombol).
  primary_label?: I18n;
  primary_url?: string;
  secondary_label?: I18n;
  secondary_url?: string;
}

export interface MarqueeContent {
  items: { text: string }[];
}

export interface StatsContent extends SectionHeadContent {
  items: { value: string; unit: string; label: I18n }[];
}

export interface CapabilitiesContent {
  label: I18n;
  heading: I18n;
  items: { icon: string; title: I18n; body: I18n }[];
}

export interface ProductHighlightsContent {
  label: I18n;
  heading: I18n;
  link_label: I18n;
  link_url: string;
  items: {
    image?: MediaSummary | null;
    code: string;
    name: string;
    kind: string;
    summary: I18n;
    /** Opsional: daftar singkat aplikasi utama dan karakteristik di kartu. */
    applications?: I18nItem[];
    features?: I18nItem[];
    url: string;
  }[];
}

export interface VideoGalleryContent {
  label: I18n;
  heading: I18n;
  videos: { youtube_id: string; title: I18n; desc: I18n }[];
}

export interface CtaContent {
  label: I18n;
  title: I18n;
  body?: I18n;
  button_label: I18n;
  button_url: string;
  secondary_label?: I18n;
  secondary_url?: string;
  background?: MediaSummary | null;
  /** Kekuatan foto latar 0-100 (2026-11-04); kosong = penuh. */
  bg_opacity?: number | null;
}

export interface TextVisualContent {
  label: I18n;
  heading: I18n;
  body: I18n;
  button_label: I18n;
  button_url: string;
  // Foto opsional; tanpa foto tampil panel tema berisi visual_label + visual_mark.
  image?: MediaSummary | null;
  image_alt?: I18n;
  image_side?: 'right' | 'left' | string;
  visual_label: string;
  visual_mark: string;
}

export interface TimelineContent {
  label: I18n;
  heading: I18n;
  /** `name` (di atas pin) dan `products` opsional; konten lama hanya year/title/body. */
  /** `media` opsional (gambar atau video singkat) tampil di atas kotak uraian. */
  items: { year: string; name?: I18n; title: I18n; body: I18n; products?: I18n; media?: MediaSummary | null }[];
  /** Posisi awal geser: oldest (bawaan, mulai di kiri) atau newest (track digulir ke ujung kanan saat dimuat). Urutan tetap lama → baru. */
  start?: 'oldest' | 'newest';
}

export interface VisionMissionContent {
  label: I18n;
  heading: I18n;
  vision_tag: I18n;
  vision: I18n;
  mission_tag: I18n;
  missions: I18nItem[];
  /** Frasa di dalam visi yang diberi garis lengkung (opsional). */
  vision_highlight?: I18n;
  /** Kalimat pendek di samping judul misi (opsional). */
  mission_lead?: I18n;
}

export interface ValuesContent {
  label: I18n;
  heading: I18n;
  /** Pengantar di samping judul (opsional). */
  lead?: I18n;
  items: { title: I18n; body: I18n }[];
}

export interface ContactInfoContent {
  locations: { name: I18n; address: string; phones: { number: string }[]; geo?: { lat: number | null; lng: number | null } | null }[];
  emails: { address: string }[];
  social: { label: string; handle: string; url: string; icon?: MediaSummary | null }[];
  background?: MediaSummary | null;
  bg_opacity?: number | null;
}

// Titik peta dari lokasi kontak yang punya koordinat (Kontak: semua; footer: lokasi pertama).
export interface MapPoint {
  name: string;
  address: string;
  lat: number;
  lng: number;
}

export function contactMapPoints(content: Pick<ContactInfoContent, 'locations'>, lang: Lang): MapPoint[] {
  return asList<ContactInfoContent['locations'][number]>(content.locations).flatMap((loc) => {
    const lat = loc.geo?.lat;
    const lng = loc.geo?.lng;
    if (typeof lat !== 'number' || typeof lng !== 'number' || !Number.isFinite(lat) || !Number.isFinite(lng)) return [];
    return [{ name: tr(loc.name, lang), address: asText(loc.address), lat, lng }];
  });
}

export function mapsUrl(lat: number, lng: number): string {
  return `https://www.google.com/maps?q=${lat},${lng}`;
}

// org_chart: daftar simpul datar (key, parent) yang dirakit FE menjadi pohon.
export interface OrgChartContent {
  label: I18n;
  heading: I18n;
  lead: I18n;
  expand_depth: number | null;
  nodes: { key: string; parent: string; title: I18n; holder: string; level?: string }[];
}

// link_cards: kisi kartu berikon menuju halaman lain.
export interface LinkCardsContent {
  label: I18n;
  heading: I18n;
  lead: I18n;
  items: { icon: string; title: I18n; body: I18n; url: string; link_label: I18n }[];
}

// contact_summary: teks sendiri, data kontak dari halaman Kontak (useSite().contact).
export interface ContactSummaryContent {
  label: I18n;
  heading: I18n;
  lead: I18n;
  button_label: I18n;
  button_url: string;
}

export interface FormContent {
  label: I18n;
  success_title: I18n;
  success_body: I18n;
}

// Label/judul opsional (SecHead) untuk section yang berdiri di halaman satu-halaman (Keberlanjutan, Bisnis).
export interface SectionHeadContent {
  label?: I18n;
  heading?: I18n;
}

export interface PillarsContent extends SectionHeadContent {
  items: { key: string; icon: string; title: I18n; body: I18n; points: I18nItem[] }[];
}

export interface InfoBlocksContent extends SectionHeadContent {
  blocks: { label: I18n; body: I18n; points: I18nItem[] }[];
}

export interface CustomerLogosContent extends SectionHeadContent {
  lead: I18n;
  /** grid (bawaan) atau marquee (kartu berjalan). */
  layout?: '' | 'grid' | 'marquee';
  /** Bawaan true; false = nama pelanggan saja (chip teks, tanpa gambar logo). */
  show_logos?: boolean;
  /** Tombol opsional di bawah daftar (mis. ke /kemitraan). */
  cta_label?: I18n;
  cta_url?: string;
}

export interface EmptyTextContent extends SectionHeadContent {
  empty_text: I18n;
}

export interface GalleryContent extends EmptyTextContent {
  photos_label: I18n;
  videos_label: I18n;
}

export interface RichTextContent {
  label: I18n;
  heading: I18n;
  body: I18n;
}

// ---- Tipe tambahan (2026-09-30) ----

export interface LatestNewsContent extends SectionHeadContent {
  count?: number | null; // 1-6, bawaan 3
  link_label?: I18n;
  link_url?: string;
}

export interface IconFeaturesContent extends SectionHeadContent {
  lead?: I18n;
  columns?: '' | 'auto' | '2' | '3' | '4';
  icon_style?: '' | 'outline' | 'soft' | 'solid' | 'plain';
  align?: '' | 'center' | 'left';
  items: { icon: string; image: MediaSummary | null; title: I18n; body: I18n }[];
}

export interface StepsContent extends SectionHeadContent {
  lead?: I18n;
  items: { icon: string; title: I18n; body: I18n }[];
}

export interface FaqContent extends SectionHeadContent {
  lead?: I18n;
  items: { question: I18n; answer: I18n }[];
}

export interface SpecTableContent extends SectionHeadContent {
  lead?: I18n;
  rows: { group?: I18n; label: I18n; value: I18n }[];
  note?: I18n;
}

export interface TeamContent extends SectionHeadContent {
  lead?: I18n;
  items: TeamMember[];
}

export interface TeamMember {
  photo: MediaSummary | null;
  name: string;
  position: I18n;
  bio: I18n;
  /** Detail perorangan (modal): semuanya opsional. */
  education?: I18n;
  career?: I18nItem[];
  appointment?: I18n;
  quote_title?: I18n;
  quote_body?: I18n;
}

export interface ProductShowcaseContent extends SectionHeadContent {
  lead?: I18n;
  items: {
    key?: string;
    image: MediaSummary | null;
    code?: string;
    name: string;
    kind?: string;
    summary: I18n;
    points?: I18nItem[];
    specs?: { label: I18n; value: I18n }[];
    button_label?: I18n;
    button_url?: string;
  }[];
}

export interface CustomerMapContent extends SectionHeadContent {
  lead?: I18n;
  origin_label?: I18n;
  /** Nama pelanggan tampil hanya bila true; kosong/false = negara dan kawasan saja (API publik juga membuang daftarnya). */
  show_customers?: boolean;
  items: {
    region: string;
    country: I18n;
    geo?: { lat: number | null; lng: number | null } | null;
    customers: { name: string; logo?: MediaSummary | null; geo?: { lat: number | null; lng: number | null } | null }[];
  }[];
}

export interface TestimonialsContent extends SectionHeadContent {
  items: { quote: I18n; name: string; role: I18n; company: string; photo: MediaSummary | null }[];
}

export interface ImageGridContent extends SectionHeadContent {
  lead?: I18n;
  link_label?: I18n;
  link_url?: string;
  items: { image: MediaSummary | null; caption: I18n }[];
}

// ---------------------------------------------------------------- Defensive accessors

export function asList<T>(value: unknown): T[] {
  return Array.isArray(value) ? (value as T[]) : [];
}

export function asText(value: unknown): string {
  return typeof value === 'string' ? value : '';
}

export function pad2(n: number): string {
  return String(n).padStart(2, '0');
}

const ICON_NAMES: IconName[] = [
  'arrow', 'arrowDown', 'chevronLeft', 'chevronRight', 'play', 'leaf', 'flask', 'handshake', 'target',
  'compass', 'gear', 'pin', 'phone', 'mail', 'bag', 'image', 'trash', 'orders', 'wallet', 'shieldCheck',
  'package', 'truck', 'checkCircle', 'cancelCircle', 'trendUp', 'users', 'paymentCheck', 'drop', 'check',
  'plus', 'close', 'quote', 'sun', 'moon', 'menu', 'panelLeft',
  'microscope', 'diamond', 'award', 'globe', 'sparkle', 'factory', 'bell', 'chat', 'video', 'clock', 'store', 'tag', 'search', 'ruler',
];

/** Coerce an icon name from the CMS; unknown names fall back. */
export function iconName(value: unknown, fallback: IconName = 'drop'): IconName {
  return typeof value === 'string' && (ICON_NAMES as string[]).includes(value) ? (value as IconName) : fallback;
}

/** Absolute http(s) URL (files on the API host, external sites). */
export function isExternal(url: string): boolean {
  return /^(https?:)?\/\//i.test(url);
}

/** mailto:/tel: style links that should not open a new tab. */
export function isProtocolLink(url: string): boolean {
  return /^(mailto|tel):/i.test(url);
}

/** Rich-text fields may contain HTML (editor) or plain text with blank-line paragraphs. */
export function looksLikeHtml(text: string): boolean {
  return /^\s*<[a-z][\s\S]*>/i.test(text);
}

export function formatBytes(size: number | null | undefined): string {
  if (!size || size <= 0) return '—';
  if (size < 1024) return `${size} B`;
  if (size < 1024 * 1024) return `${Math.round(size / 1024)} KB`;
  return `${(size / (1024 * 1024)).toFixed(1)} MB`;
}

export function fileKind(media: MediaSummary | null | undefined): string {
  if (!media) return '';
  const mime = media.mime || '';
  if (mime === 'application/pdf') return 'PDF';
  const sub = mime.split('/')[1];
  return sub ? sub.toUpperCase() : 'FILE';
}

// Anchor ids referenced by menu URLs (/tentang#sejarah etc.) — must stay stable.
export const ANCHOR_BY_TYPE: Record<string, string> = {
  timeline: 'sejarah',
  vision_mission: 'visi-misi',
  values: 'nilai',
  contact_summary: 'hubungi-kami',
  org_chart: 'struktur-organisasi',
};

// ---------------------------------------------------------------- Breadcrumb

function findMenuLabel(nodes: MenuNode[], path: string, lang: Lang): string | null {
  for (const node of nodes) {
    const url = (node.url || '').split('#')[0] || '';
    if (url === path) return tr(node.label, lang);
    const child = findMenuLabel(node.children || [], path, lang);
    if (child) return child;
  }
  return null;
}

function titleCase(segment: string): string {
  return segment
    .split('-')
    .filter(Boolean)
    .map((w) => w.charAt(0).toUpperCase() + w.slice(1))
    .join(' ');
}

/** Build breadcrumb items from the pathname, labelling segments via the header menu. */
export function breadcrumbItems(
  pathname: string,
  menu: MenuNode[],
  lang: Lang,
  pageTitle?: I18n | null,
): BreadcrumbItem[] {
  const items: BreadcrumbItem[] = [{ label: lang === 'en' ? 'Home' : 'Beranda', href: '/' }];
  const segments = pathname.split('/').filter(Boolean);
  let path = '';
  segments.forEach((segment, i) => {
    path += `/${segment}`;
    const last = i === segments.length - 1;
    const fromTitle = last && pageTitle ? tr(pageTitle, lang) : '';
    const label = fromTitle || findMenuLabel(menu, path, lang) || titleCase(decodeURIComponent(segment));
    items.push(last ? { label } : { label, href: path });
  });
  return items;
}

// ---------------------------------------------------------------- Metadata

/** Page metadata from the CMS SEO block (Indonesian text; an RSC cannot know the visitor's language). */
export function pageMetadata(page: PageData | null, fallbackTitle: string): Metadata {
  if (!page) return { title: fallbackTitle };
  // Beranda tanpa judul SEO memakai judul berkata kunci (bukan "Beranda"); judul ini yang tampil di Google.
  const title =
    page.seo?.title?.id ||
    (page.slug === 'home' ? 'Pabrik Karet Industri & Resiprene 35 di Medan | PT IKN' : page.title?.id || fallbackTitle);
  // Deskripsi: SEO halaman, else paragraf pembuka kepala halaman (agar tiap halaman punya deskripsi unik di Google).
  const header = page.sections?.find((s) => s.type === 'page_header' || s.type === 'hero');
  const headerContent = (header?.content ?? {}) as Record<string, unknown>;
  const lead = headerContent.lead ?? headerContent.subtitle;
  const description = page.seo?.description?.id || tr(lead as I18n | undefined, 'id') || '';
  // Gambar OG: foto pertama kepala halaman/hero (bukan video), else gambar bawaan.
  const media = (headerContent.media as { file?: { url?: string; mime?: string } }[] | undefined)?.find((m) => m.file?.url && !(m.file.mime || '').startsWith('video/'))?.file?.url;
  const slide = (headerContent.slides as { image?: { url?: string } }[] | undefined)?.[0]?.image?.url;
  const path = page.slug === 'home' ? '/' : `/${page.slug}`;
  // Judul yang sudah memuat nama perusahaan tidak diberi akhiran template " · PT IKN" lagi.
  const hasBrand = /PT IKN|Industri Karet Nusantara/i.test(title);
  return buildMetadata({ title, absoluteTitle: page.slug === 'home' || hasBrand, description, path, image: media || slide || null });
}
