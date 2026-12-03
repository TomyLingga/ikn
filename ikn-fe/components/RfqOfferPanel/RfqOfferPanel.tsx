'use client';

// Penawaran harga RFQ untuk pemohon (ASUMSI A-106): penawaran berjalan + riwayat putaran. Di portal customer yang
// email akunnya sama dengan email PIC bisa menyetujui, menolak (alasan), atau mengajukan harga balasan per baris, lalu
// checkout penawaran yang disetujui. Di halaman lacak publik hanya tampilan + ajakan masuk/daftar dengan email PIC.
import { useState } from 'react';
import Link from 'next/link';
import { confirmDialog } from '@/components/ConfirmDialog';
import Icon from '@/components/Icon';
import NumberInput from '@/components/NumberInput';
import StatusBadge from '@/components/StatusBadge';
import { toastError, toastOk, toastWarn } from '@/components/Toast';
import { useLang } from '@/components/LanguageProvider';
import { api } from '@/lib/api';
import { tr } from '@/lib/cms';
import { formatDateTime, formatMoney, fromMinorInput, toMinorInput } from '@/lib/format';
import {
  RFQ_OFFER_STATUS_LABELS,
  RFQ_OFFER_STATUS_TONES,
  formatQuantity,
  offerCheckoutHref,
  requestTrackHref,
  type RequestDetail,
  type RfqOffer,
} from '@/lib/requests';
import styles from './RfqOfferPanel.module.css';

export interface RfqOfferPanelProps {
  request: RequestDetail;
  /** Portal customer: aksi menjawab dan checkout aktif (bila offerAccess.canRespond). */
  portal?: boolean;
  onChange?: (request: RequestDetail) => void;
}

type Mode = 'view' | 'reject' | 'counter';

export function OfferLinesTable({ offer, prices, onPrice }: { offer: RfqOffer; prices?: Record<number, string>; onPrice?: (lineId: number, raw: string) => void }) {
  const { lang } = useLang();
  const t = (id: string, en: string) => (lang === 'en' ? en : id);
  const money = (value: number) => formatMoney(value, offer.currency);

  return (
    <table className={styles.lines}>
      <thead>
        <tr>
          <th>{t('Produk', 'Product')}</th>
          <th className={styles.num}>{t('Jumlah', 'Quantity')}</th>
          <th className={styles.num}>{t('Harga satuan', 'Unit price')}</th>
          <th className={styles.num}>{t('Jumlah harga', 'Amount')}</th>
        </tr>
      </thead>
      <tbody>
        {offer.lines.map((line) => (
          <tr key={line.id}>
            <td data-label={t('Produk', 'Product')}>
              {tr(line.productName, lang)}
              {line.productCode && <small className={styles.code}> {line.productCode}</small>}
              {line.note && <small className={styles.lineNote}>{line.note}</small>}
            </td>
            <td data-label={t('Jumlah', 'Quantity')} className={styles.num}>
              {formatQuantity(line.qty, lang)} {line.unit}
            </td>
            <td data-label={t('Harga satuan', 'Unit price')} className={styles.num}>
              {prices && onPrice ? (
                <NumberInput
                  className={styles.priceInput}
                  currency={offer.currency}
                  min={0}
                  value={prices[line.id] ?? ''}
                  onChange={(e) => onPrice(line.id, e.target.value)}
                  aria-label={`${t('Harga balasan', 'Counter price')} ${tr(line.productName, lang)}`}
                />
              ) : (
                money(line.unitPrice)
              )}
            </td>
            <td data-label={t('Jumlah harga', 'Amount')} className={styles.num}>
              {money(prices && onPrice ? (toMinorInput(prices[line.id], offer.currency) ?? 0) * line.qty : line.lineTotal)}
            </td>
          </tr>
        ))}
      </tbody>
      <tfoot>
        <tr>
          <td colSpan={3}>{t('Subtotal', 'Subtotal')}</td>
          <td className={styles.num}>
            {money(prices && onPrice ? offer.lines.reduce((sum, line) => sum + (toMinorInput(prices[line.id], offer.currency) ?? 0) * line.qty, 0) : offer.subtotal)}
          </td>
        </tr>
      </tfoot>
    </table>
  );
}

export default function RfqOfferPanel({ request, portal = false, onChange }: RfqOfferPanelProps) {
  const { lang } = useLang();
  const t = (id: string, en: string) => (lang === 'en' ? en : id);
  const [mode, setMode] = useState<Mode>('view');
  const [reason, setReason] = useState('');
  const [note, setNote] = useState('');
  const [prices, setPrices] = useState<Record<number, string>>({});
  const [busy, setBusy] = useState(false);
  // Pesan isian harga balasan yang belum lengkap; hasil aksi (setuju/tolak/balas) tampil sebagai toast.
  const [error, setError] = useState('');

  const offers = request.offers || [];
  if (request.kind !== 'rfq' || offers.length === 0) return null;

  const active = request.activeOffer || null;
  const latest = offers[0] as RfqOffer; // offers.length > 0 sudah diperiksa
  const shown: RfqOffer = active || latest;
  const access = request.offerAccess;
  const canAct = portal && !!access?.canRespond;
  const awaitingCustomer = !!active && active.proposedBy === 'admin' && active.status === 'proposed' && !active.expired;
  const awaitingAdmin = !!active && active.proposedBy === 'customer' && active.status === 'proposed';
  const checkoutReady = !!active && active.status === 'accepted' && !active.expired;
  const ordered = offers.find((o) => o.status === 'ordered' && o.orderNumber);
  const portalHref = requestTrackHref(true, request.number);

  const blockedText = (): string | null => {
    if (!access || access.canRespond) return null;
    switch (access.reason) {
      case 'login_required':
        return t(`Untuk menjawab penawaran, masuk atau daftar dengan email ${access.email}.`, `To answer the offer, log in or register with ${access.email}.`);
      case 'email_mismatch':
        return t(`Penawaran ini hanya bisa dijawab dari akun dengan email ${access.email}.`, `This offer can only be answered from the account that uses ${access.email}.`);
      case 'not_active':
        return t('Akun Anda belum disetujui. Penawaran bisa dijawab setelah akun aktif.', 'Your account is not approved yet. You can answer once it is active.');
      case 'not_verified':
        return t('Verifikasi email akun Anda lebih dulu, lalu buka penawaran ini lagi.', 'Verify your account email first, then open this offer again.');
      case 'currency_mismatch':
        return t(
          `Penawaran ini dalam ${shown.currency}, sedangkan akun Anda bertransaksi dalam ${access.accountCurrency}. Hubungi tim kami agar penawaran diterbitkan ulang.`,
          `This offer is in ${shown.currency}, but your account trades in ${access.accountCurrency}. Contact our team so the offer can be reissued.`,
        );
      default:
        return null;
    }
  };

  async function act(action: 'accept' | 'reject' | 'counter', body?: Record<string, unknown>) {
    if (!active || busy) return;
    setBusy(true);
    setError('');
    try {
      const updated = await api<RequestDetail>(`/customer/requests/${encodeURIComponent(request.number)}/offers/${active.id}/${action}`, { method: 'POST', body: body || {} });
      onChange?.(updated);
      setMode('view');
      setReason('');
      setNote('');
      toastOk(action === 'accept' ? t('Penawaran disetujui', 'Offer accepted') : action === 'reject' ? t('Penawaran ditolak', 'Offer rejected') : t('Harga balasan terkirim', 'Counter-offer sent'), request.number);
    } catch (err) {
      toastError(err);
    } finally {
      setBusy(false);
    }
  }

  async function accept() {
    if (!active) return;
    const ok = await confirmDialog({
      title: t('Setujui penawaran?', 'Accept this offer?'),
      message: t(
        `Harga terkunci untuk checkout sampai ${active.validUntil ? formatDateTime(active.validUntil, lang) : '-'}. Ongkos kirim, pajak, dan biaya lain dihitung saat checkout.`,
        `Prices are locked for checkout until ${active.validUntil ? formatDateTime(active.validUntil, lang) : '-'}. Shipping, tax, and other charges are calculated at checkout.`,
      ),
      confirmLabel: t('Setujui', 'Accept'),
    });
    if (ok) await act('accept');
  }

  function startCounter() {
    if (!active) return;
    setPrices(Object.fromEntries(active.lines.map((line) => [line.id, fromMinorInput(line.unitPrice, active.currency)])));
    setMode('counter');
    setError('');
  }

  function submitCounter() {
    if (!active) return;
    const lines = active.lines.map((line) => ({ lineId: line.id, unitPrice: toMinorInput(prices[line.id], active.currency) ?? 0 }));
    if (lines.some((line) => line.unitPrice <= 0)) {
      setError(t('Isi harga satuan untuk setiap baris.', 'Enter a unit price for every line.'));
      toastWarn(t('Isi harga satuan untuk setiap baris', 'Enter a unit price for every line'));
      return;
    }
    void act('counter', { lines, note: note.trim() || null });
  }

  return (
    <section className={styles.card} aria-labelledby={`offer-${request.number}`}>
      <header className={styles.head}>
        <div>
          <h3 id={`offer-${request.number}`} className={styles.title}>
            {t('Penawaran harga', 'Price offer')} <span className={styles.round}>{t('putaran', 'round')} {shown.round}</span>
          </h3>
          {shown.validUntil && (
            <p className={styles.sub}>
              {t('Berlaku sampai', 'Valid until')} {formatDateTime(shown.validUntil, lang)}
            </p>
          )}
        </div>
        <StatusBadge label={tr(RFQ_OFFER_STATUS_LABELS[shown.expired ? 'expired' : shown.status], lang)} tone={RFQ_OFFER_STATUS_TONES[shown.expired ? 'expired' : shown.status]} />
      </header>

      <OfferLinesTable offer={shown} prices={mode === 'counter' ? prices : undefined} onPrice={mode === 'counter' ? (id, raw) => setPrices((p) => ({ ...p, [id]: raw })) : undefined} />
      <p className={styles.hint}>{t('Belum termasuk ongkos kirim, pajak, dan biaya lain yang dihitung saat checkout.', 'Excludes shipping, tax, and other charges calculated at checkout.')}</p>
      {shown.note && (
        <p className={styles.note}>
          <b>{shown.proposedBy === 'admin' ? t('Catatan tim kami', 'Note from our team') : t('Catatan Anda', 'Your note')}:</b> {shown.note}
        </p>
      )}
      {shown.status === 'rejected' && shown.responseNote && (
        <p className={styles.note}>
          <b>{t('Alasan penolakan', 'Rejection reason')}:</b> {shown.responseNote}
        </p>
      )}

      {awaitingAdmin && <p className={styles.info}>{t('Harga balasan Anda sedang ditinjau tim kami. Kami akan mengabari lewat email.', 'Our team is reviewing your counter-offer. We will email you.')}</p>}
      {!active && latest.status === 'rejected' && <p className={styles.info}>{t('Anda menolak penawaran ini. Tim kami bisa mengirim penawaran baru.', 'You rejected this offer. Our team may send a new one.')}</p>}
      {!active && latest.status === 'expired' && <p className={styles.info}>{t('Penawaran lewat masa berlaku. Hubungi tim kami bila masih dibutuhkan.', 'The offer has expired. Contact our team if you still need it.')}</p>}
      {ordered && (
        <p className={styles.info}>
          {t('Penawaran sudah dipesan:', 'This offer has been ordered:')}{' '}
          {portal ? <Link href={`/dashboard/pesanan/${encodeURIComponent(ordered.orderNumber || '')}`}>{ordered.orderNumber}</Link> : <b>{ordered.orderNumber}</b>}
        </p>
      )}

      {(awaitingCustomer || checkoutReady) && !canAct && blockedText() && (
        <div className={styles.blocked}>
          <Icon name="alert" size={16} />
          <p>
            {blockedText()}{' '}
            {access?.reason === 'login_required' && (
              <>
                <Link href={`/login?next=${encodeURIComponent(portalHref)}`}>{t('Masuk', 'Log in')}</Link>
                {' · '}
                <Link href={`/login?mode=register&next=${encodeURIComponent(portalHref)}`}>{t('Daftar', 'Register')}</Link>
              </>
            )}
          </p>
        </div>
      )}
      {(awaitingCustomer || checkoutReady) && !portal && access?.canRespond && (
        <p className={styles.info}>
          <Link href={portalHref}>{t('Buka penawaran di portal untuk menjawab', 'Open the offer in the portal to answer')}</Link>
        </p>
      )}

      {canAct && awaitingCustomer && mode === 'view' && (
        <div className={styles.actions}>
          <button type="button" className="btn btn-solid btn-sm" disabled={busy} onClick={() => void accept()}>
            <Icon name="checkCircle" size={15} /> {t('Setujui', 'Accept')}
          </button>
          <button type="button" className="btn btn-line btn-sm" disabled={busy} onClick={startCounter}>
            {t('Ajukan harga balasan', 'Send counter-offer')}
          </button>
          <button type="button" className="btn btn-line btn-sm" disabled={busy} onClick={() => { setMode('reject'); setError(''); }}>
            {t('Tolak', 'Reject')}
          </button>
        </div>
      )}

      {canAct && awaitingCustomer && mode === 'counter' && (
        <div className={styles.form}>
          <p className={styles.hint}>{t('Ubah harga satuan pada baris yang ingin Anda tawar. Jumlah tidak bisa diubah.', 'Change the unit price on the lines you want to negotiate. Quantities cannot be changed.')}</p>
          <label>
            <span className="label">{t('Catatan untuk tim kami (opsional)', 'Note to our team (optional)')}</span>
            <textarea rows={3} value={note} maxLength={1000} onChange={(e) => setNote(e.target.value)} />
          </label>
          <div className={styles.actions}>
            <button type="button" className="btn btn-solid btn-sm" disabled={busy} onClick={submitCounter}>
              {busy ? t('Mengirim…', 'Sending…') : t('Kirim harga balasan', 'Send counter-offer')}
            </button>
            <button type="button" className="btn btn-line btn-sm" disabled={busy} onClick={() => setMode('view')}>
              {t('Batal', 'Cancel')}
            </button>
          </div>
        </div>
      )}

      {canAct && awaitingCustomer && mode === 'reject' && (
        <div className={styles.form}>
          <label>
            <span className="label">{t('Alasan menolak', 'Reason for rejecting')}</span>
            <textarea rows={3} value={reason} maxLength={1000} required onChange={(e) => setReason(e.target.value)} />
          </label>
          <div className={styles.actions}>
            <button type="button" className="btn btn-solid btn-sm" disabled={busy || reason.trim() === ''} onClick={() => void act('reject', { reason: reason.trim() })}>
              {busy ? t('Mengirim…', 'Sending…') : t('Tolak penawaran', 'Reject offer')}
            </button>
            <button type="button" className="btn btn-line btn-sm" disabled={busy} onClick={() => setMode('view')}>
              {t('Batal', 'Cancel')}
            </button>
          </div>
        </div>
      )}

      {canAct && checkoutReady && active && (
        <div className={styles.checkout}>
          <p>{t('Penawaran disetujui. Lanjutkan ke checkout untuk memilih pengiriman dan pembayaran.', 'The offer is accepted. Continue to checkout to choose delivery and payment.')}</p>
          <Link href={offerCheckoutHref(active.id, request.number)} className="btn btn-solid btn-sm">
            {t('Checkout penawaran ini', 'Check out this offer')} <Icon name="arrow" size={15} />
          </Link>
        </div>
      )}

      {error && <p className="form-error" role="alert">{error}</p>}

      {offers.length > 1 && (
        <details className={styles.history}>
          <summary>{t('Riwayat penawaran', 'Offer history')} ({offers.length})</summary>
          <ol>
            {offers.map((o) => (
              <li key={o.id}>
                <span>
                  {t('Putaran', 'Round')} {o.round} · {o.proposedBy === 'admin' ? t('Tim PT IKN', 'PT IKN team') : t('Pemohon', 'Requester')} · {formatDateTime(o.createdAt, lang)}
                </span>
                <span className={styles.histRight}>
                  {formatMoney(o.subtotal, o.currency)}{' '}
                  <StatusBadge small label={tr(RFQ_OFFER_STATUS_LABELS[o.status], lang)} tone={RFQ_OFFER_STATUS_TONES[o.status]} />
                </span>
              </li>
            ))}
          </ol>
        </details>
      )}
    </section>
  );
}
