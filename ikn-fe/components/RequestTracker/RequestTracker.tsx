'use client';

// Lacak permintaan RFQ/sampel tanpa login (ASUMSI A-100): nomor + email PIC (POST /requests/track) atau tautan bertoken
// dari email (GET /requests/track/{token}). Hasil tidak cocok selalu "tidak ditemukan".
import { useEffect, useState, type FormEvent } from 'react';
import Link from 'next/link';
import Icon from '@/components/Icon';
import Spinner from '@/components/Spinner';
import RequestDetailView from '@/components/RequestDetailView';
import RfqOfferPanel from '@/components/RfqOfferPanel';
import { useLang } from '@/components/LanguageProvider';
import { api, errorMessage } from '@/lib/api';
import { toastError } from '@/components/Toast';
import { requestFormHref, type RequestDetail } from '@/lib/requests';
import { emailError } from '@/lib/validation';

export default function RequestTracker({ token }: { token?: string | null }) {
  const { lang } = useLang();
  const t = (id: string, en: string) => (lang === 'en' ? en : id);
  const [number, setNumber] = useState('');
  const [email, setEmail] = useState('');
  const [busy, setBusy] = useState(false);
  // Hanya untuk tautan bertoken yang gagal dibuka saat halaman dimuat; hasil pencarian yang gagal tampil sebagai toast.
  const [error, setError] = useState('');
  const [request, setRequest] = useState<RequestDetail | null>(null);

  useEffect(() => {
    if (!token) return;
    let active = true;
    setBusy(true);
    api<RequestDetail>(`/requests/track/${encodeURIComponent(token)}`)
      .then((data) => active && setRequest(data))
      .catch((err) => active && setError(errorMessage(err, t('Tautan tidak berlaku. Masukkan nomor dan email permintaan.', 'This link is not valid. Enter the request number and email.'))))
      .finally(() => active && setBusy(false));
    return () => {
      active = false;
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [token]);

  async function lookup(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    if (busy) return;
    setBusy(true);
    setError('');
    try {
      setRequest(await api<RequestDetail>('/requests/track', { method: 'POST', body: { number: number.trim(), email: email.trim() } }));
    } catch (err) {
      setRequest(null);
      toastError(errorMessage(err, t('Permintaan tidak ditemukan.', 'Request not found.')));
    } finally {
      setBusy(false);
    }
  }

  if (request) {
    return (
      <div className="req-track">
        <button type="button" className="link req-back" onClick={() => setRequest(null)}>
          <Icon name="chevronLeft" size={15} /> {t('Cari permintaan lain', 'Look up another request')}
        </button>
        <RequestDetailView request={request} offerSlot={<RfqOfferPanel request={request} />} />
      </div>
    );
  }

  return (
    <div className="req-track">
      {busy && token ? (
        <Spinner block label={t('Membuka permintaan…', 'Opening request…')} />
      ) : (
        <form className="form req-form req-track-form" onSubmit={lookup}>
          <div className="co-fields">
            <label>
              <span className="label">{t('Nomor permintaan', 'Request number')}</span>
              <input value={number} onChange={(e) => setNumber(e.target.value.toUpperCase())} required maxLength={20} placeholder="RFQ-202611-0001" className="mono" />
            </label>
            <label>
              <span className="label">{t('Email PIC', 'PIC email')}</span>
              <input type="email" value={email} onChange={(e) => setEmail(e.target.value)} required maxLength={190} autoComplete="email" />
              {emailError(email, lang) && <small className="form-error">{emailError(email, lang)}</small>}
            </label>
          </div>
          {error && <p className="form-error" role="alert">{error}</p>}
          <div className="req-submit">
            <button type="submit" className="btn btn-solid" disabled={busy}>
              {busy ? t('Mencari…', 'Searching…') : <>{t('Lihat permintaan', 'View request')} <Icon name="search" /></>}
            </button>
          </div>
          <p className="req-hint">
            {t('Nomor permintaan ada di email konfirmasi. Belum punya permintaan?', 'The request number is in the confirmation email. No request yet?')}{' '}
            <Link href={requestFormHref('rfq', false)}>{t('Minta penawaran', 'Request a quote')}</Link>
            {' · '}
            <Link href={requestFormHref('sample', false)}>{t('Minta sampel', 'Request samples')}</Link>
          </p>
        </form>
      )}
    </div>
  );
}
