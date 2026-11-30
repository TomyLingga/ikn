'use client';

import { Suspense, useCallback, useEffect, useState } from 'react';
import { useSearchParams } from 'next/navigation';
import StatusBadge from '@/components/StatusBadge';
import Select from '@/components/Select';
import { toast } from '@/components/Toast';
import AdminModal from '@/components/admin/AdminModal';
import AdminTabs, { type AdminTab } from '@/components/admin/AdminTabs';
import { AdminPageHead, DataTable, RowActions, type Column, type RowAction } from '@/components/admin/AdminPage';
import { Pager } from '@/components/admin/cms';
import { useLang } from '@/components/LanguageProvider';
import { api, apiPaged, errorMessage } from '@/lib/api';
import { refreshAdminBadges, type CountsMeta } from '@/lib/admin';
import type { ContactMessageData } from '@/lib/cms';
import { formatDateTime } from '@/lib/format';
import { CONTACT_STATUSES, CONTACT_STATUS_LABELS, CONTACT_STATUS_TONES, type ContactStatus } from '@/lib/requests';

function metaValue(value: unknown): string {
  if (value == null) return '—';
  if (typeof value === 'object') return JSON.stringify(value);
  return String(value);
}

type Tab = 'all' | ContactStatus;

// Inbox of public contact / quote forms (GET /admin/contact-messages, PUT .../{id}/read, PUT .../{id}/status).
// Follow-up status new | in_progress | done (ASUMSI A-100) with an internal note; ?open={id} opens a message (bell/email link).
function AdminContactMessages() {
  const { lang } = useLang();
  const t = (id: string, en: string) => (lang === 'en' ? en : id);
  const searchParams = useSearchParams();
  const [tab, setTab] = useState<Tab>('new');
  const [page, setPage] = useState(1);
  const [items, setItems] = useState<ContactMessageData[]>([]);
  const [meta, setMeta] = useState<CountsMeta>({ page: 1, perPage: 20, total: 0, lastPage: 1 });
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [detail, setDetail] = useState<ContactMessageData | null>(null);
  const [detailStatus, setDetailStatus] = useState<ContactStatus>('new');
  const [detailNote, setDetailNote] = useState('');
  const [saving, setSaving] = useState(false);
  const [detailError, setDetailError] = useState('');

  const load = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const result = await apiPaged<ContactMessageData>(`/admin/contact-messages?page=${page}&perPage=20${tab === 'all' ? '' : `&status=${tab}`}`);
      setItems(result.items);
      setMeta(result.meta as CountsMeta);
    } catch (err) {
      setError(errorMessage(err));
    } finally {
      setLoading(false);
    }
  }, [page, tab]);

  useEffect(() => {
    void load();
  }, [load]);

  const replace = (updated: ContactMessageData) => {
    setItems((current) => current.map((m) => (m.id === updated.id ? updated : m)));
    setDetail((current) => (current && current.id === updated.id ? updated : current));
  };

  async function markRead(row: ContactMessageData) {
    setError('');
    try {
      replace(await api<ContactMessageData>(`/admin/contact-messages/${row.id}/read`, { method: 'PUT' }));
    } catch (err) {
      setError(errorMessage(err));
    }
  }

  function openDetail(row: ContactMessageData) {
    setDetail(row);
    setDetailStatus(row.status === 'new' ? 'in_progress' : row.status);
    setDetailNote(row.statusNote || '');
    setDetailError('');
    if (!row.readAt) void markRead(row);
  }

  // Tautan ?open={id} dari lonceng/email admin.
  const openId = searchParams.get('open');
  useEffect(() => {
    if (!openId) return;
    api<ContactMessageData>(`/admin/contact-messages/${encodeURIComponent(openId)}`)
      .then(openDetail)
      .catch((err) => setError(errorMessage(err)));
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [openId]);

  async function saveStatus() {
    if (!detail || saving) return;
    setSaving(true);
    setDetailError('');
    try {
      const updated = await api<ContactMessageData>(`/admin/contact-messages/${detail.id}/status`, {
        method: 'PUT',
        body: { status: detailStatus, note: detailNote.trim() || null },
      });
      replace(updated);
      refreshAdminBadges();
      toast({ title: t('Status pesan disimpan', 'Message status saved'), tone: 'success' });
      setDetail(null);
      void load();
    } catch (err) {
      setDetailError(errorMessage(err));
    } finally {
      setSaving(false);
    }
  }

  const typeLabel = (type: ContactMessageData['type']) =>
    type === 'quote' ? t('Permintaan penawaran', 'Quote request') : t('Pesan kontak', 'Contact message');
  const statusLabel = (status: ContactStatus) => CONTACT_STATUS_LABELS[status]?.[lang] || status;

  const counts = meta.counts || {};
  const tabs: AdminTab<Tab>[] = [
    ...CONTACT_STATUSES.map((status) => ({ key: status as Tab, label: statusLabel(status), count: counts[status] || 0, badge: status === 'new' })),
    { key: 'all', label: t('Semua', 'All'), count: Object.values(counts).reduce((sum, n) => sum + n, 0) },
  ];

  const columns: Column<ContactMessageData>[] = [
    { key: 'createdAt', label: t('Diterima', 'Received'), render: (m) => formatDateTime(m.createdAt, lang) },
    { key: 'type', label: t('Jenis', 'Type'), render: (m) => <StatusBadge label={typeLabel(m.type)} tone={m.type === 'quote' ? 'info' : 'ok'} small /> },
    {
      key: 'name',
      label: t('Pengirim', 'Sender'),
      render: (m) => (
        <div>
          <strong style={{ fontWeight: m.readAt ? 500 : 700 }}>{m.name}</strong>
          <small style={{ display: 'block', color: 'var(--ink-soft)', fontSize: '0.76rem' }} className="mono">
            {m.email}
          </small>
        </div>
      ),
    },
    {
      key: 'subject',
      label: t('Subjek / pesan', 'Subject / message'),
      render: (m) => (
        <div style={{ maxWidth: 360, whiteSpace: 'normal' }}>
          {m.subject && <strong style={{ display: 'block' }}>{m.subject}</strong>}
          <span style={{ color: 'var(--ink-soft)', fontSize: '0.84rem' }}>
            {m.message.length > 110 ? `${m.message.slice(0, 110)}…` : m.message}
          </span>
        </div>
      ),
    },
    {
      key: 'status',
      label: 'Status',
      render: (m) => (
        <div>
          <StatusBadge label={statusLabel(m.status)} tone={CONTACT_STATUS_TONES[m.status] || 'info'} small />
          {!m.readAt && <small style={{ display: 'block', color: 'var(--ink-soft)', marginTop: 4 }}>{t('Belum dibaca', 'Unread')}</small>}
        </div>
      ),
    },
    {
      key: 'act',
      label: t('Aksi', 'Actions'),
      render: (m) => {
        const actions: RowAction[] = [{ label: t('Lihat', 'View'), onClick: () => openDetail(m) }];
        if (!m.readAt) actions.push({ label: t('Tandai dibaca', 'Mark read'), tone: 'success', onClick: () => void markRead(m) });
        return <RowActions actions={actions} />;
      },
    },
  ];

  return (
    <div>
      <AdminPageHead
        title={t('Pesan Kontak', 'Contact Messages')}
        desc={t('Pesan dari formulir kontak situs. Tandai status tindak lanjut agar tim tahu pesan mana yang sudah ditangani.', 'Messages from the site contact form. Set the follow-up status so the team knows which messages are handled.')}
      />

      {error && <p className="form-error">{error}</p>}

      <AdminTabs
        tabs={tabs}
        value={tab}
        label={t('Status tindak lanjut', 'Follow-up status')}
        onChange={(key) => {
          setTab(key);
          setPage(1);
        }}
      />
      <div className="admin-toolbar">
        <span className="admin-result-count">
          {meta.total} {t('pesan', 'messages')}
        </span>
      </div>

      <DataTable columns={columns} rows={items} pagination={false} loading={loading} empty={t('Tidak ada pesan.', 'No messages.')} />
      <Pager meta={meta} onPage={setPage} disabled={loading} />

      {detail && (
        <AdminModal title={detail.subject || typeLabel(detail.type)} onClose={() => setDetail(null)} width={720}>
          <div className="admin-form">
            <dl className="wbs-detail">
              <div>
                <dt>{t('Pengirim', 'Sender')}</dt>
                <dd>{detail.name}</dd>
              </div>
              <div>
                <dt>Email</dt>
                <dd>
                  <a href={`mailto:${detail.email}`} className="cms-link">
                    {detail.email}
                  </a>
                </dd>
              </div>
              <div>
                <dt>{t('Telepon', 'Phone')}</dt>
                <dd>{detail.phone || '—'}</dd>
              </div>
              <div>
                <dt>{t('Jenis', 'Type')}</dt>
                <dd>{typeLabel(detail.type)}</dd>
              </div>
              <div>
                <dt>{t('Diterima', 'Received')}</dt>
                <dd>{formatDateTime(detail.createdAt, lang)}</dd>
              </div>
              <div>
                <dt>{t('Dibaca', 'Read at')}</dt>
                <dd>{detail.readAt ? formatDateTime(detail.readAt, lang) : t('Belum', 'Not yet')}</dd>
              </div>
              {detail.statusChangedAt && (
                <div>
                  <dt>{t('Status terakhir diubah', 'Status last changed')}</dt>
                  <dd>
                    {formatDateTime(detail.statusChangedAt, lang)}
                    {detail.statusChangedBy ? ` · ${detail.statusChangedBy.name}` : ''}
                  </dd>
                </div>
              )}
              {detail.meta &&
                Object.entries(detail.meta).map(([key, value]) => (
                  <div key={key}>
                    <dt>{key}</dt>
                    <dd>{metaValue(value)}</dd>
                  </div>
                ))}
            </dl>
            <div>
              <span className="field-label">{t('Pesan', 'Message')}</span>
              <div className="wbs-body">{detail.message}</div>
            </div>
            <div className="admin-form-row">
              <label>
                <span className="field-label">{t('Status tindak lanjut', 'Follow-up status')}</span>
                <Select value={detailStatus} onChange={(e) => setDetailStatus(e.target.value as ContactStatus)}>
                  {CONTACT_STATUSES.map((status) => (
                    <option key={status} value={status}>
                      {statusLabel(status)}
                    </option>
                  ))}
                </Select>
              </label>
            </div>
            <label>
              <span className="field-label">{t('Catatan tindak lanjut (internal)', 'Follow-up note (internal)')}</span>
              <textarea rows={3} value={detailNote} onChange={(e) => setDetailNote(e.target.value)} maxLength={2000} />
            </label>
            {detailError && <p className="form-error" role="alert">{detailError}</p>}
            <div className="admin-modal-actions">
              <button type="button" className="btn btn-line btn-sm" onClick={() => setDetail(null)}>
                {t('Tutup', 'Close')}
              </button>
              <a href={`mailto:${detail.email}?subject=${encodeURIComponent(`Re: ${detail.subject || 'PT IKN'}`)}`} className="btn btn-line btn-sm">
                {t('Balas via email', 'Reply by email')}
              </a>
              <button type="button" className="btn btn-solid btn-sm" onClick={() => void saveStatus()} disabled={saving}>
                {saving ? t('Menyimpan…', 'Saving…') : t('Simpan status', 'Save status')}
              </button>
            </div>
          </div>
        </AdminModal>
      )}
    </div>
  );
}

// Suspense: halaman membaca ?open= lewat useSearchParams.
export default function AdminContactMessagesPage() {
  return (
    <Suspense fallback={null}>
      <AdminContactMessages />
    </Suspense>
  );
}
