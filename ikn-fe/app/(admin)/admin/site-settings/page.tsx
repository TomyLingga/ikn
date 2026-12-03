'use client';

import { useCallback, useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import Spinner from '@/components/Spinner';
import { AdminCard, AdminPageHead, type AdminCardCollapse } from '@/components/admin/AdminPage';
import { ColorInput, I18nInput, ListField, MediaPicker, firstError, type FieldErrors } from '@/components/admin/cms';
import EmailListInput from '@/components/admin/EmailListInput';
import MailSettingsCard from '@/components/admin/MailSettingsCard';
import MapSettingsCard from '@/components/admin/MapSettingsCard';
import NumberInput from '@/components/NumberInput';
import { useLang } from '@/components/LanguageProvider';
import { toastError, toastOk } from '@/components/Toast';
import { api, ApiError, errorMessage } from '@/lib/api';
import {
  EMPTY_MAIL_SETTINGS,
  EMPTY_NOTIFY_SETTINGS,
  NOTIFY_MAX_EMAILS,
  NOTIFY_TYPES,
  type AuthSlide,
  type MailSettings,
  type NotifySettings,
  type NotifyType,
  type SiteSettings,
  type WhatsAppContact,
} from '@/lib/cms';
import { EMPTY_MAP_SETTINGS, resetMapTiles, type MapSettings } from '@/lib/map-tiles';
import { THEME_DEFAULTS, THEME_KEYS, THEME_VARIABLES, themeColor, type ThemeSettings } from '@/lib/theme';

type CompanyPatch = Partial<SiteSettings['company']>;
type SitePatch = Partial<SiteSettings['site']>;
type SeoPatch = Partial<SiteSettings['seo']>;
type ContactPatch = Partial<NonNullable<SiteSettings['contact']>>;
type AnalyticsPatch = Partial<NonNullable<SiteSettings['analytics']>>;
type ThemePatch = Partial<ThemeSettings>;

const emptyContact = { whatsapp: '', whatsapp_message: { id: '', en: '' }, whatsapp_contacts: [] as WhatsAppContact[] };
const emptyAnalytics = { ga_measurement_id: '', gsc_verification: '' };
const emptyTheme: ThemeSettings = { ...THEME_DEFAULTS };
/** Bawaan batas lampiran chat (KB), sama dengan SettingsService `chat.attachment_max_kb`. */
const CHAT_ATTACHMENT_DEFAULT_KB = 5120;

// Kartu yang bisa dilipat (2026-11-30). id = tujuan tautan /admin/site-settings#<id>; groups = kunci teratas payload
// PUT yang diedit di kartu itu (dipakai untuk penanda "Belum disimpan" dan membuka kartu yang berisi galat 422).
const CARDS = [
  { id: 'perusahaan', groups: ['company'] },
  { id: 'footer', groups: ['site'] },
  { id: 'seo', groups: ['seo'] },
  { id: 'chat', groups: ['contact', 'analytics', 'chat'] },
  { id: 'login', groups: ['auth'] },
  { id: 'tema', groups: ['theme'] },
  { id: 'invoice', groups: ['invoice'] },
  { id: 'email', groups: ['mail'] },
  { id: 'penerima', groups: ['notify'] },
  { id: 'peta', groups: ['maps'] },
] as const;
type CardId = (typeof CARDS)[number]['id'];
const CARD_IDS = CARDS.map((card) => card.id) as CardId[];
const OPEN_STORAGE_KEY = 'ikn-admin-settings-open';

function isCardId(value: string): value is CardId {
  return (CARD_IDS as string[]).includes(value);
}

function readOpenCards(): CardId[] | null {
  try {
    const raw = window.localStorage.getItem(OPEN_STORAGE_KEY);
    if (!raw) return null;
    const parsed: unknown = JSON.parse(raw);
    return Array.isArray(parsed) ? parsed.filter((id): id is CardId => typeof id === 'string' && isCardId(id)) : null;
  } catch {
    return null;
  }
}

function writeOpenCards(ids: CardId[]) {
  try {
    window.localStorage.setItem(OPEN_STORAGE_KEY, JSON.stringify(ids));
  } catch {
    // Penyimpanan diblokir (mode privat): kartu tetap bisa dibuka, hanya tidak diingat.
  }
}

function groupSnapshot(settings: SiteSettings | null, groups: readonly string[]): string {
  if (!settings) return '';
  const record = settings as unknown as Record<string, unknown>;
  return JSON.stringify(groups.map((group) => record[group] ?? null));
}

const short = (text: string, max = 70) => (text.length > max ? `${text.slice(0, max - 1).trimEnd()}…` : text);

// Site settings (GET/PUT /admin/site-settings): company identity, footer texts, default SEO.
export default function AdminSiteSettings() {
  const { lang } = useLang();
  const t = (id: string, en: string) => (lang === 'en' ? en : id);
  const [settings, setSettings] = useState<SiteSettings | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [errors, setErrors] = useState<FieldErrors>({});
  const [saving, setSaving] = useState(false);
  // Naik tiap simpan berhasil: kartu Peta memuat ulang lapisan yang berlaku di situs.
  const [mapsVersion, setMapsVersion] = useState(0);
  // Nilai terakhir dari server, pembanding penanda "Belum disimpan" per kartu.
  const [saved, setSaved] = useState<SiteSettings | null>(null);
  // Kartu terbuka (bawaan: kartu pertama) dan kartu yang pernah dibuka (isinya tetap terpasang setelah dilipat lagi,
  // jadi isian yang belum disimpan tidak hilang).
  const [openCards, setOpenCards] = useState<CardId[]>(['perusahaan']);
  const [mountedCards, setMountedCards] = useState<CardId[]>(['perusahaan']);
  const restored = useRef(false);

  const load = useCallback(async () => {
    setError('');
    try {
      const data = await api<SiteSettings>('/admin/site-settings');
      setSettings(data);
      setSaved(data);
    } catch (err) {
      setError(errorMessage(err));
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void load();
  }, [load]);

  const setOpen = useCallback((next: CardId[], remember = true) => {
    setOpenCards(next);
    setMountedCards((current) => Array.from(new Set([...current, ...next])));
    if (remember) writeOpenCards(next);
  }, []);

  const toggleCard = (id: CardId) => setOpen(openCards.includes(id) ? openCards.filter((c) => c !== id) : [...openCards, id]);

  // Tautan #id membuka kartu itu dan menggulir ke sana; selain itu pulihkan kartu terbuka dari localStorage.
  const openFromHash = useCallback(() => {
    const id = decodeURIComponent(window.location.hash.replace(/^#/, ''));
    if (!isCardId(id)) return false;
    setOpenCards((current) => (current.includes(id) ? current : [...current, id]));
    setMountedCards((current) => (current.includes(id) ? current : [...current, id]));
    window.requestAnimationFrame(() => document.getElementById(id)?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
    return true;
  }, []);

  useEffect(() => {
    if (!settings || restored.current) return;
    restored.current = true;
    const stored = readOpenCards();
    if (stored) setOpen(stored, false);
    openFromHash();
  }, [settings, setOpen, openFromHash]);

  useEffect(() => {
    window.addEventListener('hashchange', openFromHash);
    return () => window.removeEventListener('hashchange', openFromHash);
  }, [openFromHash]);

  // Galat 422: buka kartu yang memuat field bermasalah agar pesannya terlihat.
  useEffect(() => {
    const keys = Object.keys(errors);
    if (!keys.length) return;
    const withErrors = CARDS.filter((card) => keys.some((key) => card.groups.some((group) => key === group || key.startsWith(`${group}.`)))).map((card) => card.id);
    if (withErrors.length) setOpen(Array.from(new Set([...openCards, ...withErrors])), false);
    // openCards sengaja tidak ikut dependensi: hanya bereaksi pada galat baru.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [errors, setOpen]);

  // Pratinjau langsung: warna tema di form dipasang ke --tl-*/--td-* pada <html> (mengalahkan style dari server);
  // nilai kosong/tidak valid dipratinjau sebagai bawaan. Saat halaman ditinggalkan, kembali ke nilai tersimpan.
  const previewTheme = settings?.theme;
  useEffect(() => {
    if (!previewTheme) return;
    const root = document.documentElement;
    for (const key of THEME_KEYS) root.style.setProperty(THEME_VARIABLES[key], themeColor(previewTheme, key));
    return () => {
      for (const key of THEME_KEYS) root.style.removeProperty(THEME_VARIABLES[key]);
    };
  }, [previewTheme]);

  const patchCompany = (patch: CompanyPatch) =>
    setSettings((current) => (current ? { ...current, company: { ...current.company, ...patch } } : current));
  const patchSite = (patch: SitePatch) =>
    setSettings((current) => (current ? { ...current, site: { ...current.site, ...patch } } : current));
  const patchSeo = (patch: SeoPatch) =>
    setSettings((current) => (current ? { ...current, seo: { ...current.seo, ...patch } } : current));
  const patchContact = (patch: ContactPatch) =>
    setSettings((current) => (current ? { ...current, contact: { ...(current.contact ?? emptyContact), ...patch } } : current));
  const patchAnalytics = (patch: AnalyticsPatch) =>
    setSettings((current) => (current ? { ...current, analytics: { ...(current.analytics ?? emptyAnalytics), ...patch } } : current));
  const patchTheme = (patch: ThemePatch) =>
    setSettings((current) => (current ? { ...current, theme: { ...(current.theme ?? emptyTheme), ...patch } } : current));
  const patchInvoice = (patch: Partial<NonNullable<SiteSettings['invoice']>>) =>
    setSettings((current) => (current ? { ...current, invoice: { header_image: null, footer_image: null, ...(current.invoice ?? {}), ...patch } } : current));
  const patchMail = (patch: Partial<MailSettings>) =>
    setSettings((current) => (current ? { ...current, mail: { ...(current.mail ?? EMPTY_MAIL_SETTINGS), ...patch } } : current));
  const patchNotify = (patch: Partial<NotifySettings>) =>
    setSettings((current) => (current ? { ...current, notify: { ...EMPTY_NOTIFY_SETTINGS, ...(current.notify ?? {}), ...patch } } : current));
  const patchMaps = (patch: Partial<MapSettings>) =>
    setSettings((current) => (current ? { ...current, maps: { ...(current.maps ?? EMPTY_MAP_SETTINGS), ...patch } } : current));

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!settings || saving) return;
    setSaving(true);
    setError('');
    setErrors({});
    try {
      const saved = await api<SiteSettings>('/admin/site-settings', {
        method: 'PUT',
        body: {
          company: { ...settings.company, profile_document: settings.company.profile_document?.id ?? null },
          site: settings.site,
          seo: settings.seo,
          contact: settings.contact ?? emptyContact,
          analytics: settings.analytics ?? emptyAnalytics,
          theme: settings.theme ?? emptyTheme,
          mail: { ...EMPTY_MAIL_SETTINGS, ...(settings.mail ?? {}) },
          notify: { ...EMPTY_NOTIFY_SETTINGS, ...(settings.notify ?? {}) },
          maps: settings.maps ?? EMPTY_MAP_SETTINGS,
          chat: { attachment_max_kb: settings.chat?.attachment_max_kb ?? CHAT_ATTACHMENT_DEFAULT_KB },
          invoice: { header_image: settings.invoice?.header_image?.id ?? null, footer_image: settings.invoice?.footer_image?.id ?? null },
          auth: { slides: (settings.auth?.slides ?? []).filter((s) => s.media?.id).map((s) => ({ mediaId: s.media.id, caption: s.caption, frame: s.frame ?? null })) },
        },
      });
      setSettings(saved);
      setSaved(saved);
      // Peta di panel admin langsung memakai penyedia yang baru disimpan.
      resetMapTiles();
      setMapsVersion((n) => n + 1);
      toastOk(t('Pengaturan situs tersimpan', 'Site settings saved'));
    } catch (err) {
      // Galat per field tetap tampil di field-nya (kartunya dibuka otomatis); ringkasannya lewat toast.
      if (err instanceof ApiError && err.status === 422) setErrors(err.errors);
      toastError(err, t('Pengaturan gagal disimpan', 'Could not save the settings'));
    } finally {
      setSaving(false);
    }
  }

  if (loading) return <div className="admin-empty admin-loading"><Spinner block size={30} label={t('Memuat pengaturan...', 'Loading settings...')} /></div>;

  if (!settings) {
    return (
      <div>
        <AdminPageHead title={t('Pengaturan Situs', 'Site Settings')} />
        <p className="form-error">{error || t('Pengaturan tidak dapat dimuat.', 'Settings could not be loaded.')}</p>
      </div>
    );
  }

  const theme = settings.theme ?? emptyTheme;
  const themeModes: [string, string, [keyof ThemeSettings, string, string][]][] = [
    ['light', t('Mode terang', 'Light mode'), [
      ['light_base', t('Warna dominan (latar)', 'Dominant colour (background)'), t('Latar halaman dan kartu, sekitar 60%. Bawaan cream.', 'Page and card background, about 60%. Default cream.')],
      ['light_ink', t('Warna kedua (teks & pita)', 'Second colour (text & bands)'), t('Teks, judul, pita, tombol utama, header email, sekitar 30%. Bawaan navy.', 'Text, headings, bands, main buttons, email header, about 30%. Default navy.')],
      ['light_accent', t('Warna aksen', 'Accent colour'), t('Ikon, label kecil, tombol CTA, penanda menu aktif, sekitar 10%. Bawaan coral.', 'Icons, small labels, CTA buttons, active menu marker, about 10%. Default coral.')],
      ['light_soft', t('Latar section berfoto', 'Photo section background'), t('Warna dasar section berfoto latar bernada terang. Bawaan biru muda.', 'Base colour of light-toned photo-background sections. Default light blue.')],
    ]],
    ['dark', t('Mode gelap', 'Dark mode'), [
      ['dark_base', t('Warna dominan (latar)', 'Dominant colour (background)'), t('Latar halaman, kartu, dan pita, sekitar 60%. Bawaan navy.', 'Page, card and band background, about 60%. Default navy.')],
      ['dark_ink', t('Warna kedua (teks)', 'Second colour (text)'), t('Teks, judul, dan tombol utama, sekitar 30%. Bawaan cream.', 'Text, headings and main buttons, about 30%. Default cream.')],
      ['dark_accent', t('Warna aksen', 'Accent colour'), t('Ikon, label kecil, tombol CTA, penanda menu aktif, sekitar 10%. Bawaan coral.', 'Icons, small labels, CTA buttons, active menu marker, about 10%. Default coral.')],
      ['dark_deep', t('Latar terdalam', 'Deepest background'), t('Latar panel admin, bilah samping, dan bilah atas di mode gelap. Bawaan navy hampir hitam.', 'Admin panel, sidebar and top bar background in dark mode. Default near-black navy.')],
    ]],
  ];
  const themeField = (key: keyof ThemeSettings, label: string, hint: string) => (
    <label>
      <span className="field-label">{label}</span>
      <ColorInput
        value={theme[key] ?? ''}
        onChange={(value) => patchTheme({ [key]: value })}
        label={label}
        fallback={THEME_DEFAULTS[key]}
        placeholder={t('kosong = bawaan', 'empty = default')}
      />
      <small className="admin-field-hint">{hint}</small>
      {firstError(errors, `theme.${key}`) && <small className="cms-field-error">{firstError(errors, `theme.${key}`)}</small>}
    </label>
  );

  const tx = (value: { id?: string; en?: string } | undefined | null) => (lang === 'en' ? value?.en || value?.id : value?.id || value?.en) || '';
  const whatsappCount = (settings.contact?.whatsapp ? 1 : 0) + (settings.contact?.whatsapp_contacts?.length ?? 0);
  const slideCount = (settings.auth?.slides ?? []).filter((slide) => slide.media?.id).length;
  const mail = { ...EMPTY_MAIL_SETTINGS, ...(settings.mail ?? {}) };
  const maps = settings.maps ?? EMPTY_MAP_SETTINGS;
  const notify: NotifySettings = { ...EMPTY_NOTIFY_SETTINGS, ...(settings.notify ?? {}) };
  const notifyFilled = NOTIFY_TYPES.filter((type) => notify[type].length > 0).length;
  // Baris kartu "Penerima email notifikasi": [jenis, label, kejadian yang dikirim, modul admin bila daftar kosong].
  const notifyRows: [NotifyType, string, string, string][] = [
    ['quote_requests', t('Permintaan penawaran harga (RFQ)', 'Price quote requests (RFQ)'), t('RFQ baru dan tanggapan customer atas penawaran harga (setuju, tolak, balas).', 'New RFQs and customer responses to price offers (accept, reject, counter).'), t('Order', 'Orders')],
    ['sample_requests', t('Permintaan sampel', 'Sample requests'), t('Permintaan sampel baru.', 'New sample requests.'), t('Order', 'Orders')],
    ['orders', t('Pesanan', 'Orders'), t('Pesanan baru dan penawaran ongkir CIF (permintaan, harga balasan, kesepakatan, kedaluwarsa).', 'New orders and CIF freight quotes (request, counter-offer, agreement, expiry).'), t('Order', 'Orders')],
    ['payments', t('Pembayaran', 'Payments'), t('Bukti bayar yang diunggah customer dan pembayaran yang masuk.', 'Payment proofs uploaded by customers and incoming payments.'), t('Pembayaran', 'Payments')],
    ['customers', t('Pendaftaran customer', 'Customer registrations'), t('Customer baru yang mendaftar dan menunggu persetujuan.', 'New customers who registered and wait for approval.'), t('Customer', 'Customers')],
    ['wbs', t('Laporan WBS', 'WBS reports'), t('Laporan Whistle Blowing System baru. Email hanya memuat kode laporan, waktu, dan tautan ke panel admin, tanpa isi laporan.', 'New Whistle Blowing System reports. The email only carries the report code, time and a link to the admin panel, not the report content.'), t('Whistle Blowing System', 'Whistle Blowing System')],
  ];
  const filled = (on: boolean) => (on ? t('ada', 'set') : t('kosong', 'empty'));
  const swatches = (keys: (keyof ThemeSettings)[]) => (
    <span className="admin-fold-swatches" aria-hidden="true">
      {keys.map((key) => (
        <i key={key} style={{ background: themeColor(theme, key) }} />
      ))}
    </span>
  );
  const summaries: Record<CardId, ReactNode> = {
    perusahaan: short([settings.company.name, settings.company.location].filter(Boolean).join(' · ') || t('Belum diisi', 'Not set')),
    footer: short(tx(settings.site.footer_headline) || t('Judul footer kosong', 'No footer headline')),
    seo: short(tx(settings.seo.default_title) || t('Judul bawaan kosong', 'No default title')),
    chat: short(
      [
        whatsappCount ? t(`${whatsappCount} nomor WhatsApp`, `${whatsappCount} WhatsApp number${whatsappCount > 1 ? 's' : ''}`) : t('WhatsApp kosong', 'No WhatsApp'),
        settings.analytics?.ga_measurement_id ? `GA ${settings.analytics.ga_measurement_id}` : t('tanpa GA', 'no GA'),
        `${t('lampiran chat', 'chat files')} ${Math.round((settings.chat?.attachment_max_kb ?? CHAT_ATTACHMENT_DEFAULT_KB) / 1024 * 10) / 10} MB`,
      ].join(' · '),
    ),
    login: slideCount ? t(`${slideCount} foto/video`, `${slideCount} photo${slideCount > 1 ? 's' : ''}/video${slideCount > 1 ? 's' : ''}`) : t('Foto bawaan', 'Default photos'),
    tema: (
      <>
        {t('Terang', 'Light')} {swatches(['light_base', 'light_ink', 'light_accent', 'light_soft'])} {t('Gelap', 'Dark')} {swatches(['dark_base', 'dark_ink', 'dark_accent', 'dark_deep'])}
      </>
    ),
    invoice: `${t('Kop', 'Header')} ${filled(Boolean(settings.invoice?.header_image))} · ${t('kaki', 'footer')} ${filled(Boolean(settings.invoice?.footer_image))}`,
    email:
      mail.mode === 'off'
        ? t('Mati, email tidak dikirim', 'Off, no emails sent')
        : mail.mode === 'smtp'
          ? short(`SMTP ${mail.host || t('(host kosong)', '(no host)')}${mail.from_address ? ` · ${mail.from_address}` : ''}${mail.redirect_to ? ` · ${t('dialihkan ke', 'redirected to')} ${mail.redirect_to}` : ''}`)
          : short(`${t('Ikut konfigurasi server (.env)', 'Server configuration (.env)')}${mail.redirect_to ? ` · ${t('dialihkan ke', 'redirected to')} ${mail.redirect_to}` : ''}`),
    penerima: notifyFilled
      ? t(`${notifyFilled} dari ${NOTIFY_TYPES.length} jenis punya alamat sendiri`, `${notifyFilled} of ${NOTIFY_TYPES.length} types have their own addresses`)
      : t('Semua ke akun admin bermodul terkait', 'All go to admin accounts with the matching module'),
    peta: maps.provider === 'google' ? 'Google Maps' : maps.provider === 'custom' ? t('Layanan tile lain', 'Custom tile service') : t('Bawaan (OpenStreetMap + Esri)', 'Default (OpenStreetMap + Esri)'),
  };
  const fold = (id: CardId): AdminCardCollapse => ({
    id,
    open: openCards.includes(id),
    onToggle: () => toggleCard(id),
    summary: summaries[id],
    dirty: groupSnapshot(settings, CARDS.find((card) => card.id === id)?.groups ?? []) !== groupSnapshot(saved, CARDS.find((card) => card.id === id)?.groups ?? []),
    mounted: mountedCards.includes(id),
  });
  const allOpen = CARD_IDS.every((id) => openCards.includes(id));

  const textField = (label: string, key: 'name' | 'short' | 'parent' | 'since' | 'location') => (
    <label>
      <span className="field-label">{label}</span>
      <input value={settings.company[key]} onChange={(e) => patchCompany({ [key]: e.target.value })} maxLength={200} />
      {firstError(errors, `company.${key}`) && <small className="cms-field-error">{firstError(errors, `company.${key}`)}</small>}
    </label>
  );

  return (
    <div>
      <AdminPageHead
        title={t('Pengaturan Situs', 'Site Settings')}
        desc={t('Identitas perusahaan, teks footer, SEO bawaan, kanal chat, tema warna, email notifikasi dan penerimanya, dan penyedia peta.', 'Company identity, footer texts, default SEO, chat channel, colour theme, notification email and its recipients, and map provider.')}
      />

      {error && <p className="form-error">{error}</p>}

      <form
        onSubmit={(event) => void submit(event)}
        // Field wajib di kartu yang dilipat: buka kartunya agar browser bisa menunjukkan field itu.
        onInvalidCapture={(event) => {
          const id = (event.target as HTMLElement).closest('[data-fold-card]')?.getAttribute('data-fold-card') ?? '';
          if (isCardId(id) && !openCards.includes(id)) setOpen([...openCards, id], false);
        }}
        className="admin-fold-list"
      >
        <div className="admin-fold-bar">
          <button type="button" className="btn btn-line btn-sm" onClick={() => setOpen(allOpen ? [] : [...CARD_IDS])} aria-controls={CARD_IDS.map((id) => `${id}-body`).join(' ')}>
            {allOpen ? t('Tutup semua', 'Collapse all') : t('Buka semua', 'Expand all')}
          </button>
        </div>
        <AdminCard title={t('Perusahaan', 'Company')} collapse={fold('perusahaan')}>
          <div className="admin-form">
            <div className="admin-form-row">
              {textField(t('Nama perusahaan', 'Company name'), 'name')}
              {textField(t('Nama singkat', 'Short name'), 'short')}
            </div>
            <div className="admin-form-row">
              {textField(t('Induk perusahaan', 'Parent company'), 'parent')}
              {textField(t('Berdiri sejak', 'Established'), 'since')}
            </div>
            {textField(t('Lokasi', 'Location'), 'location')}
            <I18nInput
              label={t('Tagline', 'Tagline')}
              value={settings.company.tagline}
              onChange={(tagline) => patchCompany({ tagline })}
              maxLength={300}
              errorId={firstError(errors, 'company.tagline.id', 'company.tagline')}
              errorEn={firstError(errors, 'company.tagline.en')}
            />
            <MediaPicker
              label={t('Dokumen profil perusahaan (PDF)', 'Company profile document (PDF)')}
              value={settings.company.profile_document}
              onChange={(profile_document) => patchCompany({ profile_document })}
              accept="document"
              collection="documents"
              hint={t('Dibuka dari tombol "Profil perusahaan" di situs.', 'Opened from the "Company profile" button on the site.')}
              error={firstError(errors, 'company.profile_document')}
            />
          </div>
        </AdminCard>

        <AdminCard title={t('Footer situs', 'Site footer')} collapse={fold('footer')}>
          <div className="admin-form">
            <I18nInput
              label={t('Judul footer', 'Footer headline')}
              value={settings.site.footer_headline}
              onChange={(footer_headline) => patchSite({ footer_headline })}
              maxLength={200}
              errorId={firstError(errors, 'site.footer_headline.id', 'site.footer_headline')}
              errorEn={firstError(errors, 'site.footer_headline.en')}
            />
            <I18nInput
              label={t('Label tombol ajakan', 'CTA button label')}
              value={settings.site.footer_cta_label}
              onChange={(footer_cta_label) => patchSite({ footer_cta_label })}
              maxLength={100}
              errorId={firstError(errors, 'site.footer_cta_label.id', 'site.footer_cta_label')}
              errorEn={firstError(errors, 'site.footer_cta_label.en')}
            />
            <I18nInput
              label={t('Teks kolom "Terhubung"', '"Connect" column text')}
              value={settings.site.footer_connect_text ?? { id: '', en: '' }}
              onChange={(footer_connect_text) => patchSite({ footer_connect_text })}
              multiline
              rows={2}
              maxLength={300}
              errorId={firstError(errors, 'site.footer_connect_text.id', 'site.footer_connect_text')}
              errorEn={firstError(errors, 'site.footer_connect_text.en')}
            />
            <I18nInput
              label={t('Teks kolom "Hubungi kami"', '"Contact us" column text')}
              value={settings.site.footer_contact_text ?? { id: '', en: '' }}
              onChange={(footer_contact_text) => patchSite({ footer_contact_text })}
              multiline
              rows={2}
              maxLength={300}
              errorId={firstError(errors, 'site.footer_contact_text.id', 'site.footer_contact_text')}
              errorEn={firstError(errors, 'site.footer_contact_text.en')}
            />
            <I18nInput
              label={t('Catatan anak perusahaan', 'Subsidiary note')}
              value={settings.site.subsidiary_note}
              onChange={(subsidiary_note) => patchSite({ subsidiary_note })}
              maxLength={200}
              errorId={firstError(errors, 'site.subsidiary_note.id', 'site.subsidiary_note')}
              errorEn={firstError(errors, 'site.subsidiary_note.en')}
            />
          </div>
        </AdminCard>

        <AdminCard title={t('SEO bawaan', 'Default SEO')} collapse={fold('seo')}>
          <div className="admin-form">
            <I18nInput
              label={t('Judul bawaan', 'Default title')}
              value={settings.seo.default_title}
              onChange={(default_title) => patchSeo({ default_title })}
              maxLength={200}
              errorId={firstError(errors, 'seo.default_title.id', 'seo.default_title')}
              errorEn={firstError(errors, 'seo.default_title.en')}
            />
            <I18nInput
              label={t('Deskripsi bawaan', 'Default description')}
              value={settings.seo.default_description}
              onChange={(default_description) => patchSeo({ default_description })}
              multiline
              rows={3}
              maxLength={500}
              errorId={firstError(errors, 'seo.default_description.id', 'seo.default_description')}
              errorEn={firstError(errors, 'seo.default_description.en')}
            />
          </div>
        </AdminCard>

        <AdminCard title={t('Kanal chat & analitik', 'Chat channel & analytics')} collapse={fold('chat')}>
          <div className="admin-form">
            <div className="admin-form-row">
              <label>
                <span className="field-label">{t('Nomor WhatsApp Business', 'WhatsApp Business number')}</span>
                <input
                  value={settings.contact?.whatsapp ?? ''}
                  onChange={(e) => patchContact({ whatsapp: e.target.value.replace(/[^0-9]/g, '') })}
                  placeholder="6281234567890"
                  maxLength={20}
                  className="mono"
                />
                <small className="admin-field-hint">
                  {t('Format internasional tanpa tanda + (62...). Kosongkan untuk menyembunyikan tombol WhatsApp di situs.', 'International format without + (62...). Leave empty to hide the WhatsApp button on the site.')}
                </small>
                {firstError(errors, 'contact.whatsapp') && <small className="cms-field-error">{firstError(errors, 'contact.whatsapp')}</small>}
              </label>
              <label>
                <span className="field-label">{t('ID Google Analytics (GA4)', 'Google Analytics ID (GA4)')}</span>
                <input
                  value={settings.analytics?.ga_measurement_id ?? ''}
                  onChange={(e) => patchAnalytics({ ga_measurement_id: e.target.value.trim() })}
                  placeholder="G-XXXXXXXXXX"
                  maxLength={30}
                  className="mono"
                />
                <small className="admin-field-hint">{t('Kosongkan bila belum memakai Google Analytics.', 'Leave empty if Google Analytics is not used yet.')}</small>
                {firstError(errors, 'analytics.ga_measurement_id') && <small className="cms-field-error">{firstError(errors, 'analytics.ga_measurement_id')}</small>}
              </label>
            </div>
            <ListField<WhatsAppContact>
              label={t('Nomor WhatsApp marketing lainnya (opsional)', 'Other marketing WhatsApp numbers (optional)')}
              items={settings.contact?.whatsapp_contacts ?? []}
              onChange={(items) => patchContact({ whatsapp_contacts: items })}
              createItem={() => ({ label: '', number: '' })}
              maxItems={10}
              addLabel={t('Tambah nomor', 'Add number')}
              error={firstError(errors, 'contact.whatsapp_contacts')}
              renderItem={(item, _index, set) => (
                <div className="admin-form-row">
                  <label>
                    <span className="field-label">{t('Nama tim / orang', 'Team / person')}</span>
                    <input value={item.label} maxLength={60} onChange={(e) => set({ ...item, label: e.target.value })} placeholder={t('mis. Marketing Resiprene', 'e.g. Resiprene marketing')} />
                  </label>
                  <label>
                    <span className="field-label">{t('Nomor', 'Number')}</span>
                    <input value={item.number} maxLength={20} className="mono" onChange={(e) => set({ ...item, number: e.target.value.replace(/[^0-9+ ()-]/g, '') })} placeholder="6281234567890" />
                  </label>
                </div>
              )}
            />
            <p className="admin-field-hint">
              {t(
                'Bila ada lebih dari satu nomor, tombol melayang "Chat WhatsApp", footer, dan halaman Kontak menampilkan daftar pilihan (nama tim + nomor). Nomor utama di atas selalu menjadi pilihan pertama dengan label "Marketing".',
                'With more than one number, the floating "Chat WhatsApp" button, the footer, and the Contact page show a list to choose from (team name + number). The main number above is always the first option, labelled "Marketing".',
              )}
            </p>
            <I18nInput
              label={t('Pesan awal WhatsApp', 'WhatsApp opening message')}
              value={settings.contact?.whatsapp_message ?? emptyContact.whatsapp_message}
              onChange={(whatsapp_message) => patchContact({ whatsapp_message })}
              maxLength={300}
              errorId={firstError(errors, 'contact.whatsapp_message.id', 'contact.whatsapp_message')}
              errorEn={firstError(errors, 'contact.whatsapp_message.en')}
            />
            <label>
              <span className="field-label">{t('Token verifikasi Google Search Console', 'Google Search Console verification token')}</span>
              <input
                value={settings.analytics?.gsc_verification ?? ''}
                onChange={(e) => patchAnalytics({ gsc_verification: e.target.value.trim() })}
                placeholder={t('isi dari tag meta google-site-verification', 'content of the google-site-verification meta tag')}
                maxLength={120}
                className="mono"
              />
              {firstError(errors, 'analytics.gsc_verification') && <small className="cms-field-error">{firstError(errors, 'analytics.gsc_verification')}</small>}
            </label>
            <label>
              <span className="field-label">{t('Batas ukuran lampiran live chat (KB)', 'Live chat attachment size limit (KB)')}</span>
              <NumberInput
                min={100}
                max={20480}
                step={1}
                value={settings.chat?.attachment_max_kb ?? CHAT_ATTACHMENT_DEFAULT_KB}
                onChange={(e) => setSettings((s) => (s ? { ...s, chat: { attachment_max_kb: Math.round(Number(e.target.value) || 0) } } : s))}
              />
              <small className="admin-field-hint">
                {t(
                  'Berlaku untuk gambar (JPG, PNG, WEBP) dan PDF yang dilampirkan customer, tamu, dan admin di live chat. 1024 KB = 1 MB; batas server tetap berlaku.',
                  'Applies to images (JPG, PNG, WEBP) and PDFs attached by customers, guests and admins in live chat. 1024 KB = 1 MB; the server limit still applies.',
                )}
              </small>
              {firstError(errors, 'chat.attachment_max_kb') && <small className="cms-field-error">{firstError(errors, 'chat.attachment_max_kb')}</small>}
            </label>
          </div>
        </AdminCard>

        <AdminCard title={t('Halaman login', 'Login page')} collapse={fold('login')}>
          <div className="admin-form">
            <p className="admin-field-hint">
              {t(
                'Foto atau video di panel samping halaman login, daftar, dan lupa password (maks. 6). Foto berganti tiap 5,5 detik; video diputar tanpa suara sampai selesai lalu pindah ke slide berikutnya. Kosongkan untuk memakai foto bawaan.',
                'Photos or videos in the side panel of the login, register and forgot-password pages (max 6). Photos rotate every 5.5 s; videos play muted to the end, then move on. Leave empty to use the default photos.',
              )}
            </p>
            <ListField<AuthSlide>
              label={t('Foto / video halaman login', 'Login page photos / videos')}
              items={settings.auth?.slides ?? []}
              onChange={(slides) => setSettings((current) => (current ? { ...current, auth: { ...(current.auth ?? {}), slides } } : current))}
              createItem={() => ({ media: null as unknown as AuthSlide['media'], caption: { id: '', en: '' } })}
              maxItems={6}
              addLabel={t('Tambah slide', 'Add slide')}
              error={firstError(errors, 'auth.slides')}
              renderItem={(item, _index, set) => (
                <div className="admin-form">
                  <MediaPicker
                    label={t('Foto atau video', 'Photo or video')}
                    value={item.media ?? null}
                    onChange={(media) => set({ ...item, media: media as AuthSlide['media'], frame: null })}
                    frame={item.frame ?? null}
                    onFrameChange={(frame) => set({ ...item, frame })}
                    accept="visual"
                    required
                    hint={t('Lanskap/potret tinggi tampil paling baik (mis. 1200×1500). Video MP4/WebM pendek, tanpa suara.', 'Tall images work best (e.g. 1200×1500). Short MP4/WebM videos, muted.')}
                  />
                  <I18nInput
                    label={t('Teks di atas foto (opsional)', 'Caption on the photo (optional)')}
                    value={item.caption ?? { id: '', en: '' }}
                    onChange={(caption) => set({ ...item, caption })}
                    maxLength={120}
                  />
                </div>
              )}
            />
          </div>
        </AdminCard>

        <AdminCard title={t('Tema warna', 'Colour theme')} collapse={fold('tema')}>
          <div className="admin-form">
            <p className="admin-field-hint">
              {t(
                'Satu set warna untuk tiap mode tampilan. Komposisi: warna dominan sekitar 60% (latar), warna kedua 30% (teks, pita, tombol), warna aksen 10% (ikon, label kecil, penanda aktif). Perubahan langsung dipratinjau di panel ini dan berlaku di company profile, toko online, portal customer, dan panel admin setelah disimpan. Tombol "Bawaan" mengembalikan warna standar.',
                'One colour set per display mode. Composition: dominant colour about 60% (background), second colour 30% (text, bands, buttons), accent 10% (icons, small labels, active markers). Changes preview instantly and apply to the company profile, shop, customer portal and admin panel once saved. "Bawaan" restores the default.',
              )}
            </p>
            {themeModes.map(([mode, title, fields]) => {
              const base = themeColor(theme, fields[0]![0]);
              const ink = themeColor(theme, fields[1]![0]);
              const accent = themeColor(theme, fields[2]![0]);
              const onAccent = mode === 'light' ? ink : base;
              return (
                <fieldset key={mode} className="theme-mode">
                  <legend>{title}</legend>
                  <div className="admin-form-row" style={{ gridTemplateColumns: 'repeat(auto-fit, minmax(min(100%, 400px), 1fr))' }}>
                    {fields.map(([key, label, hint]) => (
                      <div key={key}>{themeField(key, label, hint)}</div>
                    ))}
                  </div>
                  {/* Pratinjau komposisi mode ini, tidak bergantung pada mode yang sedang aktif di panel. */}
                  <div className="theme-preview" aria-hidden="true" style={{ background: base, color: ink }}>
                    <div className="theme-preview-text">
                      <small style={{ color: accent }}>/ {title}</small>
                      <strong>{t('Judul contoh halaman', 'Sample page heading')}</strong>
                      <span>{t('Teks isi memakai warna kedua di atas warna dominan.', 'Body text uses the second colour on the dominant colour.')}</span>
                    </div>
                    <span className="theme-preview-btn" style={{ background: accent, color: onAccent }}>
                      {t('Tombol aksen', 'Accent button')}
                    </span>
                    <div className="theme-preview-bar">
                      <i style={{ background: base, flex: 6 }}>60%</i>
                      <i style={{ background: ink, color: base, flex: 3 }}>30%</i>
                      <i style={{ background: accent, color: onAccent, flex: 1 }}>10%</i>
                    </div>
                  </div>
                </fieldset>
              );
            })}
          </div>
        </AdminCard>

        <AdminCard
          collapse={fold('invoice')}
          title={t('Kop & kaki invoice', 'Invoice letterhead')}
          desc={t(
            'Cetakan invoice memakai gambar kop (atas) dan kaki surat (bawah) selebar halaman A4, bukan teks yang dirender. Kosongkan untuk kembali ke kop/kaki dari teks.',
            'The printed invoice uses a full-width header and footer image on A4, not rendered text. Clear them to fall back to the text header/footer.',
          )}
        >
          <div className="admin-form">
            <div className="admin-form-row">
              <MediaPicker
                label={t('Gambar kop invoice', 'Invoice header image')}
                value={settings.invoice?.header_image ?? null}
                onChange={(header_image) => patchInvoice({ header_image })}
                accept="image"
                collection="invoice"
                hint={t('PNG/JPG selebar halaman, mis. 2480×380 px (A4 300 dpi); latar putih.', 'Full-width PNG/JPG, e.g. 2480×380 px (A4 at 300 dpi); white background.')}
                error={firstError(errors, 'invoice.header_image')}
              />
              <MediaPicker
                label={t('Gambar kaki invoice', 'Invoice footer image')}
                value={settings.invoice?.footer_image ?? null}
                onChange={(footer_image) => patchInvoice({ footer_image })}
                accept="image"
                collection="invoice"
                hint={t('PNG/JPG selebar halaman, mis. 2480×320 px; berisi nilai perusahaan dan alamat kantor pusat.', 'Full-width PNG/JPG, e.g. 2480×320 px; company values and head office address.')}
                error={firstError(errors, 'invoice.footer_image')}
              />
            </div>
            <p className="admin-field-hint">
              {t('Teks lain pada invoice (awalan nomor, penanda tangan, tembusan) diatur di Pengaturan Checkout.', 'Other invoice texts (number prefix, signatory, cc) are set in Checkout Settings.')}
            </p>
          </div>
        </AdminCard>

        <MailSettingsCard value={mail} onChange={patchMail} errors={errors} collapse={fold('email')} />

        <AdminCard
          collapse={fold('penerima')}
          title={t('Penerima email notifikasi', 'Notification email recipients')}
          desc={t(
            `Alamat yang menerima email notifikasi untuk tim, per jenis kejadian (paling banyak ${NOTIFY_MAX_EMAILS} alamat per jenis). Boleh alamat tim seperti marketing@..., tidak harus akun admin. Notifikasi lonceng di panel admin tidak berubah. Email pesan kontak diatur per kategori di menu Kategori Pesan Kontak.`,
            `Addresses that receive team notification emails, per event type (at most ${NOTIFY_MAX_EMAILS} addresses per type). Team mailboxes such as marketing@... are fine; they need not be admin accounts. Bell notifications in the admin panel do not change. Contact message emails are set per category under Contact Message Categories.`,
          )}
        >
          <div className="admin-form">
            {notifyRows.map(([type, label, events, moduleName]) => (
              <EmailListInput
                key={type}
                label={label}
                value={notify[type]}
                onChange={(emails) => patchNotify({ [type]: emails })}
                max={NOTIFY_MAX_EMAILS}
                hint={`${events} ${t(
                  `Kosong = dikirim ke akun admin aktif yang punya modul ${moduleName}. Terisi = hanya ke alamat di atas.`,
                  `Empty = sent to active admin accounts with the ${moduleName} module. Filled = only to the addresses above.`,
                )}`}
                error={firstError(errors, `notify.${type}`)}
              />
            ))}
          </div>
        </AdminCard>

        <MapSettingsCard value={settings.maps ?? EMPTY_MAP_SETTINGS} onChange={patchMaps} errors={errors} version={mapsVersion} collapse={fold('peta')} />

        <div className="row-actions admin-fold-actions">
          <button type="submit" className="btn btn-solid btn-sm" disabled={saving}>
            {saving ? t('Menyimpan...', 'Saving...') : t('Simpan pengaturan', 'Save settings')}
          </button>
          <button type="button" className="btn btn-line btn-sm" disabled={saving} onClick={() => void load()}>
            {t('Muat ulang', 'Reload')}
          </button>
        </div>
      </form>
    </div>
  );
}
