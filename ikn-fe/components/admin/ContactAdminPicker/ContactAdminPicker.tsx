'use client';

import { useLang } from '@/components/LanguageProvider';
import type { ContactAdminOption, ContactCategoryAdmin } from '@/lib/admin';
import styles from './ContactAdminPicker.module.css';

interface ContactAdminPickerProps {
  label: string;
  /** Akun admin aktif bermodul Pesan Kontak (GET /admin/contact-categories/admin-options). */
  options: ContactAdminOption[];
  /** Akun yang tersimpan di kategori; dipakai untuk menampilkan akun terpilih yang tidak lagi ada di `options`. */
  saved?: ContactCategoryAdmin[];
  value: number[];
  onChange: (ids: number[]) => void;
  error?: string;
}

/**
 * Pemilih akun yang boleh membuka satu kategori pesan kontak (ASUMSI A-114). Tidak ada yang dicentang = semua admin
 * aktif bermodul Pesan Kontak. Super admin selalu bisa membuka, jadi tampil tercentang dan terkunci.
 */
export default function ContactAdminPicker({ label, options, saved = [], value, onChange, error }: ContactAdminPickerProps) {
  const { lang } = useLang();
  const t = (id: string, en: string) => (lang === 'en' ? en : id);
  const selected = new Set(value);
  const regular = options.filter((option) => !option.isSuperAdmin);
  const supers = options.filter((option) => option.isSuperAdmin);
  // Akun yang tersimpan tetapi tidak lagi memenuhi syarat (nonaktif atau modulnya dicabut).
  const stale = saved.filter((admin) => selected.has(admin.id) && !options.some((option) => option.id === admin.id));
  const toggle = (id: number) => onChange(selected.has(id) ? value.filter((item) => item !== id) : [...value, id]);
  const restricted = value.length > 0;

  return (
    <div className={styles.field}>
      <span className="field-label">{label}</span>
      <p className={`${styles.state} ${restricted ? styles.restricted : ''}`} role="status">
        {restricted
          ? t(`Hanya ${value.length} akun yang dicentang dan super admin yang bisa membuka pesan kategori ini.`, `Only the ${value.length} ticked account${value.length > 1 ? 's' : ''} and super admins can open messages in this category.`)
          : t('Belum ada yang dicentang: semua admin dengan modul Pesan Kontak bisa membuka.', 'Nothing ticked: every admin with the Contact Messages module can open it.')}
      </p>
      <ul className={styles.list}>
        {regular.map((option) => (
          <li key={option.id}>
            <label className="cms-check">
              <input type="checkbox" checked={selected.has(option.id)} onChange={() => toggle(option.id)} />
              <span>
                {option.name} <small>{option.email}</small>
              </span>
            </label>
          </li>
        ))}
        {stale.map((admin) => (
          <li key={admin.id}>
            <label className="cms-check">
              <input type="checkbox" checked onChange={() => toggle(admin.id)} />
              <span>
                {admin.name} <small>{admin.email}</small>
                <em className={styles.warn}>{t('Tidak aktif atau tanpa modul Pesan Kontak, jadi tidak bisa membuka.', 'Inactive or without the Contact Messages module, so it cannot open them.')}</em>
              </span>
            </label>
          </li>
        ))}
        {supers.map((option) => (
          <li key={option.id}>
            <label className="cms-check">
              <input type="checkbox" checked disabled readOnly />
              <span>
                {option.name} <small>{option.email}</small>
                <em>{t('Super admin, selalu bisa membuka.', 'Super admin, can always open.')}</em>
              </span>
            </label>
          </li>
        ))}
      </ul>
      {regular.length === 0 && stale.length === 0 && (
        <small className="admin-field-hint">
          {t('Belum ada akun admin biasa dengan modul Pesan Kontak. Tambahkan modulnya di menu Akun Admin.', 'No regular admin account has the Contact Messages module yet. Add it under Admin Accounts.')}
        </small>
      )}
      {error && <small className="cms-field-error">{error}</small>}
    </div>
  );
}
