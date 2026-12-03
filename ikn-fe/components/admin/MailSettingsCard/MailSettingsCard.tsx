'use client';

import { useState } from 'react';
import { AdminCard, type AdminCardCollapse } from '@/components/admin/AdminPage';
import { firstError, type FieldErrors } from '@/components/admin/cms';
import { useAuth } from '@/components/AuthProvider';
import Icon from '@/components/Icon';
import { useLang } from '@/components/LanguageProvider';
import Select from '@/components/Select';
import { toastError, toastOk, toastWarn } from '@/components/Toast';
import { api, ApiError } from '@/lib/api';
import { emailError, isEmail } from '@/lib/validation';
import type { MailEncryption, MailMode, MailSettings } from '@/lib/cms';

interface Props {
  value: MailSettings;
  onChange: (patch: Partial<MailSettings>) => void;
  errors: FieldErrors;
  /** Dipakai Pengaturan Situs: kartu bisa dilipat. */
  collapse?: AdminCardCollapse;
}

interface MailTestResult {
  mode: MailMode;
  mailer: string;
  host: string;
  from: string;
  /** Alamat yang benar-benar dikirimi (alamat pengalihan bila pengalihan uji aktif). */
  to: string;
  requestedTo?: string;
  redirected?: boolean;
}

/**
 * Kartu "Notifikasi email" di Pengaturan Situs (ASUMSI A-82): mode pengiriman, SMTP webmail klien, dan tombol
 * "Kirim email uji" yang memakai nilai form (belum disimpan) lewat POST /admin/site-settings/mail-test.
 * Pengalihan uji (`redirect_to`, ASUMSI A-116): selagi terisi, semua email keluar hanya dikirim ke alamat itu.
 */
export default function MailSettingsCard({ value, onChange, errors, collapse }: Props) {
  const { lang } = useLang();
  const { admin } = useAuth();
  const t = (id: string, en: string) => (lang === 'en' ? en : id);
  const [to, setTo] = useState(admin?.email ?? '');
  const [testing, setTesting] = useState(false);
  const [showPassword, setShowPassword] = useState(false);
  const smtp = value.mode === 'smtp';
  // Grup mail hanya boleh diubah super admin (bisa membelokkan email reset kata sandi akun lain).
  const locked = admin?.role !== 'super_admin';
  const redirect = (value.redirect_to ?? '').trim();
  const redirectInvalid = emailError(redirect, lang === 'en' ? 'en' : 'id');

  async function sendTest() {
    if (testing) return;
    if (!isEmail(to)) {
      toastWarn(t('Isi alamat tujuan email uji dengan benar', 'Enter a valid address for the test email'));
      return;
    }
    setTesting(true);
    try {
      const result = await api<{ data: MailTestResult; message?: string }>('/admin/site-settings/mail-test', {
        method: 'POST',
        body: { to, mail: value },
        raw: true,
      });
      const via = result.data.mode === 'smtp' ? `SMTP ${result.data.host}` : t('pengaturan server', 'server settings');
      toastOk(t('Email uji terkirim', 'Test email sent'), `${result.message ?? result.data.to} (${via})`);
    } catch (err) {
      // 422 validasi isian SMTP: gabungkan pesan per field; selain itu pesan dari server (mis. alasan SMTP menolak).
      const fieldMessages = err instanceof ApiError && err.status === 422 ? Object.values(err.errors).flat().join(' ') : '';
      toastError(fieldMessages || err, t('Email uji gagal dikirim', 'Test email failed'));
    } finally {
      setTesting(false);
    }
  }

  const fieldError = (key: keyof MailSettings) => firstError(errors, `mail.${key}`);
  const text = (key: Exclude<keyof MailSettings, 'mode' | 'port' | 'encryption' | 'password' | 'redirect_to'>, label: string, extra: Partial<JSX.IntrinsicElements['input']> = {}) => (
    <label>
      <span className="field-label">{label}</span>
      <input value={value[key]} onChange={(e) => onChange({ [key]: e.target.value })} maxLength={190} disabled={!smtp} {...extra} />
      {fieldError(key) && <small className="cms-field-error">{fieldError(key)}</small>}
    </label>
  );

  return (
    <AdminCard
      collapse={collapse}
      title={t('Notifikasi email', 'Email notifications')}
      desc={t(
        'Email otomatis ke customer dan admin: verifikasi akun, persetujuan/penolakan akun, reset password, pesanan baru, bukti bayar, pembayaran diterima/ditolak, pengiriman, dan pengingat bayar.',
        'Automatic emails to customers and admins: account verification, approval/rejection, password reset, new orders, payment proofs, payment accepted/rejected, shipping, and payment reminders.',
      )}
    >
      {locked && (
        <p className="admin-field-hint" role="note">
          {t(
            'Hanya super admin yang bisa mengubah pengaturan email. Isian di bawah ditampilkan untuk dibaca saja.',
            'Only a super admin can change the email settings. The fields below are read-only.',
          )}
        </p>
      )}
      {/* fieldset disabled mengunci semua kontrol di dalamnya untuk admin biasa (server juga menolak perubahan grup mail). */}
      <fieldset disabled={locked} style={{ border: 0, padding: 0, margin: 0, minWidth: 0 }}>
      <div className="admin-form">
        <label>
          <span className="field-label">{t('Pengiriman email', 'Email delivery')}</span>
          <Select value={value.mode} onChange={(e) => onChange({ mode: e.target.value as MailMode })}>
            <option value="smtp">{t('SMTP sendiri (email webmail perusahaan)', 'Own SMTP (company webmail)')}</option>
            <option value="server">{t('Ikuti pengaturan server (dari tim TI)', 'Use the server settings (from IT)')}</option>
            <option value="off">{t('Tidak kirim email (hanya notifikasi di aplikasi)', 'Do not send email (in-app notifications only)')}</option>
          </Select>
          <small className="admin-field-hint">
            {t(
              'Pilih "SMTP sendiri" lalu isi data akun email webmail dari hosting (mis. noreply@ptikn.com). Perubahan langsung berlaku setelah disimpan.',
              'Choose "Own SMTP" and fill in the webmail account from the hosting panel (e.g. noreply@ptikn.com). Changes apply as soon as you save.',
            )}
          </small>
          {fieldError('mode') && <small className="cms-field-error">{fieldError('mode')}</small>}
        </label>

        <div className="admin-form-row">
          {text('host', t('Server SMTP (host)', 'SMTP server (host)'), { placeholder: 'smtp.hostinger.com', className: 'mono', required: smtp })}
          <label>
            <span className="field-label">{t('Port', 'Port')}</span>
            {/* eslint-disable-next-line no-restricted-syntax -- a port is an identifier, not a quantity: no thousands separators */}
            <input
              type="number"
              min={1}
              max={65535}
              value={value.port}
              onChange={(e) => onChange({ port: Number(e.target.value) || 0 })}
              disabled={!smtp}
              className="mono"
            />
            {fieldError('port') && <small className="cms-field-error">{fieldError('port')}</small>}
          </label>
          <label>
            <span className="field-label">{t('Enkripsi', 'Encryption')}</span>
            <Select value={value.encryption} onChange={(e) => onChange({ encryption: e.target.value as MailEncryption })} disabled={!smtp}>
              <option value="ssl">SSL (port 465)</option>
              <option value="tls">TLS / STARTTLS (port 587)</option>
              <option value="">{t('Tanpa enkripsi (port 25)', 'None (port 25)')}</option>
            </Select>
            {fieldError('encryption') && <small className="cms-field-error">{fieldError('encryption')}</small>}
          </label>
        </div>

        <div className="admin-form-row">
          {text('username', t('Username SMTP', 'SMTP username'), { placeholder: 'noreply@ptikn.com', autoComplete: 'off', className: 'mono' })}
          <label>
            <span className="field-label">{t('Password SMTP', 'SMTP password')}</span>
            <div className="admin-input-affix">
              <input
                type={showPassword ? 'text' : 'password'}
                value={value.password}
                onChange={(e) => onChange({ password: e.target.value })}
                disabled={!smtp}
                autoComplete="new-password"
                maxLength={255}
                className="mono"
              />
              <button type="button" className="btn btn-line btn-sm" onClick={() => setShowPassword((s) => !s)} aria-label={showPassword ? t('Sembunyikan', 'Hide') : t('Tampilkan', 'Show')} disabled={!smtp}>
                <Icon name={showPassword ? 'eyeOff' : 'eye'} size={15} />
              </button>
            </div>
            <small className="admin-field-hint">
              {t('Password tersimpan tidak ditampilkan (********). Biarkan apa adanya bila tidak diganti; kosongkan untuk menghapus.', 'The saved password is not shown (********). Leave it as is to keep it; clear it to remove it.')}
            </small>
            {fieldError('password') && <small className="cms-field-error">{fieldError('password')}</small>}
          </label>
        </div>

        <div className="admin-form-row">
          {text('from_address', t('Alamat pengirim (From)', 'Sender address (From)'), { type: 'email', placeholder: 'noreply@ptikn.com', className: 'mono', required: smtp })}
          {text('from_name', t('Nama pengirim', 'Sender name'), { placeholder: 'PT Industri Karet Nusantara', maxLength: 120 })}
        </div>

        <label>
          <span className="field-label">{t('Alihkan semua email ke (mode uji)', 'Redirect all email to (test mode)')}</span>
          <input
            type="email"
            value={value.redirect_to ?? ''}
            onChange={(e) => onChange({ redirect_to: e.target.value })}
            placeholder={t('kosong = email dikirim ke penerima aslinya', 'empty = email goes to its real recipients')}
            maxLength={190}
            className="mono"
            aria-invalid={redirectInvalid ? true : undefined}
          />
          <small className="admin-field-hint">
            {t(
              'Untuk server demo atau uji coba: selagi terisi, semua email (ke customer maupun admin) hanya dikirim ke alamat ini. Kosongkan di server produksi.',
              'For a demo or test server: while filled, every email (to customers and admins) is delivered only to this address. Leave empty on the production server.',
            )}
          </small>
          {redirectInvalid && <small className="cms-field-error">{redirectInvalid}</small>}
          {fieldError('redirect_to') && <small className="cms-field-error">{fieldError('redirect_to')}</small>}
        </label>
        {redirect && !redirectInvalid && (
          <p className="form-error" role="status">
            <Icon name="alert" size={16} />{' '}
            {t(
              `Pengalihan uji aktif: customer dan admin tidak menerima email. Semua email dikirim ke ${redirect}.`,
              `Test redirect is on: customers and admins receive no email. Every email goes to ${redirect}.`,
            )}
          </p>
        )}

        <div className="admin-form-row" style={{ alignItems: 'end' }}>
          <label>
            <span className="field-label">{t('Kirim email uji ke', 'Send test email to')}</span>
            <input type="email" value={to} onChange={(e) => setTo(e.target.value)} placeholder="admin@ptikn.com" maxLength={190} className="mono" />
          </label>
          <div>
            <button type="button" className="btn btn-line btn-sm" onClick={() => void sendTest()} disabled={testing || !to || value.mode === 'off'}>
              <Icon name="send" size={15} /> {testing ? t('Mengirim...', 'Sending...') : t('Kirim email uji', 'Send test email')}
            </button>
          </div>
        </div>
        <p className="admin-field-hint">
          {t(
            'Email uji memakai isian di atas walaupun belum disimpan, jadi bisa dicek dulu sebelum menekan "Simpan pengaturan".',
            'The test uses the values above even before saving, so you can verify them before pressing "Save settings".',
          )}
        </p>
      </div>
      </fieldset>
    </AdminCard>
  );
}
