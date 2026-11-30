'use client';

// Daftar admin permintaan penawaran (RFQ) atau sampel (ASUMSI A-100, A-101): tab status (meta.counts), pencarian,
// baris menuju halaman detail. GET /admin/quote-requests | /admin/sample-requests (modul orders).
import { useCallback, useEffect, useState, type FormEvent } from 'react';
import Link from 'next/link';
import { useRouter } from 'next/navigation';
import StatusBadge from '@/components/StatusBadge';
import { AdminPageHead, DataTable, RowActions, type Column } from '@/components/admin/AdminPage';
import AdminTabs, { type AdminTab } from '@/components/admin/AdminTabs';
import { Pager } from '@/components/admin/cms';
import { useLang } from '@/components/LanguageProvider';
import { apiPaged, errorMessage } from '@/lib/api';
import type { CountsMeta } from '@/lib/admin';
import { tr } from '@/lib/cms';
import { countryName, useCountries } from '@/lib/countries';
import { formatDateTime } from '@/lib/format';
import {
  QUOTE_REQUEST_STATUSES,
  SAMPLE_REQUEST_STATUSES,
  SHIPPING_PAYER_LABELS,
  formatQuantity,
  requestStatusLabel,
  requestStatusTone,
  type RequestKind,
  type RequestSummary,
} from '@/lib/requests';

const PER_PAGE = 20;

export default function AdminRequests({ kind }: { kind: RequestKind }) {
  const { lang } = useLang();
  const t = (id: string, en: string) => (lang === 'en' ? en : id);
  const router = useRouter();
  const { countries } = useCountries();
  const base = kind === 'rfq' ? '/admin/quote-requests' : '/admin/sample-requests';
  const statuses: string[] = kind === 'rfq' ? QUOTE_REQUEST_STATUSES : SAMPLE_REQUEST_STATUSES;

  const [tab, setTab] = useState<string>('open');
  const [search, setSearch] = useState('');
  const [q, setQ] = useState('');
  const [page, setPage] = useState(1);
  const [rows, setRows] = useState<RequestSummary[]>([]);
  const [meta, setMeta] = useState<CountsMeta>({ page: 1, perPage: PER_PAGE, total: 0, lastPage: 1 });
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  const load = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const params = new URLSearchParams({ page: String(page), perPage: String(PER_PAGE) });
      if (tab !== 'all') params.set('status', tab);
      if (q) params.set('q', q);
      const result = await apiPaged<RequestSummary>(`${base}?${params.toString()}`);
      setRows(result.items);
      setMeta(result.meta as CountsMeta);
    } catch (err) {
      setError(errorMessage(err));
    } finally {
      setLoading(false);
    }
  }, [base, page, q, tab]);

  useEffect(() => {
    void load();
  }, [load]);

  const counts = meta.counts || {};
  const openStatuses = kind === 'rfq' ? ['new', 'in_progress'] : ['new', 'approved', 'shipped'];
  const tabs: AdminTab<string>[] = [
    { key: 'open', label: t('Perlu diproses', 'To handle'), count: openStatuses.reduce((sum, s) => sum + (counts[s] || 0), 0), badge: true },
    ...statuses.map((status) => ({ key: status, label: requestStatusLabel(kind, status, lang), count: counts[status] || 0, badge: status === 'new' })),
    { key: 'all', label: t('Semua', 'All'), count: Object.values(counts).reduce((sum, n) => sum + n, 0) },
  ];

  function submitSearch(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    setQ(search.trim());
    setPage(1);
  }

  const columns: Column<RequestSummary>[] = [
    {
      key: 'number',
      label: t('Nomor', 'Number'),
      render: (r) => (
        <Link href={`${base}/${r.number}`} className="mono cms-link">
          {r.number}
        </Link>
      ),
    },
    { key: 'createdAt', label: t('Masuk', 'Received'), render: (r) => formatDateTime(r.createdAt, lang) },
    {
      key: 'company',
      label: t('Perusahaan / PIC', 'Company / PIC'),
      render: (r) => (
        <div>
          <strong>{r.companyName}</strong>
          <small style={{ display: 'block', color: 'var(--ink-soft)' }}>
            {r.picName} · {r.picEmail}
          </small>
          <small style={{ display: 'block', color: 'var(--ink-soft)' }}>
            {[r.city, countryName(r.countryCode, lang, countries)].filter(Boolean).join(', ')}
            {r.isGuest ? ` · ${t('tamu', 'guest')}` : ''}
          </small>
        </div>
      ),
    },
    {
      key: 'items',
      label: kind === 'rfq' ? t('Produk', 'Products') : t('Sampel', 'Samples'),
      render: (r) => (
        <div style={{ maxWidth: 320, whiteSpace: 'normal' }}>
          {r.items.slice(0, 2).map((item, i) => (
            <div key={i}>
              {tr(item.productName, lang)} <span style={{ color: 'var(--ink-soft)' }}>({formatQuantity(item.quantity, lang)} {item.unit})</span>
            </div>
          ))}
          {r.itemCount > 2 && <small style={{ color: 'var(--ink-soft)' }}>+{r.itemCount - 2} {t('produk lain', 'more')}</small>}
        </div>
      ),
    },
    {
      key: 'status',
      label: 'Status',
      render: (r) => (
        <div>
          <StatusBadge label={requestStatusLabel(kind, r.status, lang)} tone={requestStatusTone(r.status)} small />
          {r.shippingPayer && <small style={{ display: 'block', color: 'var(--ink-soft)', marginTop: 4 }}>{tr(SHIPPING_PAYER_LABELS[r.shippingPayer], lang)}</small>}
        </div>
      ),
    },
    {
      key: 'act',
      label: t('Aksi', 'Actions'),
      render: (r) => <RowActions actions={[{ label: t('Buka', 'Open'), onClick: () => router.push(`${base}/${r.number}`) }]} />,
    },
  ];

  return (
    <div>
      <AdminPageHead
        title={kind === 'rfq' ? t('Permintaan Penawaran', 'Quote Requests') : t('Permintaan Sampel', 'Sample Requests')}
        desc={
          kind === 'rfq'
            ? t('Permintaan harga dari situs dan portal customer. Ubah status di halaman detail; pemohon menerima email setiap perubahan.', 'Price requests from the site and customer portal. Change the status on the detail page; the requester gets an email for every change.')
            : t('Permintaan sampel dari situs dan portal customer. Setujui dengan memilih penanggung ongkir, tolak dengan alasan, lalu catat kurir dan resi.', 'Sample requests from the site and customer portal. Approve by choosing who pays shipping, reject with a reason, then record the courier and tracking number.')
        }
      />
      {error && <p className="form-error">{error}</p>}

      <AdminTabs
        tabs={tabs}
        value={tab}
        label={t('Status permintaan', 'Request status')}
        onChange={(key) => {
          setTab(key);
          setPage(1);
        }}
      />
      <form className="admin-toolbar" onSubmit={submitSearch}>
        <label className="admin-search">
          <span className="sr-only">{t('Cari permintaan', 'Search requests')}</span>
          <input value={search} onChange={(e) => setSearch(e.target.value)} placeholder={t('Cari nomor, perusahaan, PIC, email', 'Search number, company, PIC, email')} />
        </label>
        <button type="submit" className="btn btn-line btn-sm">
          {t('Cari', 'Search')}
        </button>
        <span className="admin-result-count">
          {meta.total} {t('permintaan', 'requests')}
        </span>
      </form>

      <DataTable
        columns={columns}
        rows={rows}
        rowKey="number"
        pagination={false}
        loading={loading}
        empty={t('Tidak ada permintaan pada filter ini.', 'No requests match this filter.')}
      />
      <Pager meta={meta} onPage={setPage} disabled={loading} />
    </div>
  );
}
