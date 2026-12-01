'use client';

import { useCallback, useEffect, useState, type FormEvent } from 'react';
import Spinner from '@/components/Spinner';
import Link from 'next/link';
import { AdminCard, AdminPageHead } from '@/components/admin/AdminPage';
import { firstError, type FieldErrors } from '@/components/admin/cms';
import { useLang } from '@/components/LanguageProvider';
import { api, ApiError, errorMessage } from '@/lib/api';
import type { CommerceSettingsData } from '@/lib/admin';
import NumberInput from '@/components/NumberInput';

type SettingsForm = Record<keyof CommerceSettingsData, string | boolean>;

function settingsToForm(s: CommerceSettingsData): SettingsForm {
  return {
    paymentDueHours: String(s.paymentDueHours),
    uniqueCodeEnabled: s.uniqueCodeEnabled,
    taxRate: String(s.taxRate),
    priceIncludesTax: s.priceIncludesTax,
    autoCompleteDays: String(s.autoCompleteDays),
    reminderHoursBeforeDue: String(s.reminderHoursBeforeDue),
    exportTaxRate: String(s.exportTaxRate ?? 0),
    exportPaymentDueHours: String(s.exportPaymentDueHours ?? 120),
    freightQuoteValidDays: String(s.freightQuoteValidDays ?? 7),
    freightQuoteMaxDays: String(s.freightQuoteMaxDays ?? 30),
    rfqOfferValidDays: String(s.rfqOfferValidDays ?? 14),
    rfqOfferMaxDays: String(s.rfqOfferMaxDays ?? 60),
    rfqOfferAllowVoucher: s.rfqOfferAllowVoucher !== false,
    allowMultiFactoryOrders: s.allowMultiFactoryOrders !== false,
    installmentRemindBeforeDays: String(s.installmentRemindBeforeDays ?? 3),
    installmentRemindOverdueDays: String(s.installmentRemindOverdueDays ?? 3),
    invoiceSignerName: s.invoiceSignerName ?? '',
    invoiceSignerTitle: s.invoiceSignerTitle ?? '',
    invoiceCc: s.invoiceCc ?? '',
  };
}

// Pengaturan checkout: setting commerce (GET/PUT /admin/settings). Biaya tambahan punya halaman sendiri
// (/admin/additional-fees) sejak bisa ditujukan ke customer tertentu.
export default function AdminCheckoutSettings() {
  const { lang } = useLang();
  const t = (id: string, en: string) => (lang === 'en' ? en : id);

  const [settings, setSettings] = useState<SettingsForm | null>(null);
  const [settingsErrors, setSettingsErrors] = useState<FieldErrors>({});
  const [settingsError, setSettingsError] = useState('');
  const [settingsNotice, setSettingsNotice] = useState('');
  const [settingsSaving, setSettingsSaving] = useState(false);

  const loadSettings = useCallback(async () => {
    setSettingsError('');
    try {
      setSettings(settingsToForm(await api<CommerceSettingsData>('/admin/settings')));
    } catch (err) {
      setSettingsError(errorMessage(err));
    }
  }, []);

  useEffect(() => {
    void loadSettings();
  }, [loadSettings]);

  useEffect(() => {
    if (!settingsNotice) return;
    const timer = window.setTimeout(() => setSettingsNotice(''), 3500);
    return () => window.clearTimeout(timer);
  }, [settingsNotice]);

  async function submitSettings(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!settings || settingsSaving) return;
    setSettingsSaving(true);
    setSettingsError('');
    setSettingsErrors({});
    try {
      const saved = await api<CommerceSettingsData>('/admin/settings', {
        method: 'PUT',
        body: {
          paymentDueHours: Number(settings.paymentDueHours),
          uniqueCodeEnabled: settings.uniqueCodeEnabled === true,
          taxRate: Number(settings.taxRate),
          priceIncludesTax: settings.priceIncludesTax === true,
          autoCompleteDays: Number(settings.autoCompleteDays),
          reminderHoursBeforeDue: Number(settings.reminderHoursBeforeDue),
          exportTaxRate: Number(settings.exportTaxRate),
          exportPaymentDueHours: Number(settings.exportPaymentDueHours),
          freightQuoteValidDays: Number(settings.freightQuoteValidDays),
          freightQuoteMaxDays: Number(settings.freightQuoteMaxDays),
          rfqOfferValidDays: Number(settings.rfqOfferValidDays),
          rfqOfferMaxDays: Number(settings.rfqOfferMaxDays),
          rfqOfferAllowVoucher: settings.rfqOfferAllowVoucher === true,
          allowMultiFactoryOrders: settings.allowMultiFactoryOrders === true,
          installmentRemindBeforeDays: Number(settings.installmentRemindBeforeDays),
          installmentRemindOverdueDays: Number(settings.installmentRemindOverdueDays),
          invoiceSignerName: String(settings.invoiceSignerName).trim(),
          invoiceSignerTitle: String(settings.invoiceSignerTitle).trim(),
          invoiceCc: String(settings.invoiceCc).trim(),
        },
      });
      setSettings(settingsToForm(saved));
      setSettingsNotice(t('Pengaturan checkout disimpan.', 'Checkout settings saved.'));
    } catch (err) {
      if (err instanceof ApiError && err.status === 422) {
        setSettingsErrors(err.errors);
        setSettingsError(err.message);
      } else {
        setSettingsError(errorMessage(err));
      }
    } finally {
      setSettingsSaving(false);
    }
  }

  const numberField = (key: keyof CommerceSettingsData, label: string, hint: string, opts: { min: number; max: number; step?: number; suffix?: string }) =>
    settings && (
      <label>
        <span className="field-label">{label}</span>
        <div className="admin-input-suffix">
          <NumberInput min={opts.min} max={opts.max} step={opts.step ?? 1} value={String(settings[key])} onChange={(e) => setSettings({ ...settings, [key]: e.target.value })} required />
          {opts.suffix && <span>{opts.suffix}</span>}
        </div>
        <small className="admin-field-hint">{hint}</small>
        {firstError(settingsErrors, key) && <small className="cms-field-error">{firstError(settingsErrors, key)}</small>}
      </label>
    );

  return (
    <div>
      <AdminPageHead
        title={t('Pengaturan Checkout', 'Checkout Settings')}
        desc={t('Aturan batas waktu pembayaran, kode unik, dan pajak saat checkout.', 'Payment deadline, unique code, and tax rules at checkout.')}
      />

      <div style={{ maxWidth: 720 }}>
        <AdminCard title={t('Pengaturan checkout', 'Checkout settings')} desc={t('Berlaku untuk order baru; order yang sudah dibuat tidak berubah.', 'Applies to new orders; existing orders are not changed.')}>
          {settingsError && <p className="form-error">{settingsError}</p>}
          {settingsNotice && (
            <p className="admin-toast" role="status">
              {settingsNotice}
            </p>
          )}
          {!settings ? (
            <p className="admin-field-hint"><Spinner size={18} label={t('Memuat pengaturan...', 'Loading settings...')} /></p>
          ) : (
            <form className="admin-form" onSubmit={(e) => void submitSettings(e)}>
              {numberField('paymentDueHours', t('Batas waktu pembayaran', 'Payment deadline'), t('Order yang belum dibayar sampai batas ini otomatis kedaluwarsa dan stoknya dikembalikan.', 'Unpaid orders expire automatically after this period and stock is released.'), { min: 1, max: 720, suffix: t('jam', 'hours') })}
              {numberField('reminderHoursBeforeDue', t('Pengingat sebelum batas bayar', 'Reminder before deadline'), t('Email pengingat dikirim sekian jam sebelum batas waktu (0 = tanpa pengingat).', 'A reminder email is sent this many hours before the deadline (0 = no reminder).'), { min: 0, max: 168, suffix: t('jam', 'hours') })}
              <label className="cms-check">
                <input type="checkbox" checked={settings.uniqueCodeEnabled === true} onChange={(e) => setSettings({ ...settings, uniqueCodeEnabled: e.target.checked })} />
                <span>
                  {t('Kode unik transfer manual', 'Unique code for manual transfer')}
                  <small className="admin-field-hint" style={{ display: 'block' }}>
                    {t('Menambahkan 1-999 rupiah ke total agar transfer mudah dicocokkan.', 'Adds Rp 1-999 to the total so transfers are easy to match.')}
                  </small>
                </span>
              </label>
              {numberField('taxRate', t('Tarif PPN', 'VAT rate'), t('Persentase pajak untuk produk kena pajak (mis. 11).', 'Tax percentage for taxable products (e.g. 11).'), { min: 0, max: 100, step: 0.01, suffix: '%' })}
              <label className="cms-check">
                <input type="checkbox" checked={settings.priceIncludesTax === true} onChange={(e) => setSettings({ ...settings, priceIncludesTax: e.target.checked })} />
                <span>
                  {t('Harga produk sudah termasuk PPN', 'Product prices include VAT')}
                  <small className="admin-field-hint" style={{ display: 'block' }}>
                    {t('Aktif: PPN ditampilkan sebagai bagian dari harga. Nonaktif: PPN ditambahkan di atas subtotal.', 'On: VAT is shown as part of the price. Off: VAT is added on top of the subtotal.')}
                  </small>
                </span>
              </label>
              <div className="cms-check-field">
                <label className="cms-check">
                  <input type="checkbox" checked={settings.allowMultiFactoryOrders === true} onChange={(e) => setSettings({ ...settings, allowMultiFactoryOrders: e.target.checked })} />
                  <span>{t('Izinkan satu pesanan dari dua pabrik', 'Allow one order from two factories')}</span>
                </label>
                <small className="admin-field-hint">
                  {t(
                    'Aktif: Franco dihitung per pabrik asal dan Loco punya satu titik ambil per pabrik. Nonaktif: keranjang dipisah per kategori dan pabrik, dan setiap pabrik dipesan terpisah.',
                    'On: Franco shipping is calculated per factory and Loco has one pickup point per factory. Off: the cart is split by category and factory, and each factory is ordered separately.',
                  )}
                </small>
              </div>
              {numberField('autoCompleteDays', t('Selesai otomatis setelah diterima', 'Auto-complete after delivery'), t('Order berstatus "Diterima" ditutup otomatis setelah sekian hari bila customer tidak mengonfirmasi (0 = manual).', 'Delivered orders are closed automatically after this many days if the customer does not confirm (0 = manual).'), { min: 0, max: 90, suffix: t('hari', 'days') })}

              <h3 className="admin-subtitle" style={{ marginTop: 8 }}>{t('Ekspor', 'Export')}</h3>
              <p className="admin-field-hint">
                {t('Berlaku untuk order customer ekspor (USD) dengan cara serah terima berprofil pajak ekspor, mis. FOB Belawan.', 'Applies to export customer (USD) orders whose delivery term uses the export tax profile, e.g. FOB Belawan.')}
              </p>
              {numberField('exportTaxRate', t('Tarif PPN ekspor', 'Export VAT rate'), t('Persentase pajak untuk term berprofil pajak ekspor (bawaan 0 untuk ekspor barang).', 'Tax percentage for export-profile delivery terms (default 0 for goods exports).'), { min: 0, max: 100, step: 0.01, suffix: '%' })}
              {numberField('exportPaymentDueHours', t('Batas bayar ekspor', 'Export payment deadline'), t('Jam yang diberikan untuk transfer USD sebelum order kedaluwarsa (bawaan 120 jam karena transfer antarbank luar negeri lebih lama).', 'Hours allowed for the USD transfer before the order expires (default 120 hours because international transfers take longer).'), { min: 1, max: 720, suffix: t('jam', 'hours') })}
              {numberField('freightQuoteValidDays', t('Masa berlaku penawaran (hari)', 'Quote validity (days)'), t('Order CIF: masa berlaku bawaan penawaran ongkir admin bila tanggal "Berlaku sampai" dikosongkan (bawaan 7 hari). Admin masih bisa memperpanjang per penawaran.', 'CIF orders: default validity of an admin freight quote when "Valid until" is left empty (default 7 days). Admins can still extend each quote.'), { min: 1, max: 90, suffix: t('hari', 'days') })}
              {numberField('freightQuoteMaxDays', t('Batas tunggu penawaran (hari)', 'Quote waiting limit (days)'), t('Order CIF yang menunggu ongkir lebih lama dari ini tanpa penawaran yang masih berlaku dibatalkan sistem dan stoknya dilepas (bawaan 30 hari).', 'CIF orders waiting longer than this without a valid quote are cancelled by the system and the stock is released (default 30 days).'), { min: 1, max: 365, suffix: t('hari', 'days') })}

              <h3 className="admin-subtitle" style={{ marginTop: 8 }}>{t('Penawaran harga (RFQ)', 'Price offers (RFQ)')}</h3>
              {numberField('rfqOfferValidDays', t('Masa berlaku penawaran harga (hari)', 'Price offer validity (days)'), t('Masa berlaku bawaan penawaran harga bila "Berlaku sampai" dikosongkan, juga untuk harga balasan yang diterima (bawaan 14 hari).', 'Default validity of a price offer when "Valid until" is left empty, also for accepted counter-offers (default 14 days).'), { min: 1, max: 90, suffix: t('hari', 'days') })}
              <div className="cms-check-field">
                <label className="cms-check">
                  <input type="checkbox" checked={settings.rfqOfferAllowVoucher === true} onChange={(e) => setSettings({ ...settings, rfqOfferAllowVoucher: e.target.checked })} />
                  <span>{t('Voucher boleh dipakai di pesanan dari penawaran harga', 'Allow vouchers on orders from a price offer')}</span>
                </label>
                <small className="admin-field-hint">
                  {t('Nonaktif: kolom voucher disembunyikan saat checkout penawaran, karena harganya sudah hasil negosiasi.', 'Off: the voucher field is hidden when checking out an offer, because the price is already negotiated.')}
                </small>
              </div>
              {numberField('rfqOfferMaxDays', t('Batas masa berlaku penawaran harga (hari)', 'Longest price offer validity (days)'), t('Tanggal berlaku penawaran harga paling jauh sekian hari dari hari ini (bawaan 60 hari).', 'A price offer can be valid for at most this many days from today (default 60 days).'), { min: 1, max: 365, suffix: t('hari', 'days') })}

              <h3 className="admin-subtitle" style={{ marginTop: 8 }}>{t('Termin pembayaran', 'Payment installments')}</h3>
              <p className="admin-field-hint">
                {t(
                  'Berlaku untuk pesanan yang syarat pembayarannya bertahap, mis. uang muka 30% dan pelunasan 70%. Persen, kapan ditagih, dan jatuh tempo (hari) tiap termin diatur per syarat pembayaran. Termin yang terlambat tidak membatalkan pesanan.',
                  'Applies to orders whose payment term is staged, e.g. 30% down payment and 70% balance. Percent, billing moment and due days of each installment are set per payment term. An overdue installment does not cancel the order.',
                )}
              </p>
              <div>
                <Link href="/admin/payment-terms" className="btn btn-line btn-sm">
                  {t('Atur jadwal termin di Syarat Pembayaran', 'Edit installment schedules in Payment Terms')}
                </Link>
              </div>
              {numberField('installmentRemindBeforeDays', t('Pengingat termin sebelum jatuh tempo', 'Installment reminder before due date'), t('Email dan notifikasi dikirim sekali, sekian hari sebelum termin jatuh tempo (bawaan 3; 0 = tanpa pengingat).', 'An email and notification are sent once, this many days before the installment is due (default 3; 0 = no reminder).'), { min: 0, max: 60, suffix: t('hari', 'days') })}
              {numberField('installmentRemindOverdueDays', t('Pengingat termin terlambat', 'Overdue installment reminder'), t('Selama termin belum dibayar setelah jatuh tempo, pengingat dikirim ulang tiap sekian hari (bawaan 3; 0 = tanpa pengingat).', 'While an installment stays unpaid after its due date, the reminder is sent again every this many days (default 3; 0 = no reminder).'), { min: 0, max: 60, suffix: t('hari', 'days') })}

              <h3 className="admin-subtitle" style={{ marginTop: 8 }}>{t('Invoice', 'Invoice')}</h3>
              <p className="admin-field-hint">
                {t('Gambar kop dan kaki surat cetakan invoice diatur di', 'The invoice letterhead header/footer images are set in')}{' '}
                <a href="/admin/site-settings">{t('Pengaturan Situs → Kop & kaki invoice', 'Site Settings → Invoice letterhead')}</a>.
              </p>
              <p className="admin-field-hint">
                {t('Pola nomor invoice dan proforma, format, penanda tangan, dan kop per kategori diatur di', 'Invoice and proforma number patterns, layout, signatory and letterhead per category are set in')}{' '}
                <a href="/admin/product-categories">{t('Kategori Produk', 'Product Categories')}</a>.{' '}
                {t('Penanda tangan di bawah ini dipakai bila kategori tidak mengisinya.', 'The signatory below is used when the category leaves it empty.')}
              </p>
              <div className="admin-form-row">
                <label>
                  <span className="field-label">{t('Nama penanda tangan', 'Signatory name')}</span>
                  <input value={String(settings.invoiceSignerName)} onChange={(e) => setSettings({ ...settings, invoiceSignerName: e.target.value })} maxLength={120} />
                </label>
                <label>
                  <span className="field-label">{t('Jabatan penanda tangan', 'Signatory title')}</span>
                  <input value={String(settings.invoiceSignerTitle)} onChange={(e) => setSettings({ ...settings, invoiceSignerTitle: e.target.value })} maxLength={120} />
                </label>
              </div>
              <label>
                <span className="field-label">{t('Tembusan (cc)', 'Copies (cc)')}</span>
                <input value={String(settings.invoiceCc)} onChange={(e) => setSettings({ ...settings, invoiceCc: e.target.value })} maxLength={120} placeholder="ATU, File" />
                <small className="admin-field-hint">{t('Dipisah koma; tampil di kiri bawah cetakan invoice.', 'Comma-separated; shown at the bottom left of the printed invoice.')}</small>
              </label>
              <div className="admin-modal-actions" style={{ borderTop: 0, paddingTop: 0 }}>
                <button type="submit" className="btn btn-solid btn-sm" disabled={settingsSaving}>
                  {settingsSaving ? t('Menyimpan...', 'Saving...') : t('Simpan pengaturan', 'Save settings')}
                </button>
              </div>
            </form>
          )}
        </AdminCard>

        <p className="admin-field-hint" style={{ marginTop: 14 }}>
          {t('Biaya yang ditambahkan ke order diatur di menu', 'Fees added to orders are managed under')}{' '}
          <Link href="/admin/additional-fees" className="link">
            {t('Biaya Tambahan', 'Additional Fees')}
          </Link>
          {t(', ongkos kirim di menu', ', shipping costs under')}{' '}
          <Link href="/admin/shipping" className="link">
            {t('Ongkir', 'Shipping Rates')}
          </Link>
          .
        </p>
      </div>
    </div>
  );
}
