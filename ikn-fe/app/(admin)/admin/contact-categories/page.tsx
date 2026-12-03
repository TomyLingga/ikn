'use client';

import { useCallback, useEffect, useState, type FormEvent } from 'react';
import { confirmDialog } from '@/components/ConfirmDialog';
import { useLang } from '@/components/LanguageProvider';
import NumberInput from '@/components/NumberInput';
import Select from '@/components/Select';
import StatusBadge from '@/components/StatusBadge';
import { toastError, toastOk, toastWarn } from '@/components/Toast';
import AdminModal from '@/components/admin/AdminModal';
import { AdminPageHead, DataTable, RowActions, type Column, type RowAction } from '@/components/admin/AdminPage';
import ContactAdminPicker from '@/components/admin/ContactAdminPicker';
import EmailListInput from '@/components/admin/EmailListInput';
import { I18nInput, firstError, type FieldErrors } from '@/components/admin/cms';
import { api, ApiError, errorMessage } from '@/lib/api';
import type { ContactAdminOption, ContactCategoryRow } from '@/lib/admin';
import { emptyI18n, tr, type I18n } from '@/lib/cms';

interface CategoryForm {
  name: I18n;
  emails: string[];
  adminIds: number[];
  isActive: boolean;
  sortOrder: number;
  helpText: I18n;
  helpUrl: string;
  helpLinkLabel: I18n;
}

const MAX_EMAILS = 10;
// Sama dengan ContactCategoryRequest::HELP_URL_PATTERN: path situs (satu garis miring di depan) atau alamat http(s).
const HELP_URL_PATTERN = /^(\/(?!\/)\S*|https?:\/\/\S+)$/i;

const emptyForm = (sortOrder: number): CategoryForm => ({
  name: emptyI18n(),
  emails: [],
  adminIds: [],
  isActive: true,
  sortOrder,
  helpText: emptyI18n(),
  helpUrl: '',
  helpLinkLabel: emptyI18n(),
});

const formFromRow = (row: ContactCategoryRow): CategoryForm => ({
  name: row.name,
  emails: row.emails,
  adminIds: row.admins.map((admin) => admin.id),
  isActive: row.isActive,
  sortOrder: row.sortOrder,
  helpText: row.helpText ?? emptyI18n(),
  helpUrl: row.helpUrl ?? '',
  helpLinkLabel: row.helpLinkLabel ?? emptyI18n(),
});

// Kategori pesan kontak (ASUMSI A-114): GET/POST /admin/contact-categories, PUT/DELETE /admin/contact-categories/{id},
// pilihan akun dari GET /admin/contact-categories/admin-options (modul settings). Kategori tampil di dropdown
// formulir Kontak; email penerima dan akun yang boleh membuka diatur per kategori.
export default function AdminContactCategories() {
  const { lang } = useLang();
  const t = (id: string, en: string) => (lang === 'en' ? en : id);
  const [rows, setRows] = useState<ContactCategoryRow[]>([]);
  const [options, setOptions] = useState<ContactAdminOption[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [formOpen, setFormOpen] = useState(false);
  const [editing, setEditing] = useState<ContactCategoryRow | null>(null);
  const [form, setForm] = useState<CategoryForm>(emptyForm(0));
  const [errors, setErrors] = useState<FieldErrors>({});
  const [saving, setSaving] = useState(false);
  // Hapus kategori yang masih punya pesan: pilih kategori tujuan dulu.
  const [moving, setMoving] = useState<ContactCategoryRow | null>(null);
  const [moveTo, setMoveTo] = useState('');
  const [deleting, setDeleting] = useState(false);

  const load = useCallback(async () => {
    setError('');
    try {
      const [categories, admins] = await Promise.all([
        api<ContactCategoryRow[]>('/admin/contact-categories'),
        api<ContactAdminOption[]>('/admin/contact-categories/admin-options'),
      ]);
      setRows(categories);
      setOptions(admins);
    } catch (err) {
      setError(errorMessage(err));
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void load();
  }, [load]);

  function openForm(row: ContactCategoryRow | null) {
    setEditing(row);
    setForm(row ? formFromRow(row) : emptyForm(rows.reduce((max, item) => Math.max(max, item.sortOrder), 0) + 1));
    setErrors({});
    setFormOpen(true);
  }

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (saving) return;
    const helpUrl = form.helpUrl.trim();
    if (helpUrl && !HELP_URL_PATTERN.test(helpUrl)) {
      setErrors({ helpUrl: [t('Tautan harus diawali / (halaman situs) atau https://.', 'The link must start with / (a site page) or https://.')] });
      toastWarn(t('Periksa tautan bantuan', 'Check the help link'));
      return;
    }
    setSaving(true);
    setErrors({});
    const body = {
      name: form.name,
      emails: form.emails,
      adminIds: form.adminIds,
      isActive: form.isActive,
      sortOrder: form.sortOrder,
      helpText: form.helpText,
      helpUrl: helpUrl || null,
      helpLinkLabel: form.helpLinkLabel,
    };
    try {
      if (editing) {
        await api(`/admin/contact-categories/${editing.id}`, { method: 'PUT', body });
        toastOk(t('Kategori diperbarui', 'Category updated'), tr(form.name, lang));
      } else {
        await api('/admin/contact-categories', { method: 'POST', body });
        toastOk(t('Kategori ditambahkan', 'Category added'), tr(form.name, lang));
      }
      setFormOpen(false);
      await load();
    } catch (err) {
      if (err instanceof ApiError && err.status === 422) setErrors(err.errors);
      toastError(err, t('Kategori gagal disimpan', 'Could not save the category'));
    } finally {
      setSaving(false);
    }
  }

  async function destroy(row: ContactCategoryRow, target: string | null) {
    setDeleting(true);
    try {
      await api(`/admin/contact-categories/${row.id}${target ? `?moveTo=${encodeURIComponent(target)}` : ''}`, { method: 'DELETE' });
      toastOk(t('Kategori dihapus', 'Category deleted'), tr(row.name, lang));
      setMoving(null);
      await load();
    } catch (err) {
      // Pesan baru masuk setelah daftar dimuat: minta kategori tujuan.
      if (err instanceof ApiError && err.code === 'CONTACT_CATEGORY_IN_USE' && !target) {
        setMoveTo('');
        setMoving(row);
      }
      toastError(err, t('Kategori gagal dihapus', 'Could not delete the category'));
    } finally {
      setDeleting(false);
    }
  }

  async function remove(row: ContactCategoryRow) {
    if ((row.messageCount ?? 0) > 0) {
      setMoveTo('');
      setMoving(row);
      return;
    }
    const name = tr(row.name, lang);
    if (!(await confirmDialog(t(`Hapus kategori "${name}"?`, `Delete category "${name}"?`)))) return;
    await destroy(row, null);
  }

  const adminSummary = (row: ContactCategoryRow) => {
    if (!row.admins.length) return <span style={{ color: 'var(--ink-soft)' }}>{t('Semua admin Pesan Kontak', 'All Contact Messages admins')}</span>;
    return (
      <div style={{ whiteSpace: 'normal', maxWidth: 260 }}>
        {row.admins.map((admin) => admin.name).join(', ')}
        {row.admins.some((admin) => !admin.eligible) && (
          <small style={{ display: 'block', color: 'var(--red)' }}>{t('Ada akun yang tidak bisa membuka lagi', 'Some accounts can no longer open it')}</small>
        )}
      </div>
    );
  };

  const columns: Column<ContactCategoryRow>[] = [
    {
      key: 'name',
      label: t('Kategori', 'Category'),
      render: (row) => (
        <div style={{ whiteSpace: 'normal', maxWidth: 280 }}>
          <strong>{tr(row.name, lang)}</strong>
          {row.isDefault && <small style={{ display: 'block', color: 'var(--ink-soft)' }}>{t('Kategori bawaan', 'Default category')}</small>}
          <small style={{ display: 'block', color: 'var(--ink-soft)', fontSize: '0.76rem' }} className="mono">
            /kontak?category={row.slug}
          </small>
        </div>
      ),
    },
    {
      key: 'emails',
      label: t('Email penerima', 'Recipient emails'),
      render: (row) =>
        row.emails.length ? (
          <div style={{ whiteSpace: 'normal', maxWidth: 260, fontSize: '0.84rem' }}>{row.emails.join(', ')}</div>
        ) : (
          <span style={{ color: 'var(--ink-soft)' }}>{t('Akun yang boleh membuka', 'Accounts that may open it')}</span>
        ),
    },
    { key: 'admins', label: t('Boleh membuka', 'May open'), render: adminSummary },
    { key: 'messageCount', label: t('Pesan', 'Messages'), render: (row) => String(row.messageCount ?? 0), sortValue: (row) => row.messageCount ?? 0 },
    {
      key: 'isActive',
      label: 'Status',
      render: (row) => <StatusBadge label={row.isActive ? t('Aktif', 'Active') : t('Nonaktif', 'Inactive')} tone={row.isActive ? 'ok' : 'warn'} small />,
    },
    { key: 'sortOrder', label: t('Urutan', 'Order'), render: (row) => String(row.sortOrder), sortValue: (row) => row.sortOrder },
    {
      key: 'act',
      label: t('Aksi', 'Actions'),
      render: (row) => {
        const actions: RowAction[] = [{ label: 'Edit', onClick: () => openForm(row) }];
        if (!row.isDefault) actions.push({ label: t('Hapus', 'Delete'), tone: 'danger', onClick: () => void remove(row) });
        return <RowActions actions={actions} />;
      },
    },
  ];

  const moveTargets = moving ? rows.filter((row) => row.id !== moving.id) : [];

  return (
    <div>
      <AdminPageHead
        title={t('Kategori Pesan Kontak', 'Contact Message Categories')}
        desc={t(
          'Pilihan "Kategori" di formulir Kontak. Tiap kategori punya email penerima dan daftar akun admin yang boleh membuka pesannya.',
          'The "Category" choices on the Contact form. Each category has its recipient emails and the admin accounts allowed to open its messages.',
        )}
        action={{ label: t('Tambah kategori', 'Add category'), icon: 'plus', onClick: () => openForm(null) }}
      />

      {error && <p className="form-error">{error}</p>}

      <DataTable columns={columns} rows={rows} loading={loading} pagination={false} empty={loading ? t('Memuat kategori...', 'Loading categories...') : t('Belum ada kategori.', 'No categories yet.')} />

      {formOpen && (
        <AdminModal title={editing ? t('Edit kategori', 'Edit category') : t('Tambah kategori', 'Add category')} onClose={() => setFormOpen(false)} width={720}>
          <form className="admin-form" onSubmit={(event) => void submit(event)}>
            <I18nInput
              label={t('Nama kategori', 'Category name')}
              value={form.name}
              onChange={(name) => setForm({ ...form, name })}
              maxLength={80}
              required
              errorId={firstError(errors, 'name.id', 'name')}
              errorEn={firstError(errors, 'name.en')}
            />
            <EmailListInput
              label={t('Email penerima', 'Recipient emails')}
              value={form.emails}
              onChange={(emails) => setForm({ ...form, emails })}
              max={MAX_EMAILS}
              hint={t(
                `Pesan baru di kategori ini dikirim ke alamat ini saja (paling banyak ${MAX_EMAILS}). Kosong = dikirim ke akun admin yang boleh membuka kategori.`,
                `New messages in this category are emailed to these addresses only (at most ${MAX_EMAILS}). Empty = sent to the admin accounts that may open the category.`,
              )}
              error={firstError(errors, 'emails', ...form.emails.map((_, index) => `emails.${index}`))}
            />
            <ContactAdminPicker
              label={t('Akun yang boleh membuka', 'Accounts that may open it')}
              options={options}
              saved={editing?.admins}
              value={form.adminIds}
              onChange={(adminIds) => setForm({ ...form, adminIds })}
              error={firstError(errors, 'adminIds', ...form.adminIds.map((_, index) => `adminIds.${index}`))}
            />
            <div className="admin-form-row">
              <label>
                <span className="field-label">{t('Urutan', 'Order')}</span>
                <NumberInput min={0} max={10000} value={form.sortOrder} onChange={(e) => setForm({ ...form, sortOrder: Math.max(0, Math.round(Number(e.target.value) || 0)) })} />
                {firstError(errors, 'sortOrder') && <small className="cms-field-error">{firstError(errors, 'sortOrder')}</small>}
              </label>
              <div className="cms-check-field">
                <label className="cms-check">
                  <input type="checkbox" checked={form.isActive} disabled={editing?.isDefault} onChange={(e) => setForm({ ...form, isActive: e.target.checked })} />
                  <span>{t('Tampilkan di formulir Kontak', 'Show on the Contact form')}</span>
                </label>
                {editing?.isDefault && <small className="admin-field-hint">{t('Kategori bawaan selalu aktif.', 'The default category is always active.')}</small>}
                {firstError(errors, 'isActive') && <small className="cms-field-error">{firstError(errors, 'isActive')}</small>}
              </div>
            </div>
            <I18nInput
              label={t('Teks bantuan', 'Help text')}
              value={form.helpText}
              onChange={(helpText) => setForm({ ...form, helpText })}
              multiline
              rows={2}
              maxLength={400}
              errorId={firstError(errors, 'helpText.id', 'helpText')}
              errorEn={firstError(errors, 'helpText.en')}
            />
            <label>
              <span className="field-label">{t('Tautan bantuan', 'Help link')}</span>
              <input value={form.helpUrl} onChange={(e) => setForm({ ...form, helpUrl: e.target.value })} maxLength={300} placeholder="/permintaan/penawaran" className="mono" />
              {firstError(errors, 'helpUrl') && <small className="cms-field-error">{firstError(errors, 'helpUrl')}</small>}
            </label>
            <I18nInput
              label={t('Label tautan', 'Link label')}
              value={form.helpLinkLabel}
              onChange={(helpLinkLabel) => setForm({ ...form, helpLinkLabel })}
              maxLength={80}
              errorId={firstError(errors, 'helpLinkLabel.id', 'helpLinkLabel')}
              errorEn={firstError(errors, 'helpLinkLabel.en')}
            />
            <div className="admin-modal-actions">
              <button type="button" className="btn btn-line btn-sm" onClick={() => setFormOpen(false)} disabled={saving}>
                {t('Batal', 'Cancel')}
              </button>
              <button type="submit" className="btn btn-solid btn-sm" disabled={saving}>
                {saving ? t('Menyimpan...', 'Saving...') : editing ? t('Simpan perubahan', 'Save changes') : t('Tambah kategori', 'Add category')}
              </button>
            </div>
          </form>
        </AdminModal>
      )}

      {moving && (
        <AdminModal title={t('Hapus kategori', 'Delete category')} onClose={() => setMoving(null)} small>
          <form
            className="admin-form"
            onSubmit={(event) => {
              event.preventDefault();
              if (!moveTo) {
                toastWarn(t('Pilih kategori tujuan dulu', 'Choose a target category first'));
                return;
              }
              void destroy(moving, moveTo);
            }}
          >
            <p className="admin-desc">
              {t(
                `Kategori "${tr(moving.name, lang)}" masih punya ${moving.messageCount ?? 0} pesan. Pesan itu dipindahkan ke kategori lain sebelum kategori dihapus.`,
                `Category "${tr(moving.name, lang)}" still has ${moving.messageCount ?? 0} message(s). They are moved to another category before it is deleted.`,
              )}
            </p>
            <label>
              <span className="field-label">{t('Pindahkan pesan ke', 'Move messages to')} *</span>
              <Select value={moveTo} onChange={(e) => setMoveTo(e.target.value)} required>
                <option value="">{t('Pilih kategori', 'Choose a category')}</option>
                {moveTargets.map((row) => (
                  <option key={row.id} value={row.id}>
                    {tr(row.name, lang)}
                  </option>
                ))}
              </Select>
            </label>
            <div className="admin-modal-actions">
              <button type="button" className="btn btn-line btn-sm" onClick={() => setMoving(null)} disabled={deleting}>
                {t('Batal', 'Cancel')}
              </button>
              <button type="submit" className="btn btn-solid btn-sm" disabled={deleting}>
                {deleting ? t('Menghapus...', 'Deleting...') : t('Pindahkan lalu hapus', 'Move, then delete')}
              </button>
            </div>
          </form>
        </AdminModal>
      )}
    </div>
  );
}
