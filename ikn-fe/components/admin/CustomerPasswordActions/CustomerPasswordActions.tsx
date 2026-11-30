'use client';

import { useState, type FormEvent } from 'react';
import AdminModal from '@/components/admin/AdminModal';
import { confirmDialog } from '@/components/ConfirmDialog';
import Icon from '@/components/Icon';
import PasswordChecklist from '@/components/PasswordChecklist';
import { toast } from '@/components/Toast';
import { useLang } from '@/components/LanguageProvider';
import { api, errorMessage } from '@/lib/api';
import type { AdminCustomerRow } from '@/lib/admin';
import { confirmError, isStrongPassword, validationText } from '@/lib/validation';
import styles from './CustomerPasswordActions.module.css';

type Customer = Pick<AdminCustomerRow, 'id' | 'name' | 'email' | 'company' | 'status' | 'emailVerifiedAt'>;

// Tanpa huruf/angka yang mudah tertukar saat dibacakan (0/O, 1/l/I).
const UPPER = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
const LOWER = 'abcdefghijkmnopqrstuvwxyz';
const DIGITS = '23456789';
const GENERATED_LENGTH = 14;

function randomIndex(max: number): number {
  const buf = new Uint32Array(1);
  // Tolak nilai di ujung rentang agar sebaran merata (tanpa bias modulo).
  const limit = Math.floor(0x100000000 / max) * max;
  let value = 0;
  do {
    crypto.getRandomValues(buf);
    value = buf[0] ?? 0;
  } while (value >= limit);
  return value % max;
}

/** Kata sandi acak yang lolos PASSWORD_PATTERN: minimal satu huruf besar, satu huruf kecil, satu angka. */
export function generatePassword(length = GENERATED_LENGTH): string {
  const all = UPPER + LOWER + DIGITS;
  const chars = [UPPER, LOWER, DIGITS].map((set) => set[randomIndex(set.length)]);
  while (chars.length < length) chars.push(all[randomIndex(all.length)]);
  for (let i = chars.length - 1; i > 0; i--) {
    const j = randomIndex(i + 1);
    [chars[i], chars[j]] = [chars[j], chars[i]];
  }
  return chars.join('');
}

// Bagian "Akses akun" di detail customer admin (ASUMSI A-108): kirim tautan reset atau set kata sandi baru.
// Kata sandi hanya ada di state form ini; dikosongkan saat modal ditutup atau setelah tersimpan.
export default function CustomerPasswordActions({ customer }: { customer: Customer }) {
  const { lang } = useLang();
  const t = (id: string, en: string) => (lang === 'en' ? en : id);
  const [sending, setSending] = useState(false);
  const [open, setOpen] = useState(false);
  const [password, setPassword] = useState('');
  const [confirm, setConfirm] = useState('');
  const [show, setShow] = useState(false);
  const [generated, setGenerated] = useState(false);
  const [copied, setCopied] = useState(false);
  const [error, setError] = useState('');
  const [saving, setSaving] = useState(false);
  // Bawaan dicentang: customer wajib membuat kata sandi sendiri saat masuk berikutnya (ASUMSI A-108).
  const [requireChange, setRequireChange] = useState(true);

  const who = customer.company || customer.name;
  const blocked = customer.status === 'rejected' || customer.status === 'inactive';

  function reset() {
    setPassword('');
    setConfirm('');
    setShow(false);
    setGenerated(false);
    setCopied(false);
    setError('');
    setRequireChange(true);
  }

  function close() {
    reset();
    setOpen(false);
  }

  async function sendLink() {
    if (sending) return;
    const ok = await confirmDialog({
      title: t('Kirim tautan atur ulang?', 'Send reset link?'),
      message: t(
        `Customer menerima email berisi tautan untuk membuat kata sandi baru di ${customer.email}. Kata sandi lama tetap berlaku sampai customer menyimpan yang baru.`,
        `The customer gets an email at ${customer.email} with a link to set a new password. The current password keeps working until they save a new one.`,
      ),
      confirmLabel: t('Kirim tautan', 'Send link'),
    });
    if (!ok) return;
    setSending(true);
    try {
      const result = await api<{ sentTo: string; expiresInMinutes: number }>(`/admin/customers/${customer.id}/password-reset-link`, { method: 'POST' });
      toast({
        title: t('Tautan atur ulang dikirim', 'Reset link sent'),
        body: t(`Dikirim ke ${result.sentTo}, berlaku ${result.expiresInMinutes} menit.`, `Sent to ${result.sentTo}, valid for ${result.expiresInMinutes} minutes.`),
        icon: 'mail',
        tone: 'success',
      });
    } catch (err) {
      toast({ title: t('Tautan belum terkirim', 'Link not sent'), body: errorMessage(err), tone: 'danger' });
    } finally {
      setSending(false);
    }
  }

  function generate() {
    const next = generatePassword();
    setPassword(next);
    setConfirm(next);
    setShow(true);
    setGenerated(true);
    setCopied(false);
    setError('');
  }

  async function copy() {
    try {
      await navigator.clipboard.writeText(password);
      setCopied(true);
    } catch {
      setError(t('Gagal menyalin. Salin manual dari kolom kata sandi.', 'Copy failed. Copy it from the password field by hand.'));
    }
  }

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (saving) return;
    if (!isStrongPassword(password)) {
      setError(validationText.password[lang]);
      return;
    }
    if (password !== confirm) {
      setError(validationText.confirm[lang]);
      return;
    }
    setError('');
    const ok = await confirmDialog({
      title: t('Ganti kata sandi customer?', 'Change customer password?'),
      message: t(
        `Kata sandi ${who} diganti sekarang. Customer dikeluarkan dari semua perangkat dan menerima email pemberitahuan (tanpa kata sandi).${requireChange ? ' Saat masuk berikutnya customer wajib membuat kata sandi sendiri.' : ''} Berikan kata sandi baru lewat saluran yang aman.`,
        `The password of ${who} is changed now. The customer is signed out on all devices and gets a notification email (without the password).${requireChange ? ' At next sign-in they must set their own password.' : ''} Share the new password through a safe channel.`,
      ),
      confirmLabel: t('Ganti kata sandi', 'Change password'),
    });
    if (!ok) return;
    setSaving(true);
    try {
      await api(`/admin/customers/${customer.id}/password`, { method: 'PUT', body: { password, passwordConfirmation: confirm, requireChange } });
      toast({
        title: t('Kata sandi diganti', 'Password changed'),
        body: t(`${who} harus masuk lagi dengan kata sandi baru.`, `${who} must log in again with the new password.`),
        tone: 'success',
      });
      close();
    } catch (err) {
      setError(errorMessage(err));
    } finally {
      setSaving(false);
    }
  }

  const mismatch = confirmError(password, confirm, lang);

  return (
    <section className={styles.panel}>
      <h3 className="admin-subtitle">{t('Akses akun', 'Account access')}</h3>
      <p className="admin-field-hint">
        {t('Bantu customer yang lupa kata sandi. Kata sandi tidak pernah ditampilkan atau dikirim lewat email.', 'Help a customer who forgot their password. Passwords are never shown or sent by email.')}
      </p>
      {(blocked || !customer.emailVerifiedAt) && (
        <p className="admin-field-hint">
          {blocked
            ? t('Status akun ini membuat customer tetap tidak bisa masuk sampai akun diaktifkan atau disetujui.', 'With this account status the customer still cannot log in until the account is activated or approved.')
            : t('Email customer belum diverifikasi, jadi customer belum bisa masuk walau kata sandinya diganti.', 'The customer email is not verified yet, so they cannot log in even after a password change.')}
        </p>
      )}
      <div className={styles.buttons}>
        <button type="button" className="btn btn-line btn-sm" onClick={() => void sendLink()} disabled={sending}>
          <Icon name="mail" size={15} /> {sending ? t('Mengirim...', 'Sending...') : t('Kirim tautan atur ulang', 'Send reset link')}
        </button>
        <button
          type="button"
          className="btn btn-line btn-sm"
          onClick={() => {
            reset();
            setOpen(true);
          }}
        >
          {t('Atur kata sandi baru', 'Set new password')}
        </button>
      </div>

      {open && (
        <AdminModal title={t('Atur kata sandi baru', 'Set new password')} onClose={close} small>
          <form className="admin-form" onSubmit={(e) => void submit(e)} autoComplete="off">
            <p className="admin-field-hint">
              <strong>{who}</strong> · <span className="mono">{customer.email}</span>
            </p>
            <label>
              <span className="field-label">{t('Kata sandi baru', 'New password')}</span>
              <div className="admin-input-affix">
                <input
                  type={show ? 'text' : 'password'}
                  value={password}
                  onChange={(e) => {
                    setPassword(e.target.value);
                    setGenerated(false);
                    setCopied(false);
                  }}
                  autoComplete="new-password"
                  maxLength={200}
                  className="mono"
                  required
                />
                <button type="button" className="btn btn-line btn-sm" onClick={() => setShow((s) => !s)} aria-label={show ? t('Sembunyikan', 'Hide') : t('Tampilkan', 'Show')}>
                  <Icon name={show ? 'eyeOff' : 'eye'} size={15} />
                </button>
              </div>
            </label>
            <PasswordChecklist value={password} />
            <label>
              <span className="field-label">{t('Ulangi kata sandi baru', 'Repeat new password')}</span>
              <input type={show ? 'text' : 'password'} value={confirm} onChange={(e) => setConfirm(e.target.value)} autoComplete="new-password" maxLength={200} className="mono" required />
              {mismatch && <small className="cms-field-error">{mismatch}</small>}
            </label>
            <div className={styles.buttons}>
              <button type="button" className="btn btn-line btn-sm" onClick={generate}>
                <Icon name="refresh" size={15} /> {t('Buat kata sandi acak', 'Generate password')}
              </button>
              {generated && (
                <button type="button" className="btn btn-line btn-sm" onClick={() => void copy()} disabled={copied}>
                  {copied ? t('Tersalin', 'Copied') : t('Salin kata sandi', 'Copy password')}
                </button>
              )}
            </div>
            {generated && (
              <small className="admin-field-hint">
                {t('Salin sekarang. Kata sandi ini tidak bisa dilihat lagi setelah disimpan atau jendela ditutup.', 'Copy it now. This password cannot be viewed again after saving or closing this window.')}
              </small>
            )}
            <div className="cms-check-field">
              <label className="cms-check">
                <input type="checkbox" checked={requireChange} onChange={(e) => setRequireChange(e.target.checked)} />
                <span>{t('Wajibkan customer mengganti kata sandi saat masuk berikutnya', 'Require this customer to change their password at next sign-in')}</span>
              </label>
            </div>
            {error && (
              <p className="admin-form-error" role="alert">
                {error}
              </p>
            )}
            <div className="admin-modal-actions">
              <button type="button" className="btn btn-line btn-sm" onClick={close}>
                {t('Batal', 'Cancel')}
              </button>
              <button type="submit" className="btn btn-solid btn-sm" disabled={saving}>
                {saving ? t('Menyimpan...', 'Saving...') : t('Simpan kata sandi', 'Save password')}
              </button>
            </div>
          </form>
        </AdminModal>
      )}
    </section>
  );
}
