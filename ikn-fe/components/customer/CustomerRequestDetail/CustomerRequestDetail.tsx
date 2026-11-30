'use client';

// Detail permintaan RFQ/sampel di portal customer (GET /customer/requests/{number}).
import { useEffect, useState } from 'react';
import Link from 'next/link';
import Icon from '@/components/Icon';
import RequestDetailView from '@/components/RequestDetailView';
import RfqOfferPanel from '@/components/RfqOfferPanel';
import Spinner from '@/components/Spinner';
import { useLang } from '@/components/LanguageProvider';
import { api, errorMessage } from '@/lib/api';
import type { RequestDetail } from '@/lib/requests';

export default function CustomerRequestDetail({ number }: { number: string }) {
  const { lang } = useLang();
  const t = (id: string, en: string) => (lang === 'en' ? en : id);
  const [request, setRequest] = useState<RequestDetail | null>(null);
  const [error, setError] = useState('');

  useEffect(() => {
    let active = true;
    api<RequestDetail>(`/customer/requests/${encodeURIComponent(number)}`)
      .then((data) => active && setRequest(data))
      .catch((err) => active && setError(errorMessage(err)));
    return () => {
      active = false;
    };
  }, [number]);

  return (
    <div className="req-track">
      <Link href="/dashboard/permintaan" className="link req-back">
        <Icon name="chevronLeft" size={15} /> {t('Permintaan saya', 'My requests')}
      </Link>
      {error ? <p className="form-error" role="alert">{error}</p> : request ? <RequestDetailView request={request} offerSlot={<RfqOfferPanel request={request} portal onChange={setRequest} />} /> : <Spinner block label={t('Memuat permintaan…', 'Loading request…')} />}
    </div>
  );
}
