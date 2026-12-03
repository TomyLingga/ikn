'use client';

// Detail admin permintaan penawaran (RFQ) atau sampel (ASUMSI A-100, A-101): isi permintaan + kartu ubah status.
// Status tujuan hanya dari `allowedTransitions` server. Sampel: disetujui wajib penanggung ongkir, ditolak wajib alasan,
// dikirim wajib kurir + nomor resi. Catatan ikut tercatat di riwayat dan dikirim ke email pemohon.
// ASUMSI A-112: menyetujui sampel wajib jumlah + satuan per baris (satuan bawaan = satuan produk); setiap perubahan
// status boleh membawa lampiran (mis. Delivery Order) yang tampil di riwayat dan halaman lacak pemohon.
import { useCallback, useEffect, useState, type FormEvent } from 'react';
import Link from 'next/link';
import { confirmDialog } from '@/components/ConfirmDialog';
import Icon from '@/components/Icon';
import NumberInput from '@/components/NumberInput';
import RequestDetailView from '@/components/RequestDetailView';
import AdminRfqOffers from '@/components/admin/AdminRfqOffers';
import Select from '@/components/Select';
import Spinner from '@/components/Spinner';
import { toastError, toastOk, toastWarn } from '@/components/Toast';
import { AdminCard } from '@/components/admin/AdminPage';
import { useLang } from '@/components/LanguageProvider';
import { api, apiUpload, errorMessage, fieldErrors } from '@/lib/api';
import { refreshAdminBadges } from '@/lib/admin';
import { tr } from '@/lib/cms';
import { SHIPPING_PAYER_LABELS, itemQuantityText, requestStatusLabel, type RequestDetail, type RequestKind, type ShippingPayer } from '@/lib/requests';
import { isoDay } from '@/lib/shop';
import { formatMb } from '@/lib/upload-progress';
import styles from './AdminRequestDetail.module.css';

/** Lampiran status: PDF atau gambar, paling banyak 3 berkas (config requests.status_attachment_max_files). */
const MAX_FILES = 3;
const FILE_ACCEPT = 'application/pdf,image/jpeg,image/png,image/webp';
const FILE_TYPES = FILE_ACCEPT.split(',');

type ApprovedRow = { qty: number | ''; unit: string };

/** Isian awal jumlah disetujui: nilai tersimpan bila ada, satuan bawaan = satuan produk. */
function approvedDefaults(request: RequestDetail): Record<number, ApprovedRow> {
  const out: Record<number, ApprovedRow> = {};
  request.items.forEach((item) => {
    out[item.id] = { qty: item.approvedQuantity ?? '', unit: item.approvedUnit || item.unit || '' };
  });
  return out;
}

export default function AdminRequestDetail({ kind, number }: { kind: RequestKind; number: string }) {
  const { lang } = useLang();
  const t = (id: string, en: string) => (lang === 'en' ? en : id);
  const base = kind === 'rfq' ? '/admin/quote-requests' : '/admin/sample-requests';

  const [request, setRequest] = useState<RequestDetail | null>(null);
  const [loadError, setLoadError] = useState('');
  const [status, setStatus] = useState('');
  const [note, setNote] = useState('');
  const [payer, setPayer] = useState<ShippingPayer | ''>('');
  const [courier, setCourier] = useState('');
  const [trackingNumber, setTrackingNumber] = useState('');
  const [shippedAt, setShippedAt] = useState(() => isoDay(new Date()));
  const [approved, setApproved] = useState<Record<number, ApprovedRow>>({});
  const [files, setFiles] = useState<File[]>([]);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [errors, setErrors] = useState<Record<string, string>>({});

  const load = useCallback(async () => {
    try {
      const data = await api<RequestDetail>(`${base}/${encodeURIComponent(number)}`);
      setRequest(data);
      setApproved(approvedDefaults(data));
      setStatus(data.allowedTransitions?.[0] || '');
    } catch (err) {
      setLoadError(errorMessage(err));
    }
  }, [base, number]);

  useEffect(() => {
    void load();
  }, [load]);

  async function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    if (!request || !status || busy) return;
    if (status === 'cancelled' || status === 'rejected') {
      const ok = await confirmDialog({
        title: status === 'cancelled' ? t('Batalkan permintaan?', 'Cancel this request?') : t('Tolak permintaan sampel?', 'Reject this sample request?'),
        message: t('Pemohon menerima email dengan status baru dan catatan Anda. Status ini tidak bisa diubah lagi.', 'The requester gets an email with the new status and your note. This status cannot be changed again.'),
        confirmLabel: status === 'cancelled' ? t('Batalkan', 'Cancel request') : t('Tolak', 'Reject'),
        tone: 'danger',
      });
      if (!ok) return;
    }
    const body: Record<string, unknown> = { status, note: note.trim() || null };
    if (kind === 'sample' && status === 'approved') {
      body.shippingPayer = payer || null;
      const missing = request.items.findIndex((item) => !(Number(approved[item.id]?.qty) > 0));
      if (missing >= 0) {
        setErrors({ [`items.${missing}.approvedQuantity`]: t('Isi jumlah sampel yang disetujui.', 'Enter the approved sample quantity.') });
        setError(t('Isi jumlah sampel yang disetujui untuk setiap produk.', 'Enter the approved sample quantity for every product.'));
        toastWarn(t('Jumlah disetujui belum lengkap', 'Approved quantity missing'), t('Isi jumlah sampel yang disetujui untuk setiap produk.', 'Enter the approved sample quantity for every product.'));
        return;
      }
      body.items = request.items.map((item) => ({
        id: item.id,
        approvedQuantity: Number(approved[item.id]?.qty),
        approvedUnit: (approved[item.id]?.unit || '').trim() || null,
      }));
    }
    if (kind === 'sample' && status === 'shipped') Object.assign(body, { courier: courier.trim(), trackingNumber: trackingNumber.trim(), shippedAt });

    setBusy(true);
    setError('');
    setErrors({});
    try {
      const path = `${base}/${encodeURIComponent(request.number)}/status`;
      let updated: RequestDetail;
      if (files.length > 0) {
        // Berkas tidak terbaca PHP pada PUT, jadi multipart lewat POST ke path yang sama (payload = JSON yang sama).
        const form = new FormData();
        form.append('payload', JSON.stringify(body));
        files.forEach((file) => form.append('attachments[]', file));
        updated = await apiUpload<RequestDetail>(path, form);
      } else {
        updated = await api<RequestDetail>(path, { method: 'PUT', body });
      }
      setRequest(updated);
      setStatus(updated.allowedTransitions?.[0] || '');
      setApproved(approvedDefaults(updated));
      setFiles([]);
      setNote('');
      refreshAdminBadges();
      toastOk(t('Status diperbarui', 'Status updated'), `${updated.number}: ${requestStatusLabel(kind, updated.status, lang)}`);
    } catch (err) {
      setErrors(fieldErrors(err));
      toastError(err);
    } finally {
      setBusy(false);
    }
  }

  function addFiles(list: FileList | null) {
    if (!list) return;
    const picked = Array.from(list);
    const wrong = picked.find((file) => !FILE_TYPES.includes(file.type));
    if (wrong) {
      const message = t(`"${wrong.name}" bukan PDF atau gambar (JPG, PNG, WebP).`, `"${wrong.name}" is not a PDF or image (JPG, PNG, WebP).`);
      setErrors((prev) => ({ ...prev, attachments: message }));
      toastWarn(t('Berkas tidak didukung', 'File not supported'), message);
      return;
    }
    const next = [...files, ...picked];
    if (next.length > MAX_FILES) {
      const message = t(`Lampiran paling banyak ${MAX_FILES} berkas.`, `You can attach at most ${MAX_FILES} files.`);
      setErrors((prev) => ({ ...prev, attachments: message }));
      toastWarn(t('Lampiran terlalu banyak', 'Too many attachments'), message);
      return;
    }
    setErrors((prev) => ({ ...prev, attachments: '' }));
    setFiles(next);
  }

  if (loadError) return <p className="form-error">{loadError}</p>;
  if (!request) return <Spinner block label={t('Memuat permintaan…', 'Loading request…')} />;

  const transitions = request.allowedTransitions || [];
  const noteLabel = status === 'rejected' ? t('Alasan penolakan', 'Rejection reason') : t('Catatan untuk pemohon (opsional)', 'Note to the requester (optional)');

  return (
    <div>
      <Link href={base} className={`link ${styles.back}`}>
        <Icon name="chevronLeft" size={15} /> {kind === 'rfq' ? t('Permintaan Penawaran', 'Quote Requests') : t('Permintaan Sampel', 'Sample Requests')}
      </Link>
      <div className={styles.grid}>
        <RequestDetailView
          request={request}
          forAdmin
          offerSlot={kind === 'rfq' ? <AdminRfqOffers request={request} onChange={(updated) => { setRequest(updated); setStatus(updated.allowedTransitions?.[0] || ''); }} /> : null}
        />
        <div className={styles.side}>
          <AdminCard title={t('Ubah status', 'Change status')}>
            {transitions.length === 0 ? (
              <p className="admin-field-hint">
                {kind === 'rfq' && request.status === 'ordered'
                  ? t('Permintaan ini sudah menjadi pesanan. Status mengikuti penawaran.', 'This request became an order. The status follows the offer.')
                  : t('Permintaan ini sudah berstatus akhir.', 'This request has a final status.')}
              </p>
            ) : (
              <form className="admin-form" onSubmit={(e) => void submit(e)}>
                <label>
                  <span className="field-label">{t('Status baru', 'New status')}</span>
                  <Select value={status} onChange={(e) => setStatus(e.target.value)}>
                    {transitions.map((s) => (
                      <option key={s} value={s}>
                        {requestStatusLabel(kind, s, lang)}
                      </option>
                    ))}
                  </Select>
                </label>
                {kind === 'sample' && status === 'approved' && (
                  <label>
                    <span className="field-label">{t('Penanggung ongkir', 'Shipping paid by')}</span>
                    <Select value={payer} onChange={(e) => setPayer(e.target.value as ShippingPayer | '')} required>
                      <option value="">{t('Pilih…', 'Select…')}</option>
                      {(Object.keys(SHIPPING_PAYER_LABELS) as ShippingPayer[]).map((key) => (
                        <option key={key} value={key}>
                          {tr(SHIPPING_PAYER_LABELS[key], lang)}
                        </option>
                      ))}
                    </Select>
                    {errors.shippingPayer && <small className="form-error">{errors.shippingPayer}</small>}
                  </label>
                )}
                {kind === 'sample' && status === 'approved' && (
                  <div className={styles.approved}>
                    <p className="admin-field-hint">
                      {t('Jumlah sampel yang dikirim untuk setiap produk. Pemohon melihatnya di email dan halaman permintaan.', 'Sample quantity to send for each product. The requester sees it in the email and on the request page.')}
                    </p>
                    {request.items.map((item, index) => {
                      const row = approved[item.id] || { qty: '', unit: item.unit || '' };
                      const setRow = (patch: Partial<ApprovedRow>) => setApproved((prev) => ({ ...prev, [item.id]: { ...row, ...patch } }));
                      return (
                        <div key={item.id} className={styles.approvedRow}>
                          <strong className={styles.approvedName}>{tr(item.productName, lang)}</strong>
                          {item.quantity != null && (
                            <small className="admin-field-hint">
                              {t('Jumlah diminta (data lama)', 'Requested quantity (old data)')}: {itemQuantityText('rfq', item, lang)}
                            </small>
                          )}
                          <div className={styles.approvedFields}>
                            <label>
                              <span className="field-label">{t('Jumlah disetujui', 'Approved quantity')}</span>
                              <NumberInput min={0.01} step={0.01} value={row.qty} required onChange={(e) => setRow({ qty: e.target.value === '' ? '' : Number(e.target.value) })} />
                              {errors[`items.${index}.approvedQuantity`] && <small className="form-error">{errors[`items.${index}.approvedQuantity`]}</small>}
                            </label>
                            <label>
                              <span className="field-label">{t('Satuan', 'Unit')}</span>
                              <input value={row.unit} onChange={(e) => setRow({ unit: e.target.value })} maxLength={20} placeholder={item.unit || ''} />
                              {errors[`items.${index}.approvedUnit`] && <small className="form-error">{errors[`items.${index}.approvedUnit`]}</small>}
                            </label>
                          </div>
                        </div>
                      );
                    })}
                    {errors.items && <small className="form-error">{errors.items}</small>}
                  </div>
                )}
                {kind === 'sample' && status === 'shipped' && (
                  <>
                    <label>
                      <span className="field-label">{t('Kurir', 'Courier')}</span>
                      <input value={courier} onChange={(e) => setCourier(e.target.value)} required maxLength={80} placeholder="JNE, DHL Express, …" />
                      {errors.courier && <small className="form-error">{errors.courier}</small>}
                    </label>
                    <label>
                      <span className="field-label">{t('Nomor resi', 'Tracking number')}</span>
                      <input value={trackingNumber} onChange={(e) => setTrackingNumber(e.target.value)} required maxLength={80} className="mono" />
                      {errors.trackingNumber && <small className="form-error">{errors.trackingNumber}</small>}
                    </label>
                    <label>
                      <span className="field-label">{t('Tanggal kirim sampel', 'Sample ship date')}</span>
                      <input type="date" value={shippedAt} onChange={(e) => setShippedAt(e.target.value)} max={isoDay(new Date())} />
                    </label>
                  </>
                )}
                <label>
                  <span className="field-label">{noteLabel}</span>
                  <textarea rows={4} value={note} onChange={(e) => setNote(e.target.value)} maxLength={2000} required={status === 'rejected'} />
                  {errors.note && <small className="form-error">{errors.note}</small>}
                </label>
                <label className={styles.filePick}>
                  <span className="field-label">{t('Lampiran (opsional)', 'Attachments (optional)')}</span>
                  {/* native input stays for keyboard/screen readers but is visually replaced: its "Choose Files / No file
                      chosen" text is browser-language English and never reflects the list below */}
                  <input
                    type="file"
                    multiple
                    accept={FILE_ACCEPT}
                    disabled={files.length >= MAX_FILES}
                    className={styles.fileInput}
                    onChange={(e) => {
                      addFiles(e.target.files);
                      e.target.value = '';
                    }}
                  />
                  <span className={`btn btn-line btn-sm ${styles.fileButton}`} aria-hidden="true">
                    <Icon name="paperclip" size={14} /> {t('Pilih berkas', 'Choose files')}
                  </span>
                  <small className={styles.fileHint}>
                    {files.length >= MAX_FILES
                      ? t(`Maksimal ${MAX_FILES} berkas sudah dipilih.`, `${MAX_FILES} files selected (maximum).`)
                      : t(`PDF, JPG, PNG, atau WebP. Maksimal ${MAX_FILES} berkas.`, `PDF, JPG, PNG or WebP. Up to ${MAX_FILES} files.`)}
                  </small>
                  {errors.attachments && <small className="form-error">{errors.attachments}</small>}
                  {Object.entries(errors)
                    .filter(([key, msg]) => key.startsWith('attachments.') && msg)
                    .map(([key, msg]) => (
                      <small key={key} className="form-error">
                        {msg}
                      </small>
                    ))}
                </label>
                {files.length > 0 && (
                  <ul className={styles.files}>
                    {files.map((file, index) => (
                      <li key={`${file.name}-${index}`}>
                        <Icon name="paperclip" size={14} />
                        <span className={styles.fileName}>{file.name}</span>
                        <small>{formatMb(file.size)}</small>
                        <button type="button" className="link" onClick={() => setFiles((prev) => prev.filter((_, i) => i !== index))}>
                          {t('Hapus', 'Remove')}
                        </button>
                      </li>
                    ))}
                  </ul>
                )}
                <p className="admin-field-hint">
                  {t(
                    'Pemohon menerima email berisi status baru, catatan ini, dan nama lampiran. Lampiran dibuka lewat halaman permintaan.',
                    'The requester receives an email with the new status, this note and the attachment names. Attachments open from the request page.',
                  )}
                </p>
                {error && <p className="form-error" role="alert">{error}</p>}
                <div className="admin-modal-actions">
                  <button type="submit" className="btn btn-solid btn-sm" disabled={busy}>
                    {busy ? t('Menyimpan…', 'Saving…') : t('Simpan status', 'Save status')}
                  </button>
                </div>
              </form>
            )}
          </AdminCard>
        </div>
      </div>
    </div>
  );
}
