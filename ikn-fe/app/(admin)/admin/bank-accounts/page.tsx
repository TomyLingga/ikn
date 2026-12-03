'use client';

import { useCallback, useEffect, useState, type FormEvent } from 'react';
import StatusBadge from '@/components/StatusBadge';
import AdminModal from '@/components/admin/AdminModal';
import { AdminPageHead, DataTable, RowActions, type Column } from '@/components/admin/AdminPage';
import { firstError, type FieldErrors } from '@/components/admin/cms';
import { useLang } from '@/components/LanguageProvider';
import { api, ApiError, errorMessage } from '@/lib/api';
import { currencyLabels, type BankAccountRow } from '@/lib/admin';
import { confirmDialog } from '@/components/ConfirmDialog';
import Select from '@/components/Select';
import type { Currency } from '@/lib/types';
import NumberInput from '@/components/NumberInput';
import { toastError, toastOk } from '@/components/Toast';

interface BankForm {
  bankName: string;
  accountNumber: string;
  accountHolder: string;
  /** Rekening USD (ASUMSI A-86) membawa SWIFT, alamat bank, bank koresponden untuk instruksi bayar ekspor. */
  currency: Currency;
  swiftCode: string;
  bankAddress: string;
  correspondentBank: string;
  isActive: boolean;
  sortOrder: number;
}

const emptyForm = (sortOrder: number): BankForm => ({
  bankName: '',
  accountNumber: '',
  accountHolder: 'PT Industri Karet Nusantara',
  currency: 'IDR',
  swiftCode: '',
  bankAddress: '',
  correspondentBank: '',
  isActive: true,
  sortOrder,
});

function formFromRow(row: BankAccountRow): BankForm {
  return {
    bankName: row.bankName,
    accountNumber: row.accountNumber,
    accountHolder: row.accountHolder,
    currency: row.currency || 'IDR',
    swiftCode: row.swiftCode || '',
    bankAddress: row.bankAddress || '',
    correspondentBank: row.correspondentBank || '',
    isActive: row.isActive,
    sortOrder: row.sortOrder,
  };
}

// Rekening tujuan transfer manual: GET/POST /admin/bank-accounts, PUT/DELETE /admin/bank-accounts/{id}.
// Rekening USD dipakai order ekspor (checkout hanya menawarkan rekening se-mata-uang order).
export default function AdminBankAccounts() {
  const { lang } = useLang();
  const t = (id: string, en: string) => (lang === 'en' ? en : id);
  const [rows, setRows] = useState<BankAccountRow[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [formOpen, setFormOpen] = useState(false);
  const [editing, setEditing] = useState<BankAccountRow | null>(null);
  const [form, setForm] = useState<BankForm>(() => emptyForm(0));
  const [formErrors, setFormErrors] = useState<FieldErrors>({});
  const [saving, setSaving] = useState(false);

  const refresh = useCallback(async () => {
    setError('');
    try {
      setRows(await api<BankAccountRow[]>('/admin/bank-accounts'));
    } catch (err) {
      setError(errorMessage(err));
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void refresh();
  }, [refresh]);

  function openForm(row: BankAccountRow | null) {
    setEditing(row);
    setForm(row ? formFromRow(row) : emptyForm(rows.length));
    setFormErrors({});
    setFormOpen(true);
  }

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (saving) return;
    setSaving(true);
    setFormErrors({});
    const body = {
      ...form,
      bankName: form.bankName.trim(),
      accountNumber: form.accountNumber.trim(),
      accountHolder: form.accountHolder.trim(),
      swiftCode: form.swiftCode.trim().toUpperCase() || null,
      bankAddress: form.bankAddress.trim() || null,
      correspondentBank: form.correspondentBank.trim() || null,
    };
    try {
      if (editing) {
        await api(`/admin/bank-accounts/${editing.id}`, { method: 'PUT', body });
        toastOk(t('Rekening diperbarui', 'Bank account updated'), `${body.bankName} ${body.accountNumber}`);
      } else {
        await api('/admin/bank-accounts', { method: 'POST', body });
        toastOk(t('Rekening ditambahkan', 'Bank account added'), `${body.bankName} ${body.accountNumber}`);
      }
      await refresh();
      setFormOpen(false);
    } catch (err) {
      if (err instanceof ApiError && err.status === 422) setFormErrors(err.errors);
      toastError(err);
    } finally {
      setSaving(false);
    }
  }

  async function toggleActive(row: BankAccountRow) {
    try {
      await api(`/admin/bank-accounts/${row.id}`, { method: 'PUT', body: { ...formFromRow(row), isActive: !row.isActive } });
      toastOk(row.isActive ? t('Rekening dinonaktifkan', 'Bank account deactivated') : t('Rekening diaktifkan', 'Bank account activated'), `${row.bankName} ${row.accountNumber}`);
      await refresh();
    } catch (err) {
      toastError(err);
    }
  }

  async function remove(row: BankAccountRow) {
    if (!await confirmDialog(t(`Hapus rekening ${row.bankName} ${row.accountNumber}?`, `Delete account ${row.bankName} ${row.accountNumber}?`))) return;
    try {
      await api(`/admin/bank-accounts/${row.id}`, { method: 'DELETE' });
      toastOk(t('Rekening dihapus', 'Bank account deleted'), `${row.bankName} ${row.accountNumber}`);
      await refresh();
    } catch (err) {
      toastError(err);
    }
  }

  const columns: Column<BankAccountRow>[] = [
    {
      key: 'bankName',
      label: 'Bank',
      render: (b) => (
        <span>
          <strong>{b.bankName}</strong>
          {b.swiftCode && <small className="admin-cell-sub mono">SWIFT {b.swiftCode}</small>}
        </span>
      ),
    },
    { key: 'currency', label: t('Mata uang', 'Currency'), render: (b) => <StatusBadge label={b.currency || 'IDR'} tone={(b.currency || 'IDR') === 'USD' ? 'info' : 'ok'} small /> },
    { key: 'accountNumber', label: t('Nomor rekening', 'Account number'), render: (b) => <span className="mono">{b.accountNumber}</span> },
    { key: 'accountHolder', label: t('Atas nama', 'Account holder') },
    { key: 'sortOrder', label: t('Urutan', 'Order'), align: 'right', render: (b) => String(b.sortOrder) },
    {
      key: 'isActive',
      label: 'Status',
      render: (b) => <StatusBadge label={b.isActive ? t('Aktif', 'Active') : t('Nonaktif', 'Inactive')} tone={b.isActive ? 'ok' : 'bad'} small />,
    },
    {
      key: 'act',
      label: t('Aksi', 'Action'),
      render: (b) => (
        <RowActions
          actions={[
            { label: 'Edit', onClick: () => openForm(b) },
            b.isActive
              ? { label: t('Nonaktifkan', 'Deactivate'), tone: 'danger', onClick: () => void toggleActive(b) }
              : { label: t('Aktifkan', 'Activate'), tone: 'success', onClick: () => void toggleActive(b) },
            { label: t('Hapus', 'Delete'), tone: 'danger', onClick: () => void remove(b) },
          ]}
        />
      ),
    },
  ];

  return (
    <div>
      <AdminPageHead
        title={t('Rekening Bank', 'Bank Accounts')}
        desc={t('Rekening tujuan yang ditampilkan ke customer saat memilih transfer bank manual.', 'Destination accounts shown to customers who choose manual bank transfer.')}
        action={{ label: t('Tambah rekening', 'Add account'), icon: 'plus', onClick: () => openForm(null) }}
      />

      {error && <p className="form-error">{error}</p>}

      <DataTable columns={columns} rows={rows} loading={loading} empty={loading ? t('Memuat rekening...', 'Loading accounts...') : t('Belum ada rekening.', 'No bank accounts yet.')} />

      {formOpen && (
        <AdminModal title={editing ? t('Edit rekening', 'Edit account') : t('Tambah rekening', 'Add account')} onClose={() => setFormOpen(false)} small>
          <form className="admin-form" onSubmit={(e) => void submit(e)}>
            <label>
              <span className="field-label">{t('Nama bank', 'Bank name')} *</span>
              <input value={form.bankName} onChange={(e) => setForm({ ...form, bankName: e.target.value })} placeholder="Bank BCA" required />
              {firstError(formErrors, 'bankName') && <small className="cms-field-error">{firstError(formErrors, 'bankName')}</small>}
            </label>
            <label>
              <span className="field-label">{t('Nomor rekening', 'Account number')} *</span>
              <input value={form.accountNumber} onChange={(e) => setForm({ ...form, accountNumber: e.target.value })} inputMode="numeric" required />
              {firstError(formErrors, 'accountNumber') && <small className="cms-field-error">{firstError(formErrors, 'accountNumber')}</small>}
            </label>
            <label>
              <span className="field-label">{t('Atas nama', 'Account holder')} *</span>
              <input value={form.accountHolder} onChange={(e) => setForm({ ...form, accountHolder: e.target.value })} required />
              {firstError(formErrors, 'accountHolder') && <small className="cms-field-error">{firstError(formErrors, 'accountHolder')}</small>}
            </label>
            <div className="admin-form-row">
              <label>
                <span className="field-label">{t('Mata uang', 'Currency')}</span>
                <Select value={form.currency} onChange={(e) => setForm({ ...form, currency: e.target.value as Currency })}>
                  {(Object.keys(currencyLabels) as Currency[]).map((code) => (
                    <option key={code} value={code}>
                      {currencyLabels[code][lang]}
                    </option>
                  ))}
                </Select>
                {firstError(formErrors, 'currency') && <small className="cms-field-error">{firstError(formErrors, 'currency')}</small>}
              </label>
              <label>
                <span className="field-label">{t('Kode SWIFT', 'SWIFT code')}{form.currency === 'USD' ? ' *' : ''}</span>
                <input value={form.swiftCode} onChange={(e) => setForm({ ...form, swiftCode: e.target.value.toUpperCase() })} maxLength={11} className="mono" placeholder="BMRIIDJA" required={form.currency === 'USD'} />
                {firstError(formErrors, 'swiftCode') && <small className="cms-field-error">{firstError(formErrors, 'swiftCode')}</small>}
              </label>
            </div>
            <label>
              <span className="field-label">{t('Alamat bank', 'Bank address')}</span>
              <input value={form.bankAddress} onChange={(e) => setForm({ ...form, bankAddress: e.target.value })} maxLength={255} placeholder={t('Cabang, kota, negara', 'Branch, city, country')} />
              {firstError(formErrors, 'bankAddress') && <small className="cms-field-error">{firstError(formErrors, 'bankAddress')}</small>}
            </label>
            <label>
              <span className="field-label">{t('Bank koresponden', 'Correspondent bank')}</span>
              <input value={form.correspondentBank} onChange={(e) => setForm({ ...form, correspondentBank: e.target.value })} maxLength={160} placeholder={t('opsional, untuk transfer USD', 'optional, for USD transfers')} />
              {firstError(formErrors, 'correspondentBank') && <small className="cms-field-error">{firstError(formErrors, 'correspondentBank')}</small>}
            </label>
            <div className="admin-form-row">
              <label>
                <span className="field-label">{t('Urutan tampil', 'Display order')}</span>
                <NumberInput min={0} value={form.sortOrder} onChange={(e) => setForm({ ...form, sortOrder: Number(e.target.value) || 0 })} />
              </label>
              <label className="cms-check" style={{ alignSelf: 'end' }}>
                <input type="checkbox" checked={form.isActive} onChange={(e) => setForm({ ...form, isActive: e.target.checked })} />
                <span>{t('Aktif (ditawarkan ke customer)', 'Active (offered to customers)')}</span>
              </label>
            </div>
            <div className="admin-modal-actions">
              <button type="button" className="btn btn-line btn-sm" onClick={() => setFormOpen(false)}>
                {t('Batal', 'Cancel')}
              </button>
              <button type="submit" className="btn btn-solid btn-sm" disabled={saving}>
                {saving ? t('Menyimpan...', 'Saving...') : editing ? t('Simpan perubahan', 'Save changes') : t('Tambah rekening', 'Add account')}
              </button>
            </div>
          </form>
        </AdminModal>
      )}
    </div>
  );
}
