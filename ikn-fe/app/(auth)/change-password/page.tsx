'use client';

import { Suspense, useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import Link from 'next/link';
import { useRouter, useSearchParams } from 'next/navigation';
import Icon from '@/components/Icon';
import AuthPage, { authStyles as styles } from '@/components/auth';
import { useAuth } from '@/components/AuthProvider';
import PasswordChecklist from '@/components/PasswordChecklist';
import { useLang } from '@/components/LanguageProvider';
import { api, errorMessage, fieldErrors, PASSWORD_CHANGE_PATH } from '@/lib/api';
import { toastError, toastInfo, toastOk, toastWarn } from '@/components/Toast';
import { safeRedirect } from '@/lib/safe-redirect';
import { confirmError, isStrongPassword, validationText } from '@/lib/validation';

// Tujuan setelah selesai: hanya path di origin ini (lib/safe-redirect.ts), bukan halaman ini sendiri, bukan area admin.
function safeNext(value: string | null): string {
  return safeRedirect(value, '/dashboard', { admin: 'deny', exclude: [PASSWORD_CHANGE_PATH] });
}

// Ganti kata sandi wajib (ASUMSI A-108): admin menyetel kata sandi customer dengan kewajiban ganti saat masuk berikutnya.
// Kata sandi saat ini tidak ditanyakan: customer baru saja masuk dengan kata sandi dari admin, remember me sudah dicabut
// saat admin menyetelnya, dan server hanya membuka PUT /customer/password/required-change selama flag aktif.
function ChangeForm() {
  const router = useRouter();
  const params = useSearchParams();
  const { lang } = useLang();
  const t = (id: string, en: string) => (lang === 'en' ? en : id);
  const { customer, ready, refresh, logout } = useAuth();
  const next = safeNext(params.get('next'));

  const [password, setPassword] = useState('');
  const [confirm, setConfirm] = useState('');
  const [show, setShow] = useState(false);
  const [busy, setBusy] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});

  useEffect(() => {
    if (!ready) return;
    if (!customer) router.replace(`/login?redirect=${encodeURIComponent(`${PASSWORD_CHANGE_PATH}?next=${encodeURIComponent(next)}`)}`);
    else if (!customer.mustChangePassword) router.replace(next);
  }, [ready, customer, next, router]);

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (busy) return;
    if (!isStrongPassword(password)) {
      toastWarn(validationText.password[lang]);
      return;
    }
    if (password !== confirm) {
      toastWarn(validationText.confirm[lang]);
      return;
    }
    setBusy(true);
    setErrors({});
    try {
      await api('/customer/password/required-change', { method: 'PUT', body: { password, passwordConfirmation: confirm } });
      await refresh();
      toastOk(t('Kata sandi disimpan', 'Password saved'));
      router.replace(next);
    } catch (err) {
      setErrors(fieldErrors(err));
      toastError(errorMessage(err, t('Kata sandi belum tersimpan.', 'The password was not saved.')));
      setBusy(false);
    }
  }

  async function signOut() {
    await logout().catch(() => undefined);
    toastInfo(t('Anda sudah keluar', 'You are logged out'));
    router.replace('/login');
  }

  if (!ready || !customer?.mustChangePassword) {
    return <p className={styles.loading}>{t('Memuat…', 'Loading…')}</p>;
  }

  return (
    <form className={styles.form} onSubmit={handleSubmit}>
      <p>
        {t('Masuk sebagai', 'Signed in as')} <strong>{customer.email}</strong>
      </p>
      <label className={styles.field}>
        <span>{t('Kata sandi baru', 'New password')}</span>
        <span className={styles.passwordField}>
          <input
            name="password"
            type={show ? 'text' : 'password'}
            autoComplete="new-password"
            required
            minLength={8}
            maxLength={200}
            value={password}
            onChange={(e) => setPassword(e.target.value)}
            placeholder={t('Min. 8 karakter: huruf besar, kecil, dan angka', 'Min. 8 characters: upper, lower and a number')}
          />
          <button type="button" className={styles.eyeButton} onClick={() => setShow((v) => !v)} aria-label={show ? t('Sembunyikan kata sandi', 'Hide password') : t('Lihat kata sandi', 'Show password')} aria-pressed={show}>
            <Icon name={show ? 'eyeOff' : 'eye'} size={20} />
          </button>
        </span>
        <PasswordChecklist value={password} />
        <small>{t('Harus berbeda dari kata sandi yang diberikan admin.', 'Must be different from the password the administrator gave you.')}</small>
        {errors.password && <small className="form-error">{errors.password}</small>}
      </label>
      <label className={styles.field}>
        <span>{t('Ulangi kata sandi baru', 'Confirm new password')}</span>
        <input
          name="passwordConfirmation"
          type={show ? 'text' : 'password'}
          autoComplete="new-password"
          required
          minLength={8}
          maxLength={200}
          value={confirm}
          onChange={(e) => setConfirm(e.target.value)}
          aria-invalid={!!confirmError(password, confirm, lang)}
          className={confirmError(password, confirm, lang) ? styles.invalid : confirm ? styles.valid : undefined}
        />
        {confirmError(password, confirm, lang) ? (
          <small className={styles.fieldError} role="alert">
            {confirmError(password, confirm, lang)}
          </small>
        ) : (
          confirm && <small className={styles.fieldOk}>✓ {validationText.confirmOk[lang]}</small>
        )}
      </label>
      <button type="submit" className={styles.primaryButton} disabled={busy}>
        {busy ? t('Menyimpan…', 'Saving…') : t('Simpan dan lanjutkan', 'Save and continue')} <Icon name="arrow" size={18} />
      </button>
      <button type="button" className="link" onClick={() => void signOut()}>
        {t('Keluar', 'Log out')}
      </button>
    </form>
  );
}

export default function ChangePasswordPage() {
  const { lang } = useLang();
  const t = (id: string, en: string) => (lang === 'en' ? en : id);
  return (
    <AuthPage
      eyebrow={t('Keamanan akun', 'Account security')}
      title={t('Buat kata sandi baru', 'Set a new password')}
      lead={t(
        'Admin sudah mengatur kata sandi sementara untuk akun Anda. Buat kata sandi milik Anda sendiri sebelum melanjutkan.',
        'An administrator set a temporary password for your account. Create your own password before you continue.',
      )}
      footer={<Link href="/kontak">{t('Butuh bantuan? Hubungi kami', 'Need help? Contact us')}</Link>}
    >
      <Suspense fallback={<p className={styles.loading}>{t('Memuat…', 'Loading…')}</p>}>
        <ChangeForm />
      </Suspense>
    </AuthPage>
  );
}
