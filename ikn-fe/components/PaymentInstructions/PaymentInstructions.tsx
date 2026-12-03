'use client';

// Instruksi pembayaran untuk satu order: total (kode unik disorot), rekening tujuan / QRIS,
// teks instruksi metode, dan hitung mundur batas waktu. Dipakai halaman sukses checkout dan detail order.
// Order USD (ASUMSI A-86): angka dalam USD, hanya rekening USD beserta SWIFT/alamat bank/bank koresponden,
// tanpa kode unik, plus catatan bahwa biaya bank di luar negeri ditanggung pembeli.
// Order bertermin (ASUMSI A-97): dengan `installment` (termin lanjutan) nominal dan rekening diambil dari payment termin
// itu dan batas waktu diganti tanggal jatuh tempo termin (tanpa hitung mundur: termin terlambat tidak membatalkan order).
import { useEffect, useState } from 'react';
import Image from 'next/image';
import Icon from '@/components/Icon';
import { useLang } from '@/components/LanguageProvider';
import { toastError, toastInfo } from '@/components/Toast';
import { tr } from '@/lib/cms';
import { activePayment } from '@/lib/commerce';
import { formatDateTime, formatMoney, fromMinorInput, isUsd } from '@/lib/format';
import type { BankAccountInfo, CommerceConfig, Order, OrderInstallment } from '@/lib/types';

function useCountdown(target: string | null | undefined) {
  const [now, setNow] = useState(() => Date.now());
  useEffect(() => {
    if (!target) return;
    const id = window.setInterval(() => setNow(Date.now()), 1000);
    return () => window.clearInterval(id);
  }, [target]);
  if (!target) return null;
  const diff = new Date(target).getTime() - now;
  if (Number.isNaN(diff)) return null;
  if (diff <= 0) return { expired: true, text: '00:00:00' };
  const h = Math.floor(diff / 3_600_000);
  const m = Math.floor((diff % 3_600_000) / 60_000);
  const s = Math.floor((diff % 60_000) / 1000);
  const pad = (n: number) => String(n).padStart(2, '0');
  return { expired: false, text: `${pad(h)}:${pad(m)}:${pad(s)}` };
}

// `done` = judul toast setelah tersalin (mis. "Nominal disalin"); `failed` = judul bila browser menolak menyalin.
function CopyButton({ value, label, done, failed }: { value: string; label: string; done: string; failed: string }) {
  return (
    <button
      type="button"
      className="copy-btn"
      onClick={() => {
        // Tanpa Clipboard API (mis. halaman dibuka lewat http) tidak ada yang tersalin: beri tahu, jangan diam.
        const task = navigator.clipboard?.writeText(value);
        if (!task) toastError(failed);
        else task.then(() => toastInfo(done, value)).catch(() => toastError(failed));
      }}
      aria-label={label}
    >
      {label}
    </button>
  );
}

export default function PaymentInstructions({ order, config, installment = null }: { order: Order; config?: CommerceConfig | null; installment?: OrderInstallment | null }) {
  const { lang } = useLang();
  const t = (id: string, en: string) => (lang === 'en' ? en : id);
  // Termin lanjutan: status order sudah lewat pending_payment, jadi hitung mundur batas bayar order tidak dipakai.
  const balance = !!installment && installment.seq > 1;
  const countdown = useCountdown(!balance && order.status === 'pending_payment' ? order.paymentDueAt : null);

  const payment = balance ? installment.activePayment || installment.payments[installment.payments.length - 1] || null : activePayment(order);
  // Nama termin yang sedang ditagih (termin pertama: dari payment aktif order).
  const stage = balance ? installment.label : payment?.installment?.label || null;
  const currency = payment?.currency || order.currency || 'IDR';
  const usd = isUsd(currency);
  const methodCode = payment?.method || '';
  const methodInfo = config?.paymentMethods.find((m) => m.code === methodCode) || null;
  const isQris = !usd && (methodInfo?.type === 'qris_static' || methodCode === 'qris_static' || !!payment?.qrisImageUrl);
  const qrisUrl = payment?.qrisImageUrl || methodInfo?.qrisImageUrl || null;
  // Rekening dari payment; tanpa itu, semua rekening aktif se-mata-uang order.
  const banks: BankAccountInfo[] = payment?.bankAccount
    ? [payment.bankAccount]
    : !isQris
      ? (config?.bankAccounts || []).filter((bank) => (bank.currency || 'IDR') === currency)
      : [];
  // Teks metode transfer ditulis untuk rupiah (menyebut kode unik); order USD tidak punya kode unik, jadi memakai teks tetap.
  const instructions = usd
    ? t('Transfer tepat sebesar nominal di atas ke rekening tujuan, lalu unggah bukti transfer di halaman pesanan.', 'Transfer the exact amount above to the account shown, then upload the transfer receipt on the order page.')
    : tr(payment?.instructions || methodInfo?.instructions, lang);
  const amount = payment?.amount ?? (balance ? installment.amount : order.grandTotal);
  const uniqueCode = usd ? 0 : order.uniqueCode || 0;
  // Nilai yang disalin: rupiah bulat, atau desimal USD ("1250.00") agar cocok dengan formulir transfer.
  const amountText = usd ? fromMinorInput(amount, currency) : String(amount);
  // formatIDR → "Rp 8.330.502": tiga digit terakhir = kode unik yang disorot (hanya rupiah).
  const formatted = formatMoney(amount, currency);
  const highlightCode = !usd && uniqueCode > 0 && amount >= 1000;
  const copyFailed = t('Tidak bisa menyalin. Salin secara manual.', 'Could not copy. Please copy it manually.');

  return (
    <div className="pay-box">
      <div className="pay-amount">
        <span className="label">
          {stage ? `${t('Yang harus dibayar sekarang', 'Amount due now')}: ${tr(stage, lang)}` : t('Total yang harus dibayar', 'Amount due')}
          {usd ? ' (USD)' : ''}
        </span>
        <strong>
          {highlightCode ? (
            <>
              {formatted.slice(0, -3)}
              <mark className="pay-unique">{formatted.slice(-3)}</mark>
            </>
          ) : (
            formatted
          )}
        </strong>
        <CopyButton value={amountText} label={t('Salin nominal', 'Copy amount')} done={t('Nominal disalin', 'Amount copied')} failed={copyFailed} />
      </div>
      {uniqueCode > 0 && (
        <p className="pay-note">
          {t('Transfer tepat sampai 3 digit terakhir (kode unik', 'Transfer the exact amount including the last 3 digits (unique code')} <strong>{String(uniqueCode).padStart(3, '0')}</strong>) {t('agar pembayaran cepat dicocokkan.', 'so the payment can be matched quickly.')}
        </p>
      )}

      {payment?.methodName || methodInfo?.name ? (
        <p className="pay-method">
          <Icon name="wallet" size={16} /> {tr(payment?.methodName || methodInfo?.name, lang)}
        </p>
      ) : null}

      {isQris && qrisUrl && (
        <div className="co-qris">
          <Image src={qrisUrl} alt="QRIS" width={220} height={220} unoptimized />
          <span className="qty-moq">{t('Pindai dengan aplikasi pembayaran Anda', 'Scan with your payment app')}</span>
        </div>
      )}

      {banks.length > 0 && (
        <div className="co-banks" style={{ margin: '16px 0' }}>
          {banks.map((bank) => (
            <div key={bank.id} className="co-bank bank-card">
              <div>
                <span className="co-bank-name">{bank.bankName}{bank.currency && bank.currency !== 'IDR' ? ` · ${bank.currency}` : ''}</span>
                <span className="co-bank-no">{bank.accountNumber}</span>
                <span className="co-bank-holder">a.n. {bank.accountHolder}</span>
                {(bank.swiftCode || bank.bankAddress || bank.correspondentBank) && (
                  <span className="co-bank-detail">
                    {bank.swiftCode && <>SWIFT <b className="mono">{bank.swiftCode}</b></>}
                    {bank.bankAddress && <><br />{t('Alamat bank', 'Bank address')}: {bank.bankAddress}</>}
                    {bank.correspondentBank && <><br />{t('Bank koresponden', 'Correspondent bank')}: {bank.correspondentBank}</>}
                  </span>
                )}
              </div>
              <CopyButton value={bank.accountNumber} label={t('Salin', 'Copy')} done={t('Nomor rekening disalin', 'Account number copied')} failed={copyFailed} />
            </div>
          ))}
        </div>
      )}

      {usd && (
        <p className="pay-bank-note">
          {t(
            'Biaya bank di luar negeri (termasuk bank koresponden) ditanggung pembeli. Jumlah yang kami terima dicatat saat verifikasi.',
            'Bank charges abroad (including correspondent banks) are borne by the buyer. The amount we receive is recorded at verification.',
          )}
        </p>
      )}

      {instructions && <p className="pd-quote-note">{instructions}</p>}

      {balance && installment.dueAt && (
        <div className={`pay-countdown ${installment.overdue ? 'is-expired' : ''}`}>
          <Icon name="target" size={16} />
          <span>
            {t('Jatuh tempo', 'Due date')}: <strong>{formatDateTime(installment.dueAt, lang)}</strong>
            {installment.overdue && <> · <span className="pay-timer">{t('terlambat', 'overdue')}</span></>}
          </span>
        </div>
      )}

      {!balance && order.paymentDueAt && order.status === 'pending_payment' && (
        <div className={`pay-countdown ${countdown?.expired ? 'is-expired' : ''}`}>
          <Icon name="target" size={16} />
          <span>
            {t('Batas waktu', 'Deadline')}: <strong>{formatDateTime(order.paymentDueAt, lang)}</strong>
            {countdown && <> · <span className="pay-timer">{countdown.expired ? t('lewat', 'passed') : countdown.text}</span></>}
          </span>
        </div>
      )}
    </div>
  );
}
