'use client';

// Portal "Permintaan saya" (ASUMSI A-100): RFQ dan sampel milik akun, termasuk permintaan tamu dengan email akun yang
// sudah terverifikasi (ditautkan saat login). GET /customer/requests?kind=.
import { useEffect, useState } from 'react';
import Link from 'next/link';
import EmptyState from '@/components/EmptyState';
import Icon from '@/components/Icon';
import Spinner from '@/components/Spinner';
import StatusBadge from '@/components/StatusBadge';
import { useLang } from '@/components/LanguageProvider';
import { api, errorMessage } from '@/lib/api';
import { tr } from '@/lib/cms';
import { formatDate } from '@/lib/format';
import { REQUEST_KIND_LABELS, formatQuantity, requestFormHref, requestStatusLabel, requestStatusTone, type RequestKind, type RequestSummary } from '@/lib/requests';

type Filter = 'all' | RequestKind;

export default function CustomerRequests() {
  const { lang } = useLang();
  const t = (id: string, en: string) => (lang === 'en' ? en : id);
  const [filter, setFilter] = useState<Filter>('all');
  const [rows, setRows] = useState<RequestSummary[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  useEffect(() => {
    let active = true;
    setLoading(true);
    setError('');
    api<RequestSummary[]>(`/customer/requests${filter === 'all' ? '' : `?kind=${filter}`}`)
      .then((data) => active && setRows(data))
      .catch((err) => active && setError(errorMessage(err)))
      .finally(() => active && setLoading(false));
    return () => {
      active = false;
    };
  }, [filter]);

  const tabs: { key: Filter; label: string }[] = [
    { key: 'all', label: t('Semua', 'All') },
    { key: 'rfq', label: t('Penawaran', 'Quotes') },
    { key: 'sample', label: t('Sampel', 'Samples') },
  ];

  return (
    <div>
      <div className="req-toolbar">
        <div className="req-tabs" role="group" aria-label={t('Jenis permintaan', 'Request type')}>
          {tabs.map((tab) => (
            <button key={tab.key} type="button" aria-pressed={filter === tab.key} onClick={() => setFilter(tab.key)}>
              {tab.label}
            </button>
          ))}
        </div>
        <div className="req-cta-actions">
          <Link href={requestFormHref('rfq', true)} className="btn btn-solid btn-sm">
            <Icon name="tag" size={15} /> {t('Minta penawaran', 'Request a quote')}
          </Link>
          <Link href={requestFormHref('sample', true)} className="btn btn-line btn-sm">
            <Icon name="flask" size={15} /> {t('Minta sampel', 'Request samples')}
          </Link>
        </div>
      </div>

      {error && <p className="form-error" role="alert">{error}</p>}
      {loading ? (
        <Spinner block label={t('Memuat permintaan…', 'Loading requests…')} />
      ) : rows.length === 0 ? (
        <EmptyState
          icon="orders"
          title={t('Belum ada permintaan', 'No requests yet')}
          body={t('Permintaan penawaran dan sampel yang Anda kirim akan tampil di sini.', 'Quote and sample requests you send will appear here.')}
        />
      ) : (
        <div className="req-list">
          {rows.map((row) => (
            <Link key={row.number} href={`/dashboard/permintaan/${row.number}`} className="req-row">
              <div>
                <span className="req-row-number">{row.number}</span>
                <div className="req-row-sub">
                  {tr(REQUEST_KIND_LABELS[row.kind], lang)} · {formatDate(row.createdAt, lang)}
                </div>
                <div className="req-row-sub">
                  {row.items
                    .slice(0, 3)
                    .map((item) => `${tr(item.productName, lang)} (${formatQuantity(item.quantity, lang)} ${item.unit || ''})`.trim())
                    .join(', ')}
                  {row.itemCount > 3 ? ` +${row.itemCount - 3}` : ''}
                </div>
              </div>
              <div className="req-row-side">
                <StatusBadge label={requestStatusLabel(row.kind, row.status, lang)} tone={requestStatusTone(row.status)} small />
                <Icon name="chevronRight" size={16} />
              </div>
            </Link>
          ))}
        </div>
      )}
    </div>
  );
}
