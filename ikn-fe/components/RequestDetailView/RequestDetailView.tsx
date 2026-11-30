'use client';

// Tampilan detail permintaan RFQ/sampel untuk pemohon (halaman lacak publik dan portal) dan bagian isi detail admin:
// status, rincian kirim sampel, riwayat status, produk, data perusahaan/PIC, alamat, catatan, lampiran.
import type { ReactNode } from 'react';
import { FileLink } from '@/components/FileViewer';
import Icon from '@/components/Icon';
import StatusBadge from '@/components/StatusBadge';
import { useLang } from '@/components/LanguageProvider';
import { tr, type I18n } from '@/lib/cms';
import { countryName, useCountries } from '@/lib/countries';
import { formatDate, formatDateTime } from '@/lib/format';
import {
  REQUEST_KIND_LABELS,
  SHIPPING_PAYER_LABELS,
  addressText,
  formatQuantity,
  itemQuantityText,
  requestStatusLabel,
  requestStatusTone,
  type RequestDetail,
  type RequestHistoryEntry,
} from '@/lib/requests';
import styles from './RequestDetailView.module.css';

export interface RequestDetailViewProps {
  request: RequestDetail;
  /** Admin: nama admin di riwayat, data akun, sumber. */
  forAdmin?: boolean;
  /** Panel tambahan di samping kepala (mis. aksi status admin). */
  aside?: ReactNode;
  /** Blok penawaran harga RFQ (ASUMSI A-106) tepat di bawah kepala: RfqOfferPanel (pemohon) atau AdminRfqOffers. */
  offerSlot?: ReactNode;
}

export default function RequestDetailView({ request, forAdmin = false, aside, offerSlot }: RequestDetailViewProps) {
  const { lang } = useLang();
  const t = (id: string, en: string) => (lang === 'en' ? en : id);
  const { countries } = useCountries();
  const country = (code: string | null | undefined) => countryName(code, lang, countries);
  const kindLabel = tr(REQUEST_KIND_LABELS[request.kind], lang);
  const isSample = request.kind === 'sample';

  const actorText = (row: RequestHistoryEntry) => {
    if (row.actorType === 'admin') return forAdmin && row.actorName ? row.actorName : t('Tim PT IKN', 'PT IKN team');
    if (row.actorType === 'system') return t('Sistem', 'System');
    return row.actorName || t('Pemohon', 'Requester');
  };

  const metaText = (row: RequestHistoryEntry): string | null => {
    const meta = row.meta || {};
    const parts: string[] = [];
    if (typeof meta.shippingPayer === 'string' && (meta.shippingPayer === 'ikn' || meta.shippingPayer === 'customer')) {
      parts.push(tr(SHIPPING_PAYER_LABELS[meta.shippingPayer], lang));
    }
    if (typeof meta.courier === 'string') parts.push(`${t('Kurir', 'Courier')}: ${meta.courier}`);
    if (typeof meta.trackingNumber === 'string') parts.push(`${t('Resi', 'Tracking no.')}: ${meta.trackingNumber}`);
    return parts.length ? parts.join(' · ') : null;
  };

  // Jumlah sampel yang disetujui pada langkah ini (meta.approvedItems, ASUMSI A-112).
  const approvedText = (row: RequestHistoryEntry): string | null => {
    const rows = Array.isArray(row.meta?.approvedItems) ? (row.meta?.approvedItems as { productName?: unknown; quantity?: unknown; unit?: unknown }[]) : [];
    const parts = rows
      .filter((r) => typeof r.quantity === 'number')
      .map((r) => `${tr((r.productName ?? '') as I18n | string, lang)} ${formatQuantity(r.quantity as number, lang)} ${typeof r.unit === 'string' ? r.unit : ''}`.trim());
    return parts.length ? `${t('Jumlah disetujui', 'Approved quantity')}: ${parts.join(', ')}` : null;
  };

  return (
    <div className={styles.wrap}>
      <header className={styles.head}>
        <div>
          <span className={styles.kind}>{kindLabel}</span>
          <h2 className={styles.number}>{request.number}</h2>
          <p className={styles.sub}>
            {t('Dikirim', 'Sent')} {formatDateTime(request.createdAt, lang)}
          </p>
        </div>
        <div className={styles.headSide}>
          <StatusBadge label={requestStatusLabel(request.kind, request.status, lang)} tone={requestStatusTone(request.status)} />
          {aside}
        </div>
      </header>

      {offerSlot}

      {isSample && (request.shippingPayer || request.trackingNumber || request.decisionNote) && (
        <section className={styles.card}>
          <h3 className={styles.cardTitle}>{t('Pengiriman sampel', 'Sample shipment')}</h3>
          <dl className={styles.dl}>
            {request.shippingPayer && (
              <div>
                <dt>{t('Ongkos kirim', 'Shipping cost')}</dt>
                <dd>{tr(SHIPPING_PAYER_LABELS[request.shippingPayer], lang)}</dd>
              </div>
            )}
            {request.courier && (
              <div>
                <dt>{t('Kurir', 'Courier')}</dt>
                <dd>{request.courier}</dd>
              </div>
            )}
            {request.trackingNumber && (
              <div>
                <dt>{t('Nomor resi', 'Tracking number')}</dt>
                <dd className="mono">{request.trackingNumber}</dd>
              </div>
            )}
            {request.shippedAt && (
              <div>
                <dt>{t('Tanggal kirim', 'Ship date')}</dt>
                <dd>{formatDate(request.shippedAt, lang)}</dd>
              </div>
            )}
            {request.deliveredAt && (
              <div>
                <dt>{t('Diterima', 'Delivered')}</dt>
                <dd>{formatDate(request.deliveredAt, lang)}</dd>
              </div>
            )}
            {request.decisionNote && (
              <div className={styles.full}>
                <dt>{request.status === 'rejected' ? t('Alasan', 'Reason') : t('Catatan tim kami', 'Note from our team')}</dt>
                <dd>{request.decisionNote}</dd>
              </div>
            )}
          </dl>
          {request.shippingPayer === 'customer' && !forAdmin && (
            <p className={styles.hint}>
              {t('Ongkos kirim dibayar di luar situs ini. Tim kami akan menghubungi PIC untuk pembayarannya.', 'Shipping is paid outside this site. Our team will contact the PIC about the payment.')}
            </p>
          )}
        </section>
      )}

      <section className={styles.card}>
        <h3 className={styles.cardTitle}>{t('Riwayat status', 'Status history')}</h3>
        <ol className={styles.timeline}>
          {request.history.map((row) => (
            <li key={row.id}>
              <span className={styles.dot} aria-hidden="true" />
              <div>
                <strong>{requestStatusLabel(request.kind, row.toStatus, lang)}</strong>
                <small className={styles.when}>
                  {formatDateTime(row.createdAt, lang)} · {actorText(row)}
                </small>
                {metaText(row) && <p className={styles.meta}>{metaText(row)}</p>}
                {approvedText(row) && <p className={styles.meta}>{approvedText(row)}</p>}
                {row.note && <p className={styles.note}>{row.note}</p>}
                {row.attachments && row.attachments.length > 0 && (
                  <ul className={styles.files}>
                    {row.attachments.map((file) => (
                      <li key={file.id}>
                        <FileLink file={{ url: file.url, name: file.originalName, mime: file.mime }} className={styles.attachment}>
                          <Icon name="paperclip" size={14} /> {file.originalName}
                        </FileLink>
                      </li>
                    ))}
                  </ul>
                )}
              </div>
            </li>
          ))}
        </ol>
      </section>

      <section className={styles.card}>
        <h3 className={styles.cardTitle}>{isSample ? t('Sampel', 'Samples') : t('Produk', 'Products')}</h3>
        <table className={styles.items}>
          <thead>
            <tr>
              <th>{t('Produk', 'Product')}</th>
              <th className={styles.num}>{isSample ? t('Jumlah disetujui', 'Approved quantity') : t('Jumlah', 'Quantity')}</th>
              <th>{t('Catatan', 'Note')}</th>
            </tr>
          </thead>
          <tbody>
            {request.items.map((item) => (
              <tr key={item.id}>
                <td data-label={t('Produk', 'Product')}>{tr(item.productName, lang)}</td>
                <td data-label={isSample ? t('Jumlah disetujui', 'Approved quantity') : t('Jumlah', 'Quantity')} className={styles.num}>
                  {itemQuantityText(request.kind, item, lang)}
                </td>
                <td data-label={t('Catatan', 'Note')}>{item.specNote || '—'}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </section>

      <section className={styles.grid}>
        <div className={styles.card}>
          <h3 className={styles.cardTitle}>{t('Perusahaan', 'Company')}</h3>
          <dl className={styles.dl}>
            <div className={styles.full}>
              <dt>{t('Nama perusahaan', 'Company name')}</dt>
              <dd>{request.companyName}</dd>
            </div>
            <div className={styles.full}>
              <dt>{t('Jenis usaha', 'Type of business')}</dt>
              <dd>{tr(request.businessTypeLabel, lang)}</dd>
            </div>
            <div className={styles.full}>
              <dt>{t('Alamat perusahaan', 'Company address')}</dt>
              <dd>{addressText(request.companyAddress, country(request.companyAddress.countryCode))}</dd>
            </div>
          </dl>
        </div>
        <div className={styles.card}>
          <h3 className={styles.cardTitle}>PIC</h3>
          <dl className={styles.dl}>
            <div className={styles.full}>
              <dt>{t('Nama', 'Name')}</dt>
              <dd>{request.picName}</dd>
            </div>
            <div className={styles.full}>
              <dt>{t('HP / WhatsApp', 'Mobile / WhatsApp')}</dt>
              <dd>{forAdmin ? <a href={`https://wa.me/${request.picPhone.replace(/\D/g, '')}`} target="_blank" rel="noopener noreferrer">{request.picPhone}</a> : request.picPhone}</dd>
            </div>
            <div className={styles.full}>
              <dt>Email</dt>
              <dd>{forAdmin ? <a href={`mailto:${request.picEmail}`}>{request.picEmail}</a> : request.picEmail}</dd>
            </div>
          </dl>
        </div>
      </section>

      {isSample && request.shippingAddress && (
        <section className={styles.card}>
          <h3 className={styles.cardTitle}>{t('Alamat kirim sampel', 'Sample shipping address')}</h3>
          <p>
            {request.shippingSameAsCompany && <small className={styles.hint}>{t('Sama dengan alamat perusahaan. ', 'Same as company address. ')}</small>}
            {addressText(request.shippingAddress, country(request.shippingAddress.countryCode))}
          </p>
          {request.shippingAddress.lat != null && request.shippingAddress.lng != null && (
            <a
              className={styles.mapLink}
              href={`https://www.openstreetmap.org/?mlat=${request.shippingAddress.lat}&mlon=${request.shippingAddress.lng}#map=16/${request.shippingAddress.lat}/${request.shippingAddress.lng}`}
              target="_blank"
              rel="noopener noreferrer"
            >
              <Icon name="pin" size={14} /> {request.shippingAddress.lat}, {request.shippingAddress.lng}
            </a>
          )}
        </section>
      )}

      {(request.remark || request.attachment) && (
        <section className={styles.card}>
          <h3 className={styles.cardTitle}>{t('Catatan pemohon', 'Requester remark')}</h3>
          {request.remark && <p className={styles.remark}>{request.remark}</p>}
          {request.attachment && (
            <FileLink file={{ url: request.attachment.url, name: request.attachment.originalName, mime: request.attachment.mime }} className={styles.attachment}>
              <Icon name="paperclip" size={15} /> {request.attachment.originalName}
            </FileLink>
          )}
        </section>
      )}

      {forAdmin && (
        <section className={styles.card}>
          <h3 className={styles.cardTitle}>{t('Info lain', 'Other info')}</h3>
          <dl className={styles.dl}>
            <div>
              <dt>{t('Akun customer', 'Customer account')}</dt>
              <dd>{request.user ? `${request.user.name} (${request.user.email})` : t('Tamu (belum tertaut akun)', 'Guest (not linked to an account)')}</dd>
            </div>
            <div>
              <dt>{t('Bahasa email', 'Email language')}</dt>
              <dd>{(request.locale || 'id').toUpperCase()}</dd>
            </div>
          </dl>
        </section>
      )}
    </div>
  );
}
