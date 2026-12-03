'use client';

// Formulir permintaan penawaran harga (RFQ) atau permintaan sampel (ASUMSI A-100, A-101). Dipakai situs publik
// (/permintaan/penawaran, /permintaan/sampel) dan portal customer (/dashboard/permintaan/...). Customer login diisi awal
// dari profil + alamat utama (GET /customer/requests/prefill); tamu mengisi sendiri. RFQ boleh membawa satu lampiran
// (PDF/gambar) lewat multipart `payload` + `attachment`.
import { useEffect, useMemo, useState, type FormEvent } from 'react';
import Link from 'next/link';
import Icon from '@/components/Icon';
import Spinner from '@/components/Spinner';
import RequestAddressFields from '@/components/RequestAddressFields';
import RequestItemsEditor, { emptyItem } from '@/components/RequestItemsEditor';
import RequesterFields from '@/components/RequesterFields';
import { useAuth } from '@/components/AuthProvider';
import { useLang } from '@/components/LanguageProvider';
import { api, apiUpload, errorMessage, fieldErrors } from '@/lib/api';
import { toastError, toastOk, toastWarn } from '@/components/Toast';
import {
  DEFAULT_BUSINESS_TYPES,
  addressPayload,
  emptyAddress,
  emptyRequester,
  requestFormHref,
  requestTrackHref,
  type RequestAddress,
  type RequestConfig,
  type RequestItemInput,
  type RequestKind,
  type RequesterInput,
} from '@/lib/requests';
import type { Product } from '@/lib/types';
import { isEmail, isPhone, validationText } from '@/lib/validation';

export interface RequestFormProps {
  kind: RequestKind;
  /** Slug produk yang dipilih dari halaman produk/katalog (?product=). */
  productSlug?: string | null;
  /** Di portal customer: tautan hasil tetap di /dashboard. */
  portal?: boolean;
}

interface Receipt {
  number: string;
  kind: RequestKind;
  status: string;
  createdAt: string;
}

interface Prefill extends Omit<RequesterInput, 'remark' | 'businessType' | 'businessTypeOther'> {
  businessType: string | null;
  businessTypeOther: string | null;
}

const ATTACHMENT_ACCEPT = 'application/pdf,image/jpeg,image/png,image/webp';

export default function RequestForm({ kind, productSlug, portal = false }: RequestFormProps) {
  const { lang } = useLang();
  const t = (id: string, en: string) => (lang === 'en' ? en : id);
  const { customer } = useAuth();

  const [config, setConfig] = useState<RequestConfig | null>(null);
  const [products, setProducts] = useState<Product[]>([]);
  const [loading, setLoading] = useState(true);
  const [requester, setRequester] = useState<RequesterInput>(emptyRequester);
  const [items, setItems] = useState<RequestItemInput[]>([emptyItem()]);
  const [sameAsCompany, setSameAsCompany] = useState(true);
  const [shipping, setShipping] = useState<RequestAddress>(() => emptyAddress());
  const [attachment, setAttachment] = useState<File | null>(null);
  const [busy, setBusy] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [receipt, setReceipt] = useState<Receipt | null>(null);

  // Konfigurasi + daftar produk terbit (maks. 100) untuk pilihan produk.
  useEffect(() => {
    let active = true;
    Promise.all([
      api<RequestConfig>('/requests/config').catch(() => null),
      api<Product[]>('/catalog/products?perPage=100').catch(() => [] as Product[]),
    ]).then(([cfg, list]) => {
      if (!active) return;
      setConfig(cfg);
      setProducts(Array.isArray(list) ? list : []);
      const preset = productSlug ? (list || []).find((p) => p.slug === productSlug) : null;
      if (preset) setItems([emptyItem(preset.id)]);
      setLoading(false);
    });
    return () => {
      active = false;
    };
  }, [productSlug]);

  // Customer login: isi awal dari profil dan alamat utama.
  useEffect(() => {
    if (!customer) return;
    let active = true;
    api<Prefill>('/customer/requests/prefill')
      .then((data) => {
        if (!active) return;
        setRequester((prev) => ({
          ...prev,
          companyName: prev.companyName || data.companyName,
          companyAddress: prev.companyAddress.addressLine ? prev.companyAddress : { ...emptyAddress(), ...data.companyAddress },
          picName: prev.picName || data.picName,
          picPhone: prev.picPhone || data.picPhone,
          picEmail: prev.picEmail || data.picEmail,
        }));
      })
      .catch(() => undefined);
    return () => {
      active = false;
    };
  }, [customer]);

  const businessTypes = config?.businessTypes?.length ? config.businessTypes : DEFAULT_BUSINESS_TYPES;
  const maxItems = config?.maxItems || 20;
  const maxKb = config?.attachmentMaxKb || 10240;

  const shippingAddress = useMemo(() => (sameAsCompany ? requester.companyAddress : shipping), [sameAsCompany, requester.companyAddress, shipping]);

  function clientErrors(): Record<string, string> {
    const out: Record<string, string> = {};
    if (!isPhone(requester.picPhone)) out.picPhone = validationText.phone[lang];
    if (!isEmail(requester.picEmail)) out.picEmail = validationText.email[lang];
    if (kind === 'sample') {
      const prefix = sameAsCompany ? 'companyAddress' : 'shippingAddress';
      if (shippingAddress.lat == null || shippingAddress.lng == null) {
        out[`${prefix}.lat`] = t('Tandai lokasi pengiriman sampel di peta.', 'Place the sample delivery location on the map.');
      }
      if (!(shippingAddress.postalCode || '').trim()) out[`${prefix}.postalCode`] = t('Kode pos wajib untuk pengiriman sampel.', 'A postal code is required for sample delivery.');
    }
    if (attachment && attachment.size > maxKb * 1024) {
      out.attachment = t(`Ukuran lampiran maksimal ${Math.round(maxKb / 1024)} MB.`, `The attachment may be at most ${Math.round(maxKb / 1024)} MB.`);
    }
    return out;
  }

  async function handleSubmit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    if (busy) return;
    const local = clientErrors();
    setErrors(local);
    if (Object.keys(local).length > 0) {
      toastWarn(t('Periksa kembali isian yang ditandai', 'Please check the highlighted fields'), Object.values(local)[0]);
      return;
    }

    const payload: Record<string, unknown> = {
      companyName: requester.companyName.trim(),
      businessType: requester.businessType,
      businessTypeOther: requester.businessType === 'other' ? requester.businessTypeOther.trim() : null,
      companyAddress: addressPayload(requester.companyAddress),
      picName: requester.picName.trim(),
      picPhone: requester.picPhone,
      picEmail: requester.picEmail.trim(),
      remark: requester.remark.trim() || null,
      // Sampel: tanpa jumlah, tim IKN menentukannya saat menyetujui (ASUMSI A-112).
      items: items.map((item) =>
        kind === 'rfq' ? { productId: item.productId, quantity: item.quantity, specNote: item.specNote.trim() || null } : { productId: item.productId, specNote: item.specNote.trim() || null },
      ),
      productSlug: productSlug || null,
    };
    if (kind === 'sample') {
      payload.shippingSameAsCompany = sameAsCompany;
      if (!sameAsCompany) payload.shippingAddress = addressPayload(shipping);
    }

    setBusy(true);
    try {
      const path = kind === 'rfq' ? '/quote-requests' : '/sample-requests';
      let result: Receipt;
      if (kind === 'rfq' && attachment) {
        const form = new FormData();
        form.append('payload', JSON.stringify(payload));
        form.append('attachment', attachment);
        result = await apiUpload<Receipt>(path, form);
      } else {
        result = await api<Receipt>(path, { method: 'POST', body: payload });
      }
      setReceipt(result);
      toastOk(t('Permintaan terkirim', 'Request sent'), result.number);
      window.scrollTo({ top: 0, behavior: 'smooth' });
    } catch (err) {
      setErrors(fieldErrors(err));
      toastError(errorMessage(err, t('Permintaan gagal dikirim. Coba lagi.', 'The request could not be sent. Please try again.')));
    } finally {
      setBusy(false);
    }
  }

  if (receipt) {
    return (
      <div className="req-success">
        <div className="vm-icon">
          <Icon name="checkCircle" size={38} />
        </div>
        <h2 className="h3">{t('Permintaan terkirim', 'Request sent')}</h2>
        <p>
          {t('Nomor permintaan Anda', 'Your request number')}: <strong className="mono">{receipt.number}</strong>
        </p>
        <p>
          {t(
            'Kami mengirim email konfirmasi berisi tautan untuk melihat status permintaan ini kapan saja. Tim kami akan meninjaunya dan mengabari Anda.',
            'We sent a confirmation email with a link to check the status of this request at any time. Our team will review it and get back to you.',
          )}
        </p>
        <div className="req-success-actions">
          <Link href={portal ? requestTrackHref(true, receipt.number) : requestTrackHref(false)} className="btn btn-solid btn-sm">
            {t('Lihat status permintaan', 'View request status')} <Icon name="arrow" />
          </Link>
          <button
            type="button"
            className="btn btn-line btn-sm"
            onClick={() => {
              setReceipt(null);
              setItems([emptyItem()]);
              setAttachment(null);
              setRequester((prev) => ({ ...prev, remark: '' }));
            }}
          >
            {t('Kirim permintaan lain', 'Send another request')}
          </button>
        </div>
      </div>
    );
  }

  if (loading) return <Spinner block label={t('Memuat formulir…', 'Loading form…')} />;

  return (
    <form className="form req-form" onSubmit={handleSubmit} noValidate={false}>
      <fieldset className="req-fieldset">
        <legend className="req-legend">{kind === 'rfq' ? t('Produk yang diminta', 'Requested products') : t('Sampel yang diminta', 'Requested samples')}</legend>
        {kind === 'sample' && (
          <p className="req-hint">
            {t('Pilih produk yang ingin dicoba. Jumlah sampel ditentukan tim kami saat meninjau permintaan Anda.', 'Choose the products you want to try. Our team sets the sample quantity when reviewing your request.')}
          </p>
        )}
        <RequestItemsEditor
          withQuantity={kind === 'rfq'}
          items={items}
          onChange={setItems}
          products={products}
          maxItems={maxItems}
          errors={errors}
          noteLabel={kind === 'sample' ? t('Keperluan / catatan (opsional)', 'Purpose / note (optional)') : undefined}
        />
      </fieldset>

      <RequesterFields value={requester} onChange={setRequester} businessTypes={businessTypes} errors={errors} />

      {kind === 'sample' && (
        <fieldset className="req-fieldset">
          <legend className="req-legend">{t('Alamat kirim sampel', 'Sample shipping address')}</legend>
          <label className="addr-check req-check">
            <input type="checkbox" checked={sameAsCompany} onChange={(e) => setSameAsCompany(e.target.checked)} />
            <span>{t('Sama dengan alamat perusahaan', 'Same as company address')}</span>
          </label>
          {sameAsCompany ? (
            <>
              <p className="req-hint">
                {t(
                  'Sampel dikirim ke alamat perusahaan di atas. Pastikan kode pos dan titik peta di sana sudah terisi.',
                  'Samples go to the company address above. Make sure its postal code and map pin are filled in.',
                )}
              </p>
              {(errors['companyAddress.lat'] || errors['companyAddress.postalCode']) && (
                <p className="form-error" role="alert">{errors['companyAddress.lat'] || errors['companyAddress.postalCode']}</p>
              )}
            </>
          ) : (
            <div className="co-fields">
              <RequestAddressFields
                value={shipping}
                onChange={setShipping}
                prefix="shippingAddress"
                errors={errors}
                pinRequired
                postalRequired
                pinHint={t('Titik ini dipakai kurir untuk mengantar sampel.', 'The courier uses this pin to deliver the samples.')}
              />
            </div>
          )}
        </fieldset>
      )}

      <fieldset className="req-fieldset">
        <legend className="req-legend">{t('Catatan', 'Remark')}</legend>
        <div className="co-fields">
          <label className="co-full">
            <span className="label">{t('Catatan tambahan (opsional)', 'Additional remark (optional)')}</span>
            <textarea
              rows={3}
              maxLength={2000}
              value={requester.remark}
              onChange={(e) => setRequester((prev) => ({ ...prev, remark: e.target.value }))}
              placeholder={
                kind === 'rfq'
                  ? t('Mis. jadwal kebutuhan, tujuan pengiriman, syarat pembayaran yang diinginkan', 'E.g. delivery schedule, destination, preferred payment terms')
                  : t('Mis. rencana pemakaian sampel', 'E.g. how you plan to test the samples')
              }
            />
            {errors.remark && <small className="form-error">{errors.remark}</small>}
          </label>
          {kind === 'rfq' && (
            <label className="co-full">
              <span className="label">{t('Lampiran (opsional)', 'Attachment (optional)')}</span>
              <input type="file" accept={ATTACHMENT_ACCEPT} onChange={(e) => setAttachment(e.target.files?.[0] || null)} />
              <small className="req-hint">
                {t(`PDF atau gambar, maksimal ${Math.round(maxKb / 1024)} MB. Mis. gambar teknik atau lembar spesifikasi.`, `PDF or image, up to ${Math.round(maxKb / 1024)} MB. E.g. an engineering drawing or spec sheet.`)}
              </small>
              {errors.attachment && <small className="form-error">{errors.attachment}</small>}
            </label>
          )}
        </div>
      </fieldset>

      <div className="req-submit">
        <button type="submit" className="btn btn-solid" disabled={busy}>
          {busy ? t('Mengirim…', 'Sending…') : <>{kind === 'rfq' ? t('Kirim permintaan penawaran', 'Send quote request') : t('Kirim permintaan sampel', 'Send sample request')} <Icon name="arrow" /></>}
        </button>
        <Link href={requestFormHref(kind === 'rfq' ? 'sample' : 'rfq', portal, productSlug)} className="link">
          {kind === 'rfq' ? t('Butuh sampel dulu? Minta sampel', 'Need samples first? Request samples') : t('Butuh harga? Minta penawaran', 'Need a price? Request a quote')}
        </Link>
      </div>
    </form>
  );
}
