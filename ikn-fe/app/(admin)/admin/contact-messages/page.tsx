'use client';

import { Suspense, useCallback, useEffect, useState } from 'react';
import { useSearchParams } from 'next/navigation';
import StatusBadge from '@/components/StatusBadge';
import Select from '@/components/Select';
import { toastError, toastOk } from '@/components/Toast';
import AdminModal from '@/components/admin/AdminModal';
import AdminTabs, { type AdminTab } from '@/components/admin/AdminTabs';
import { AdminPageHead, DataTable, RowActions, type Column, type RowAction } from '@/components/admin/AdminPage';
import { Pager } from '@/components/admin/cms';
import { useLang } from '@/components/LanguageProvider';
import { api, ApiError, apiPaged, errorMessage } from '@/lib/api';
import { queryString, refreshAdminBadges, type ContactCategoryOption, type CountsMeta } from '@/lib/admin';
import { tr, type ContactMessageData } from '@/lib/cms';
import { formatDateTime } from '@/lib/format';
import { CONTACT_STATUSES, CONTACT_STATUS_LABELS, CONTACT_STATUS_TONES, type ContactStatus } from '@/lib/requests';

function metaValue(value: unknown): string {
  if (value == null) return '—';
  if (typeof value === 'object') return JSON.stringify(value);
  return String(value);
}

type Tab = 'all' | ContactStatus;

/** Respons PUT .../status: pesan + penanda pindah kategori dan apakah akun ini masih boleh membukanya. */
type StatusResult = ContactMessageData & { moved?: boolean; canOpen?: boolean };

// Inbox of the public contact form (GET /admin/contact-messages, PUT .../{id}/read, PUT .../{id}/status).
// Follow-up status new | in_progress | done (ASUMSI A-100) with an internal note; ?open={id} opens a message (bell/email link).
// Categories (ASUMSI A-114): the list only holds categories this account may open; a message can be moved to another
// category from the status modal (GET /admin/contact-messages/categories feeds the filter and the move choices).
function AdminContactMessages() {
  const { lang } = useLang();
  const t = (id: string, en: string) => (lang === 'en' ? en : id);
  const searchParams = useSearchParams();
  const [tab, setTab] = useState<Tab>('new');
  const [page, setPage] = useState(1);
  const [categoryFilter, setCategoryFilter] = useState('');
  const [categories, setCategories] = useState<ContactCategoryOption[]>([]);
  const [items, setItems] = useState<ContactMessageData[]>([]);
  const [meta, setMeta] = useState<CountsMeta>({ page: 1, perPage: 20, total: 0, lastPage: 1 });
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [detail, setDetail] = useState<ContactMessageData | null>(null);
  const [detailStatus, setDetailStatus] = useState<ContactStatus>('new');
  const [detailNote, setDetailNote] = useState('');
  const [detailCategory, setDetailCategory] = useState('');
  const [saving, setSaving] = useState(false);

  const load = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const result = await apiPaged<ContactMessageData>(
        `/admin/contact-messages${queryString({ page, perPage: 20, status: tab === 'all' ? null : tab, categoryId: categoryFilter || null })}`,
      );
      setItems(result.items);
      setMeta(result.meta as CountsMeta);
    } catch (err) {
      setError(errorMessage(err));
    } finally {
      setLoading(false);
    }
  }, [page, tab, categoryFilter]);

  useEffect(() => {
    void load();
  }, [load]);

  // Daftar kategori untuk filter dan pilihan pindah; gagal memuat tidak menghalangi daftar pesan.
  useEffect(() => {
    api<ContactCategoryOption[]>('/admin/contact-messages/categories')
      .then(setCategories)
      .catch((err) => setError(errorMessage(err)));
  }, []);

  const replace = (updated: ContactMessageData) => {
    setItems((current) => current.map((m) => (m.id === updated.id ? updated : m)));
    setDetail((current) => (current && current.id === updated.id ? updated : current));
  };

  // `silent` = dipanggil otomatis saat pesan dibuka (tanpa toast); tombol "Tandai dibaca" memberi toast.
  async function markRead(row: ContactMessageData, silent = false) {
    try {
      replace(await api<ContactMessageData>(`/admin/contact-messages/${row.id}/read`, { method: 'PUT' }));
      if (!silent) toastOk(t('Pesan ditandai dibaca', 'Message marked as read'), row.name);
    } catch (err) {
      if (!silent) toastError(err, t('Gagal menandai dibaca', 'Could not mark as read'));
    }
  }

  function openDetail(row: ContactMessageData) {
    setDetail(row);
    setDetailStatus(row.status === 'new' ? 'in_progress' : row.status);
    setDetailNote(row.statusNote || '');
    setDetailCategory(row.category ? String(row.category.id) : '');
    if (!row.readAt) void markRead(row, true);
  }

  // Tautan ?open={id} dari lonceng/email admin.
  const openId = searchParams.get('open');
  useEffect(() => {
    if (!openId) return;
    api<ContactMessageData>(`/admin/contact-messages/${encodeURIComponent(openId)}`)
      .then(openDetail)
      .catch((err) =>
        setError(
          err instanceof ApiError && err.status === 404
            ? t('Pesan tidak ditemukan, atau sudah dipindahkan ke kategori yang tidak bisa Anda buka.', 'Message not found, or it was moved to a category you cannot open.')
            : errorMessage(err),
        ),
      );
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [openId]);

  const categoryName = (id: number | string) => {
    const hit = categories.find((category) => String(category.id) === String(id));
    return hit ? tr(hit.name, lang) : '';
  };
  const currentCategoryId = detail?.category ? String(detail.category.id) : '';
  const movingTo = detail && detailCategory && detailCategory !== currentCategoryId ? categories.find((category) => String(category.id) === detailCategory) : undefined;

  async function saveStatus() {
    if (!detail || saving) return;
    setSaving(true);
    try {
      const updated = await api<StatusResult>(`/admin/contact-messages/${detail.id}/status`, {
        method: 'PUT',
        body: { status: detailStatus, note: detailNote.trim() || null, categoryId: movingTo ? movingTo.id : undefined },
      });
      refreshAdminBadges();
      if (updated.moved) {
        toastOk(
          t('Pesan dipindahkan', 'Message moved'),
          t(`Sekarang di kategori ${tr(updated.category?.name, lang)}. Timnya sudah diberi tahu.`, `Now in ${tr(updated.category?.name, lang)}. Its team has been notified.`),
        );
      } else {
        toastOk(t('Status pesan disimpan', 'Message status saved'), CONTACT_STATUS_LABELS[updated.status]?.[lang]);
      }
      setDetail(null);
      void load();
    } catch (err) {
      toastError(err, t('Status gagal disimpan', 'Could not save the status'));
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

  const openCategories = categories.filter((category) => category.canOpen);
  // Tujuan pindah: kategori aktif (boleh yang tidak bisa dibuka akun ini, untuk meneruskan ke tim lain) + kategori pesan saat ini.
  const moveChoices = categories.filter((category) => category.isActive || String(category.id) === currentCategoryId);

  const columns: Column<ContactMessageData>[] = [
    { key: 'createdAt', label: t('Diterima', 'Received'), render: (m) => formatDateTime(m.createdAt, lang) },
    {
      key: 'category',
      label: t('Kategori', 'Category'),
      render: (m) => <StatusBadge label={m.category ? tr(m.category.name, lang) : '—'} tone={m.type === 'quote' ? 'info' : 'ok'} small />,
    },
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
        desc={t(
          'Pesan dari formulir kontak situs, hanya dari kategori yang boleh Anda buka. Tandai status tindak lanjut agar tim tahu pesan mana yang sudah ditangani.',
          'Messages from the site contact form, only from the categories you may open. Set the follow-up status so the team knows which messages are handled.',
        )}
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
        <label className="admin-filter">
          <span className="sr-only">{t('Kategori', 'Category')}</span>
          <Select
            value={categoryFilter}
            aria-label={t('Saring menurut kategori', 'Filter by category')}
            onChange={(e) => {
              setCategoryFilter(e.target.value);
              setPage(1);
            }}
          >
            <option value="">{t('Semua kategori', 'All categories')}</option>
            {openCategories.map((category) => (
              <option key={category.id} value={category.id}>
                {tr(category.name, lang)}
              </option>
            ))}
          </Select>
        </label>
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
                <dt>{t('Kategori', 'Category')}</dt>
                <dd>{detail.category ? tr(detail.category.name, lang) : '—'}</dd>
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
              <label>
                <span className="field-label">{t('Pindahkan ke kategori', 'Move to category')}</span>
                <Select value={detailCategory} onChange={(e) => setDetailCategory(e.target.value)} disabled={moveChoices.length === 0}>
                  {!detailCategory && <option value="">{t('Pilih kategori', 'Choose a category')}</option>}
                  {moveChoices.map((category) => (
                    <option key={category.id} value={category.id}>
                      {tr(category.name, lang)}
                      {String(category.id) === currentCategoryId ? t(' (saat ini)', ' (current)') : ''}
                    </option>
                  ))}
                </Select>
                {movingTo && (
                  <small className="admin-field-hint">
                    {movingTo.canOpen
                      ? t(`Tim kategori ${categoryName(movingTo.id)} diberi tahu lewat lonceng dan email.`, `The ${categoryName(movingTo.id)} team is notified by bell and email.`)
                      : t(
                          `Tim kategori ${categoryName(movingTo.id)} diberi tahu lewat lonceng dan email. Anda tidak punya akses ke kategori itu, jadi pesan ini hilang dari daftar Anda.`,
                          `The ${categoryName(movingTo.id)} team is notified by bell and email. You have no access to that category, so this message leaves your list.`,
                        )}
                  </small>
                )}
              </label>
            </div>
            <label>
              <span className="field-label">{t('Catatan tindak lanjut (internal)', 'Follow-up note (internal)')}</span>
              <textarea rows={3} value={detailNote} onChange={(e) => setDetailNote(e.target.value)} maxLength={2000} />
            </label>
            <div className="admin-modal-actions">
              <button type="button" className="btn btn-line btn-sm" onClick={() => setDetail(null)}>
                {t('Tutup', 'Close')}
              </button>
              <a href={`mailto:${detail.email}?subject=${encodeURIComponent(`Re: ${detail.subject || 'PT IKN'}`)}`} className="btn btn-line btn-sm">
                {t('Balas via email', 'Reply by email')}
              </a>
              <button type="button" className="btn btn-solid btn-sm" onClick={() => void saveStatus()} disabled={saving}>
                {saving ? t('Menyimpan…', 'Saving…') : movingTo ? t('Simpan dan pindahkan', 'Save and move') : t('Simpan status', 'Save status')}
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
