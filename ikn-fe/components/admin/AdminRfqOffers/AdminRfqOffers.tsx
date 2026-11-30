'use client';

// Penawaran harga dari RFQ di panel admin (ASUMSI A-106): penawaran berjalan + riwayat putaran, form penawaran (baris
// produk dari item RFQ, qty, harga satuan per mata uang, masa berlaku, catatan), perpanjang masa berlaku, dan terima
// harga balasan customer. Semua baris wajib satu kategori produk (server menolak 422 MIXED_CATEGORIES).
import { useEffect, useMemo, useState } from 'react';
import Link from 'next/link';
import { confirmDialog } from '@/components/ConfirmDialog';
import Icon from '@/components/Icon';
import NumberInput from '@/components/NumberInput';
import { OfferLinesTable } from '@/components/RfqOfferPanel';
import Select from '@/components/Select';
import StatusBadge from '@/components/StatusBadge';
import { toast } from '@/components/Toast';
import { AdminCard } from '@/components/admin/AdminPage';
import { useLang } from '@/components/LanguageProvider';
import { api, apiPaged, errorMessage, fieldErrors } from '@/lib/api';
import type { AdminProduct } from '@/lib/admin';
import { refreshAdminBadges } from '@/lib/admin';
import { tr, type I18n } from '@/lib/cms';
import { formatDateTime, formatMoney, fromMinorInput, toMinorInput } from '@/lib/format';
import { RFQ_OFFER_STATUS_LABELS, RFQ_OFFER_STATUS_TONES, type RequestDetail, type RfqOffer } from '@/lib/requests';
import { isoDay } from '@/lib/shop';
import type { Currency } from '@/lib/types';
import styles from './AdminRfqOffers.module.css';

interface DraftLine {
  key: string;
  productId: number | null;
  qty: string;
  unitPrice: string;
  note: string;
}

function addDays(days: number): string {
  const date = new Date();
  date.setDate(date.getDate() + days);
  return isoDay(date);
}

let draftSeq = 0;
const nextKey = () => `l${++draftSeq}`;

export default function AdminRfqOffers({ request, onChange }: { request: RequestDetail; onChange: (request: RequestDetail) => void }) {
  const { lang } = useLang();
  const t = (id: string, en: string) => (lang === 'en' ? en : id);
  const defaults = request.offerDefaults;
  const offers = useMemo(() => request.offers || [], [request.offers]);
  const active = request.activeOffer || null;
  const latest = offers[0] || null;
  const base = `/admin/quote-requests/${encodeURIComponent(request.number)}/offers`;
  const closed = request.status === 'closed' || request.status === 'cancelled';

  const [products, setProducts] = useState<AdminProduct[]>([]);
  const [editing, setEditing] = useState(false);
  const [currency, setCurrency] = useState<Currency>('IDR');
  const [lines, setLines] = useState<DraftLine[]>([]);
  const [validUntil, setValidUntil] = useState('');
  const [note, setNote] = useState('');
  const [extendUntil, setExtendUntil] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [errors, setErrors] = useState<Record<string, string>>({});

  useEffect(() => {
    let alive = true;
    apiPaged<AdminProduct>('/admin/products?perPage=100')
      .then((res) => alive && setProducts(res.items))
      .catch(() => undefined);
    return () => {
      alive = false;
    };
  }, []);

  const productById = useMemo(() => new Map(products.map((p) => [p.id, p])), [products]);
  const validDays = defaults?.validDays ?? 14;
  const maxDays = defaults?.maxDays ?? 60;

  function catalogPrice(productId: number | null, cur: Currency): string {
    const product = productId ? productById.get(productId) : undefined;
    if (!product) return '';
    const minor = cur === 'USD' ? product.priceUsd : product.effectivePrice ?? product.price;
    return minor != null ? fromMinorInput(minor, cur) : '';
  }

  /** Mulai form: dari putaran tertentu (revisi / jawaban balasan) atau dari item RFQ. */
  function startEditing(from?: RfqOffer | null) {
    const cur: Currency = (from?.currency || defaults?.currency || 'IDR') === 'USD' ? 'USD' : 'IDR';
    setCurrency(cur);
    setLines(
      from
        ? from.lines.map((line) => ({ key: nextKey(), productId: line.productId, qty: String(line.qty), unitPrice: fromMinorInput(line.unitPrice, cur), note: line.note || '' }))
        : (defaults?.lines || []).map((line) => ({
            key: nextKey(),
            productId: line.productId,
            qty: String(line.qty),
            unitPrice: line.unitPrice != null && defaults?.currency === cur ? fromMinorInput(line.unitPrice, cur) : '',
            note: '',
          })),
    );
    setValidUntil(addDays(validDays));
    setNote('');
    setErrors({});
    setError('');
    setEditing(true);
  }

  function updateLine(key: string, patch: Partial<DraftLine>) {
    setLines((rows) => rows.map((row) => (row.key === key ? { ...row, ...patch } : row)));
  }

  const draftSubtotal = lines.reduce((sum, line) => sum + (toMinorInput(line.unitPrice, currency) ?? 0) * (Number(line.qty) || 0), 0);
  const categoryIds = new Set(lines.map((line) => (line.productId ? productById.get(line.productId)?.categoryId : undefined)).filter((id): id is number => id != null));
  const mixedCategories = categoryIds.size > 1;
  // Setting order dua pabrik mati: baris lintas pabrik asal ditolak server (422 MIXED_FACTORIES); pabrik kosong = pabrik bawaan.
  const factoryKeys = new Set(
    lines
      .map((line) => (line.productId ? productById.get(line.productId) : undefined))
      .filter((product): product is AdminProduct => product != null)
      .map((product) => product.factoryLocation?.code ?? 'default'),
  );
  const mixedFactories = defaults?.allowMultiFactoryOrders === false && factoryKeys.size > 1;

  async function call(path: string, method: 'POST' | 'PUT', body: Record<string, unknown>, success: string) {
    setBusy(true);
    setError('');
    setErrors({});
    try {
      const updated = await api<RequestDetail>(path, { method, body });
      onChange(updated);
      refreshAdminBadges();
      toast({ title: success, body: request.number, tone: 'success' });
      return true;
    } catch (err) {
      setErrors(fieldErrors(err));
      setError(errorMessage(err)); // termasuk 422 MIXED_CATEGORIES (pesan menyebut kategorinya)
      return false;
    } finally {
      setBusy(false);
    }
  }

  async function submit() {
    if (busy) return;
    const payload = {
      currency: defaults?.currencyLocked ? undefined : currency,
      lines: lines.map((line) => ({
        productId: line.productId,
        qty: Number(line.qty) || 0,
        unitPrice: toMinorInput(line.unitPrice, currency) ?? 0,
        note: line.note.trim() || null,
      })),
      validUntil: validUntil || null,
      note: note.trim() || null,
    };
    const ok = await confirmDialog({
      title: active ? t('Kirim penawaran baru?', 'Send a new offer?') : t('Kirim penawaran?', 'Send the offer?'),
      message: active
        ? t('Penawaran yang sedang berjalan diganti. Pemohon menerima email dan notifikasi.', 'The running offer is replaced. The requester gets an email and a notification.')
        : t('Pemohon menerima email berisi penawaran ini dan tautan untuk menjawab.', 'The requester gets an email with this offer and a link to answer.'),
      confirmLabel: t('Kirim', 'Send'),
    });
    if (!ok) return;
    if (await call(base, 'POST', payload, t('Penawaran terkirim', 'Offer sent'))) setEditing(false);
  }

  async function acceptCounter(offer: RfqOffer) {
    const ok = await confirmDialog({
      title: t('Terima harga balasan?', 'Accept the counter-offer?'),
      message: t(
        `Harga balasan menjadi harga terkunci untuk checkout pemohon selama ${validDays} hari (atau sampai tanggal berlaku yang Anda isi).`,
        `The counter-offer becomes the locked checkout price for ${validDays} days (or until the validity date you enter).`,
      ),
      confirmLabel: t('Terima', 'Accept'),
    });
    if (!ok) return;
    await call(`${base}/${offer.id}/accept`, 'POST', { validUntil: extendUntil || null }, t('Harga balasan diterima', 'Counter-offer accepted'));
  }

  async function extend(offer: RfqOffer) {
    if (!extendUntil) {
      setErrors({ validUntil: t('Isi tanggal berlaku baru.', 'Enter the new validity date.') });
      return;
    }
    await call(`${base}/${offer.id}/extend`, 'PUT', { validUntil: extendUntil }, t('Masa berlaku diperpanjang', 'Validity extended'));
  }

  const productName = (name: I18n | undefined) => (name ? tr(name, lang) : '');
  const extendTarget = active && (active.proposedBy === 'admin' || active.status === 'accepted')
    ? active
    : latest && latest.status === 'expired' && (latest.proposedBy === 'admin' || latest.acceptedAt)
      ? latest
      : null;
  const counterOpen = active && active.proposedBy === 'customer' && active.status === 'proposed' ? active : null;
  const shown = active || latest;

  return (
    <AdminCard
      title={t('Penawaran harga', 'Price offer')}
      desc={
        defaults?.customer
          ? t(`Akun customer: ${defaults.customer.name} (${defaults.customer.email}), mata uang ${defaults.currency}.`, `Customer account: ${defaults.customer.name} (${defaults.customer.email}), currency ${defaults.currency}.`)
          : t('Pemohon belum punya akun. Pilih mata uang sesuai pasar pemohon; menerima dan checkout wajib akun dengan email PIC.', 'The requester has no account yet. Choose the currency for their market; accepting and checkout need an account with the PIC email.')
      }
      action={
        !editing && !closed
          ? { label: shown ? t('Buat penawaran baru', 'New offer') : t('Buat penawaran', 'Create offer'), icon: 'tag', onClick: () => startEditing(counterOpen || active) }
          : undefined
      }
    >
      {shown && !editing && (
        <div className={styles.current}>
          <div className={styles.currentHead}>
            <strong>
              {t('Putaran', 'Round')} {shown.round} · {shown.proposedBy === 'admin' ? t('dari tim kita', 'from our team') : t('harga balasan pemohon', 'requester counter-offer')}
            </strong>
            <StatusBadge label={tr(RFQ_OFFER_STATUS_LABELS[shown.expired ? 'expired' : shown.status], lang)} tone={RFQ_OFFER_STATUS_TONES[shown.expired ? 'expired' : shown.status]} />
          </div>
          <p className="admin-field-hint">
            {shown.validUntil ? `${t('Berlaku sampai', 'Valid until')} ${formatDateTime(shown.validUntil, lang)}` : t('Belum ada masa berlaku (menunggu keputusan Anda).', 'No validity yet (waiting for your decision).')}
            {shown.createdBy ? ` · ${shown.createdBy.name}` : ''}
          </p>
          <OfferLinesTable offer={shown} />
          {shown.note && <p className={styles.note}><b>{t('Catatan', 'Note')}:</b> {shown.note}</p>}
          {shown.responseNote && <p className={styles.note}><b>{t('Alasan pemohon', 'Requester reason')}:</b> {shown.responseNote}</p>}
          {shown.orderNumber && (
            <p className={styles.note}>
              {t('Dipesan lewat', 'Ordered as')} <Link href={`/admin/orders/${encodeURIComponent(shown.orderNumber)}`}>{shown.orderNumber}</Link>
            </p>
          )}

          {!closed && (counterOpen || extendTarget) && (
            <div className={styles.row}>
              <label className={styles.inline}>
                <span className="field-label">{counterOpen ? t('Berlaku untuk checkout sampai', 'Checkout valid until') : t('Perpanjang sampai', 'Extend until')}</span>
                <input type="date" value={extendUntil} min={addDays(1)} max={addDays(maxDays)} onChange={(e) => setExtendUntil(e.target.value)} />
                {errors.validUntil && <small className="form-error">{errors.validUntil}</small>}
              </label>
              {counterOpen && (
                <button type="button" className="btn btn-solid btn-sm" disabled={busy} onClick={() => void acceptCounter(counterOpen)}>
                  <Icon name="checkCircle" size={15} /> {t('Terima harga balasan', 'Accept counter-offer')}
                </button>
              )}
              {!counterOpen && extendTarget && (
                <button type="button" className="btn btn-line btn-sm" disabled={busy} onClick={() => void extend(extendTarget)}>
                  <Icon name="clock" size={15} /> {t('Perpanjang', 'Extend')}
                </button>
              )}
            </div>
          )}
          {counterOpen && <p className="admin-field-hint">{t('Atau kirim penawaran baru sebagai jawaban (tombol di kanan atas).', 'Or answer with a new offer (button at the top right).')}</p>}
        </div>
      )}

      {!shown && !editing && <p className="admin-field-hint">{closed ? t('Permintaan sudah ditutup.', 'The request is closed.') : t('Belum ada penawaran untuk permintaan ini.', 'No offer for this request yet.')}</p>}

      {editing && (
        <div className="admin-form">
          <label>
            <span className="field-label">{t('Mata uang penawaran', 'Offer currency')}</span>
            {defaults?.currencyLocked ? (
              <input value={currency} readOnly />
            ) : (
              <Select value={currency} onChange={(e) => setCurrency(e.target.value === 'USD' ? 'USD' : 'IDR')}>
                <option value="IDR">IDR</option>
                <option value="USD">USD</option>
              </Select>
            )}
            {errors.currency && <small className="form-error">{errors.currency}</small>}
          </label>

          <div className={styles.lines}>
            {lines.map((line, index) => {
              const product = line.productId ? productById.get(line.productId) : undefined;
              return (
                <div key={line.key} className={styles.line}>
                  <label className={styles.product}>
                    <span className="field-label">{t('Produk', 'Product')}</span>
                    <Select
                      value={line.productId ? String(line.productId) : ''}
                      onChange={(e) => {
                        const id = Number(e.target.value) || null;
                        updateLine(line.key, { productId: id, unitPrice: line.unitPrice || catalogPrice(id, currency) });
                      }}
                    >
                      <option value="">{t('Pilih produk…', 'Choose a product…')}</option>
                      {products.map((p) => (
                        <option key={p.id} value={p.id}>
                          {productName(p.name)} · {productName(p.category?.name)}{p.priceMode === 'quote' ? ` · ${t('Penawaran', 'Quote')}` : ''}
                        </option>
                      ))}
                    </Select>
                    {errors[`lines.${index}.productId`] && <small className="form-error">{errors[`lines.${index}.productId`]}</small>}
                  </label>
                  <label>
                    <span className="field-label">{t('Jumlah', 'Quantity')}{product?.unit ? ` (${product.unit})` : ''}</span>
                    <NumberInput step={1} min={1} value={line.qty} onChange={(e) => updateLine(line.key, { qty: e.target.value })} />
                    {errors[`lines.${index}.qty`] && <small className="form-error">{errors[`lines.${index}.qty`]}</small>}
                  </label>
                  <label>
                    <span className="field-label">{t('Harga satuan', 'Unit price')} ({currency})</span>
                    <NumberInput currency={currency} min={0} value={line.unitPrice} onChange={(e) => updateLine(line.key, { unitPrice: e.target.value })} />
                    {errors[`lines.${index}.unitPrice`] && <small className="form-error">{errors[`lines.${index}.unitPrice`]}</small>}
                  </label>
                  <label className={styles.lineNote}>
                    <span className="field-label">{t('Catatan baris', 'Line note')}</span>
                    <input value={line.note} maxLength={500} onChange={(e) => updateLine(line.key, { note: e.target.value })} />
                  </label>
                  <button type="button" className="row-act" aria-label={t('Hapus baris', 'Remove line')} onClick={() => setLines((rows) => rows.filter((row) => row.key !== line.key))} disabled={lines.length <= 1}>
                    <Icon name="trash" size={15} />
                  </button>
                </div>
              );
            })}
            <button type="button" className="btn btn-line btn-sm" onClick={() => setLines((rows) => [...rows, { key: nextKey(), productId: null, qty: '1', unitPrice: '', note: '' }])}>
              + {t('Tambah produk', 'Add product')}
            </button>
            {mixedFactories && (
              <p className="form-error">
                {t(
                  'Pesanan dua pabrik sedang tidak diizinkan (Pengaturan Checkout). Satu penawaran hanya untuk produk dari satu pabrik asal.',
                  'Orders from two factories are turned off (Checkout Settings). One offer can only contain products from one factory.',
                )}
              </p>
            )}
            {mixedCategories && <p className="form-error">{t('Satu penawaran hanya untuk produk dari satu kategori. Buat penawaran terpisah untuk kategori lain.', 'One offer can only contain products from one category. Create a separate offer for the other category.')}</p>}
            {errors.lines && <p className="form-error">{errors.lines}</p>}
          </div>

          <p className={styles.total}>
            {t('Subtotal', 'Subtotal')}: <b>{formatMoney(draftSubtotal, currency)}</b>
            <small className="admin-field-hint"> {t('Ongkir, pajak, dan biaya lain dihitung saat checkout.', 'Shipping, tax, and other charges are calculated at checkout.')}</small>
          </p>

          <label>
            <span className="field-label">{t('Berlaku sampai', 'Valid until')}</span>
            <input type="date" value={validUntil} min={addDays(1)} max={addDays(maxDays)} onChange={(e) => setValidUntil(e.target.value)} />
            {errors.validUntil && <small className="form-error">{errors.validUntil}</small>}
          </label>
          <label>
            <span className="field-label">{t('Catatan untuk pemohon', 'Note to the requester')}</span>
            <textarea rows={3} value={note} maxLength={1000} onChange={(e) => setNote(e.target.value)} />
          </label>
          {error && <p className="form-error" role="alert">{error}</p>}
          <div className="admin-modal-actions">
            <button type="button" className="btn btn-line btn-sm" disabled={busy} onClick={() => setEditing(false)}>
              {t('Batal', 'Cancel')}
            </button>
            <button type="button" className="btn btn-solid btn-sm" disabled={busy || lines.length === 0 || mixedCategories || mixedFactories} onClick={() => void submit()}>
              {busy ? t('Mengirim…', 'Sending…') : t('Kirim penawaran', 'Send offer')}
            </button>
          </div>
        </div>
      )}

      {error && !editing && <p className="form-error" role="alert">{error}</p>}

      {offers.length > 1 && (
        <details className={styles.history}>
          <summary>{t('Riwayat penawaran', 'Offer history')} ({offers.length})</summary>
          <ol>
            {offers.map((o) => (
              <li key={o.id}>
                <span>
                  {t('Putaran', 'Round')} {o.round} · {o.proposedBy === 'admin' ? o.createdBy?.name || t('Admin', 'Admin') : t('Pemohon', 'Requester')} · {formatDateTime(o.createdAt, lang)}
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
    </AdminCard>
  );
}
