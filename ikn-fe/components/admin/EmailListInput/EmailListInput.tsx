'use client';

import { useId, useState, type ClipboardEvent, type KeyboardEvent } from 'react';
import Icon from '@/components/Icon';
import { useLang } from '@/components/LanguageProvider';
import { isEmail, validationText } from '@/lib/validation';
import styles from './EmailListInput.module.css';

interface EmailListInputProps {
  /** Teks label field (dirender sebagai `.field-label`, jadi tombol bantuan "?" ikut terpasang). */
  label?: string;
  value: string[];
  onChange: (next: string[]) => void;
  /** Batas jumlah alamat; bawaan 10 (sama dengan batas server). */
  max?: number;
  placeholder?: string;
  /** Penjelasan di bawah field, mis. apa yang terjadi bila daftar kosong. */
  hint?: string;
  /** Galat dari server untuk field ini. */
  error?: string;
  disabled?: boolean;
}

const SPLIT = /[\s,;]+/;

/** Rapikan seperti server: trim, huruf kecil, tanpa ganda. */
export function tidyEmails(list: string[]): string[] {
  return Array.from(new Set(list.map((email) => email.trim().toLowerCase()).filter(Boolean)));
}

/**
 * Isian beberapa alamat email sebagai chip (penerima email notifikasi, email kategori pesan kontak). Alamat ditambahkan
 * dengan Enter, koma, titik koma, spasi, atau saat kotak ditinggalkan; menempel beberapa alamat sekaligus juga bisa.
 * Alamat yang formatnya salah tidak ditambahkan dan pesannya tampil di bawah kotak (lib/validation.ts).
 */
export default function EmailListInput({ label, value, onChange, max = 10, placeholder, hint, error, disabled = false }: EmailListInputProps) {
  const { lang } = useLang();
  const t = (id: string, en: string) => (lang === 'en' ? en : id);
  const [draft, setDraft] = useState('');
  const [draftError, setDraftError] = useState('');
  const labelId = useId();
  const full = value.length >= max;

  /** Tambahkan alamat dari teks; mengembalikan true bila semua bagian diterima (kotak dikosongkan). */
  function commit(text: string): boolean {
    const parts = text.split(SPLIT).map((part) => part.trim().toLowerCase()).filter(Boolean);
    if (!parts.length) {
      setDraft('');
      setDraftError('');
      return true;
    }
    const invalid = parts.filter((part) => !isEmail(part));
    const next = tidyEmails([...value, ...parts.filter((part) => isEmail(part))]);
    const overflow = next.length > max;
    if (next.length !== value.length) onChange(next.slice(0, max));
    if (invalid.length) {
      // Alamat yang salah tetap di kotak agar bisa diperbaiki.
      setDraft(invalid.join(', '));
      setDraftError(validationText.email[lang === 'en' ? 'en' : 'id']);
      return false;
    }
    setDraft('');
    setDraftError(overflow ? t(`Paling banyak ${max} alamat.`, `At most ${max} addresses.`) : '');
    return !overflow;
  }

  function onKeyDown(event: KeyboardEvent<HTMLInputElement>) {
    if (event.key === 'Enter' || event.key === ',' || event.key === ';' || (event.key === ' ' && draft.trim())) {
      // Enter tidak boleh mengirim formulir induk.
      event.preventDefault();
      commit(draft);
    } else if (event.key === 'Backspace' && !draft && value.length) {
      onChange(value.slice(0, -1));
    }
  }

  function onPaste(event: ClipboardEvent<HTMLInputElement>) {
    const text = event.clipboardData.getData('text');
    if (!SPLIT.test(text.trim())) return; // satu alamat: biarkan menempel biasa agar bisa disunting
    event.preventDefault();
    commit(`${draft} ${text}`);
  }

  return (
    <div className={styles.field}>
      {label && (
        <span className="field-label" id={labelId}>
          {label}
        </span>
      )}
      <div className={`${styles.box}${disabled ? ` ${styles.disabled}` : ''}${error || draftError ? ` ${styles.invalid}` : ''}`}>
        {value.map((email) => (
          <span key={email} className={styles.chip}>
            <span className={styles.address}>{email}</span>
            <button type="button" onClick={() => onChange(value.filter((item) => item !== email))} disabled={disabled} aria-label={`${t('Hapus', 'Remove')} ${email}`}>
              <Icon name="close" size={13} />
            </button>
          </span>
        ))}
        <input
          type="text"
          inputMode="email"
          autoComplete="off"
          autoCapitalize="none"
          spellCheck={false}
          className={styles.input}
          value={draft}
          disabled={disabled || (full && !draft)}
          placeholder={full ? t(`Sudah ${max} alamat`, `${max} addresses reached`) : placeholder ?? t('nama@perusahaan.com, lalu Enter', 'name@company.com, then Enter')}
          aria-labelledby={label ? labelId : undefined}
          aria-label={label ? undefined : t('Tambah alamat email', 'Add an email address')}
          aria-invalid={draftError ? true : undefined}
          onChange={(event) => {
            setDraft(event.target.value);
            if (draftError) setDraftError('');
          }}
          onKeyDown={onKeyDown}
          onPaste={onPaste}
          onBlur={() => commit(draft)}
        />
      </div>
      {hint && <small className="admin-field-hint">{hint}</small>}
      {draftError && (
        <small className="cms-field-error" role="alert">
          {draftError}
        </small>
      )}
      {error && <small className="cms-field-error">{error}</small>}
    </div>
  );
}
