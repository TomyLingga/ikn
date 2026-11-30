'use client';

// Kerangka halaman publik permintaan (ASUMSI A-100): kepala halaman dua bahasa + formulir RFQ/sampel atau form lacak.
import Link from 'next/link';
import Breadcrumb from '@/components/Breadcrumb';
import Icon from '@/components/Icon';
import RequestForm from '@/components/RequestForm';
import RequestTracker from '@/components/RequestTracker';
import { useAuth } from '@/components/AuthProvider';
import { useLang } from '@/components/LanguageProvider';
import { requestFormHref } from '@/lib/requests';

export type RequestPageMode = 'rfq' | 'sample' | 'track';

const COPY = {
  rfq: {
    label: { id: 'Penawaran harga', en: 'Price quote' },
    title: { id: 'Minta penawaran harga.', en: 'Request a price quote.' },
    lead: {
      id: 'Isi produk, jumlah, dan data perusahaan Anda. Tim penjualan kami meninjau permintaan dan mengabari lewat email.',
      en: 'Fill in the products, quantities and your company details. Our sales team reviews the request and replies by email.',
    },
  },
  sample: {
    label: { id: 'Sampel produk', en: 'Product samples' },
    title: { id: 'Minta sampel produk.', en: 'Request product samples.' },
    lead: {
      id: 'Tim kami meninjau setiap permintaan sampel, lalu mengabari keputusan dan siapa yang menanggung ongkos kirim.',
      en: 'Our team reviews each sample request, then lets you know the decision and who pays for shipping.',
    },
  },
  track: {
    label: { id: 'Lacak permintaan', en: 'Track request' },
    title: { id: 'Status permintaan Anda.', en: 'Your request status.' },
    lead: {
      id: 'Masukkan nomor permintaan dan email PIC, atau buka tautan dari email konfirmasi.',
      en: 'Enter the request number and PIC email, or open the link from the confirmation email.',
    },
  },
} as const;

export default function RequestPublicPage({ mode, productSlug, token }: { mode: RequestPageMode; productSlug?: string | null; token?: string | null }) {
  const { lang } = useLang();
  const { customer } = useAuth();
  const t = (id: string, en: string) => (lang === 'en' ? en : id);
  const copy = COPY[mode];

  return (
    <>
      <section className="pagehead commerce-head">
        <div className="container">
          <Breadcrumb
            items={[
              { label: t('Beranda', 'Home'), href: '/' },
              ...(mode === 'track' ? [] : [{ label: t('Permintaan', 'Requests'), href: '/permintaan' }]),
              { label: copy.label[lang] },
            ]}
          />
          <span className="label label-amber">/ {copy.label[lang]}</span>
          <h1 className="display pagehead-title">{copy.title[lang]}</h1>
          <p className="req-lead">{copy.lead[lang]}</p>
          {mode === 'track' && (
            <div className="req-head-actions">
              <Link href={requestFormHref('rfq', false)} className="btn btn-line btn-sm">
                <Icon name="tag" size={15} /> {t('Minta penawaran', 'Request a quote')}
              </Link>
              <Link href={requestFormHref('sample', false)} className="btn btn-line btn-sm">
                <Icon name="flask" size={15} /> {t('Minta sampel', 'Request samples')}
              </Link>
            </div>
          )}
        </div>
      </section>

      <section className="section-tight">
        <div className="container req-container">
          {customer && mode !== 'track' && (
            <p className="req-hint req-portal-note">
              {t('Anda masuk sebagai customer. Permintaan ini juga tampil di portal pada menu', 'You are logged in. This request will also appear in the portal under')}{' '}
              <Link href="/dashboard/permintaan">{t('Permintaan saya', 'My requests')}</Link>.
            </p>
          )}
          {mode === 'track' ? <RequestTracker token={token} /> : <RequestForm kind={mode} productSlug={productSlug} />}
        </div>
      </section>
    </>
  );
}
