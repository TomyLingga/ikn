'use client';

import Image from 'next/image';
import Icon from '@/components/Icon';
import { useLang } from '@/components/LanguageProvider';
import { tr, type SiteData } from '@/lib/cms';
import { deliveryAddress, isPickupOrder, isPortAddress, isPortOrder, joinNames, orderPickupPoints, pickupPointName } from '@/lib/commerce';
import { formatMoney, isUsd } from '@/lib/format';
import { terbilangRupiah } from '@/lib/terbilang';
import type { CommerceConfig, Order, OrderPallet } from '@/lib/types';
import { documentProfile, longDateId, shortDateId } from './documentProfile';
import { useOrderForPrint } from './useOrderForPrint';
import styles from './InvoiceDocument.module.css';

interface InvoiceDocumentProps {
  number: string;
  site: SiteData;
  config: CommerceConfig | null;
  /** Order yang sudah dimuat pemanggil (pemilih dokumen InvoicePrint); tanpa ini komponen memuat sendiri. */
  order?: Order | null;
}

const kgText = (value: number) => `${value.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 3 })} kg`;

/**
 * Cetakan invoice rupiah mengikuti contoh klien (doc/Invoice, ASUMSI A-113). Format dari kategori order
 * (`order.invoiceProfile.style`):
 * - `sp` (Invoice Barang Karet Lokal): "Kepada Yth :", kalimat "Berhutang kepada", tabel JUMLAH BARANG / URAIAN / HARGA
 *   SATUAN / JUMLAH HARGA, rujukan "Sesuai SP No. … Tgl. …", blok Pembayaran (rekening yang dipakai) di URAIAN,
 *   Jumlah / PPN / TOTAL, Terbilang, tembusan, tanda tangan, kaki halaman AKHLAK + alamat (gambar kategori/situs).
 * - `contract` (Invoice Resiprene Lokal): "Kepada Yth ; Pimpinan", rujukan "Sesuai Kontrak No. … Tanggal …", kolom
 *   HARGA / Kg, baris per palet (No. palet, batch, jumlah sak; berat × harga) bila rincian palet diisi dan order satu
 *   produk, total berat di kolom JUMLAH BARANG, blok "Direksi," tanpa teks rekening; kop beralamat, tanpa kaki halaman.
 * Order USD dicetak ExportInvoiceDocument/ProformaDocument lewat InvoicePrint.
 */
export default function InvoiceDocument({ number, site, config, order: preloaded }: InvoiceDocumentProps) {
  const { lang } = useLang();
  const t = (id: string, en: string) => (lang === 'en' ? en : id);
  const { order, error } = useOrderForPrint(number, preloaded);

  const office = site.contact?.locations?.[0];
  const officePhones = (office?.phones || []).map((p) => p.number).filter(Boolean);
  const officeEmail = site.contact?.emails?.[0]?.address || '';
  const companyTitle = (site.settings.company?.name || 'PT Industri Karet Nusantara').replace(/^PT\.?\s+/i, 'PT. ');
  const companyName = companyTitle.toUpperCase();
  const invoice = config?.invoice;

  if (error) {
    return (
      <div className={styles.state}>
        <p>{error}</p>
      </div>
    );
  }
  if (!order) {
    return (
      <div className={styles.state}>
        <p>{t('Menyiapkan invoice…', 'Preparing the invoice…')}</p>
      </div>
    );
  }

  const profile = documentProfile(order, site, config);
  const contract = profile.style === 'contract';
  const paidPayment = order.payments.find((p) => p.status === 'paid') || order.activePayment || order.payment || null;
  const bank = paidPayment?.bankAccount || null;
  // Order Loco (ASUMSI A-85): snapshot alamat = titik ambil, bukan alamat customer; baris pengiriman memakai nama term.
  const pickup = isPickupOrder(order);
  const pickupPoints = orderPickupPoints(order);
  const pickupNames = joinNames(pickupPoints.map((point) => pickupPointName(point, 'id')), 'id');
  const pickupText = pickupPoints.length === 1 && pickupPoints[0]?.address ? `${pickupNames || 'pabrik'} (${pickupPoints[0]?.address})` : pickupNames;
  const port = isPortOrder(order);
  const portAddress = isPortAddress(order.shippingAddress) ? order.shippingAddress : null;
  const usd = isUsd(order.currency);
  const symbol = usd ? 'USD' : 'Rp.';
  // Angka tanpa kode mata uang (kolom kiri sudah memuat simbolnya).
  const money = (value: number | null | undefined) => formatMoney(value, order.currency).replace(/^(Rp|USD|IDR)\s?/, '');
  const address = deliveryAddress(order.shippingAddress);
  const region = address ? [address.region?.village, address.region?.district, address.region?.regency, address.region?.province].filter(Boolean).join(', ') : '';
  const issuedAt = order.paidAt || order.date;
  const city = (site.settings.company?.location || 'Medan').split(',')[0] || 'Medan';
  const invoiceNumber = order.invoiceNumber || '—';
  // Format barang karet memisahkan nomor urut seperti dokumen klien: PMS/X/INV/RA/  077  / IV / 2026.
  const numberParts = contract ? null : invoiceNumber.match(/^(.*\/)(\d+)\/([IVX]+)\/(\d{4})$/);
  const taxLabel = order.priceIncludesTax === false ? `PPN ${order.taxRate ?? ''}%` : `PPN ${order.taxRate ?? ''}% (termasuk)`;
  // "Jumlah" = total sebelum PPN (PPN ditambahkan di baris berikutnya seperti format klien; bila harga sudah termasuk PPN, PPN hanya informasi).
  const beforeTax = order.priceIncludesTax === false ? order.grandTotal - order.taxTotal : order.grandTotal;
  const notPaid = !order.paidAt;
  const cancelled = order.status === 'cancelled' || order.status === 'expired';

  // Rujukan pesanan: nomor PO/SP/kontrak pembeli (A-113), atau nomor pesanan bila pembeli tidak mengisinya.
  const reference = order.poNumber
    ? contract
      ? { lead: `Sesuai Kontrak No. ${order.poNumber}`, date: order.poDate ? `Tanggal ${longDateId(order.poDate)}` : '' }
      : { lead: `Sesuai SP No. ${order.poNumber}${order.poDate ? ` Tgl. ${shortDateId(order.poDate)}` : ''}`, date: '' }
    : contract
      ? { lead: `Sesuai Pesanan No. ${order.number}`, date: `Tanggal ${longDateId(order.date)}` }
      : { lead: `Sesuai Pesanan No. ${order.number} Tgl. ${shortDateId(order.date)}`, date: '' };

  // Baris palet (format kontrak, satu produk): berat × harga per satuan, seperti invoice Resiprene klien.
  const pallets: OrderPallet[] = order.shipmentDetails?.pallets || [];
  const singleItem = order.items.length === 1 ? order.items[0] : null;
  const palletBags = pallets.reduce((sum, row) => sum + (row.bags || 0), 0);
  const palletKg = pallets.reduce((sum, row) => sum + (row.netWeightKg || 0), 0);
  // Nominal per palet hanya bila satuan kg dan berat palet = qty pesanan; selain itu jumlah baris tidak cocok dengan total.
  const palletMode = contract && pallets.length > 0 && !!singleItem
    && (singleItem.unit || '').trim().toLowerCase() === 'kg' && Math.abs(palletKg - singleItem.qty) < 0.001;
  const unitLabel = (singleItem?.unit || order.items[0]?.unit || '').trim();
  const priceHeader = contract ? `HARGA / ${unitLabel ? unitLabel.charAt(0).toUpperCase() + unitLabel.slice(1) : 'Satuan'}` : null;
  const totalQtyText = contract
    ? palletMode && palletKg > 0
      ? kgText(palletKg)
      : order.items.every((item) => (item.unit || '').toLowerCase() === 'kg')
        ? kgText(order.items.reduce((sum, item) => sum + item.qty, 0))
        : ''
    : '';
  const ccList = (invoice?.cc || '')
    .split(/[,;]/)
    .map((c) => c.trim())
    .filter(Boolean);

  const extraRows = (
    <>
      {order.discountTotal > 0 && (
        <tr className={styles.itemRow}>
          <td />
          <td>Diskon{order.voucherCode ? ` (${order.voucherCode})` : ''}</td>
          <td />
          <td className={styles.money}>
            <span>{symbol}</span>
            <span>−{money(order.discountTotal)}</span>
          </td>
        </tr>
      )}
      {order.shippingTotal > 0 && (
        <tr className={styles.itemRow}>
          <td />
          <td>Ongkos kirim{order.shippingMethod ? ` · ${tr(order.shippingMethod.label, 'id')}` : ''}</td>
          <td />
          <td className={styles.money}>
            <span>{symbol}</span>
            <span>{money(order.shippingTotal)}</span>
          </td>
        </tr>
      )}
      {(order.fees || []).map((fee) => (
        <tr key={fee.id} className={styles.itemRow}>
          <td />
          <td>{tr(fee.name, 'id')}</td>
          <td />
          <td className={styles.money}>
            <span>{symbol}</span>
            <span>{money(fee.amount)}</span>
          </td>
        </tr>
      ))}
      {order.uniqueCode > 0 && (
        <tr className={styles.itemRow}>
          <td />
          <td>Kode unik transfer</td>
          <td />
          <td className={styles.money}>
            <span>{symbol}</span>
            <span>{order.uniqueCode.toLocaleString('id-ID')}</span>
          </td>
        </tr>
      )}
    </>
  );

  return (
    <div className={styles.sheetWrap}>
      <div className={`${styles.toolbar} no-print`}>
        <button type="button" className={styles.printBtn} onClick={() => window.print()}>
          <Icon name="arrowDown" size={16} /> {t('Cetak / simpan PDF', 'Print / save PDF')}
        </button>
        <span>{t('Pastikan ukuran kertas A4, potret.', 'Use A4 paper, portrait.')}</span>
      </div>

      <article className={`${styles.sheet} ${profile.showFooter ? '' : styles.noFoot} ${contract ? styles.contract : ''}`}>
        {profile.headerImage ? (
          // eslint-disable-next-line @next/next/no-img-element
          <img src={profile.headerImage} alt={companyName} className={styles.headImage} />
        ) : (
          <>
            <header className={styles.head}>
              <div className={styles.headLeft}>
                <Image src="/img/rubin-logo.png" alt="" width={74} height={74} priority />
                <div>
                  <h1>{companyName}</h1>
                  <p>(NUSANTARA RUBBER INDUSTRY)</p>
                </div>
              </div>
              <div className={styles.headRight}>
                <strong>{site.settings.company?.parent || 'PTPN III (Persero)'}</strong>
                <span>{tr(site.settings.site?.subsidiary_note, 'id') || 'Anak Perusahaan PTPN III (Persero)'}</span>
              </div>
            </header>
            <div className={styles.rule} />
          </>
        )}

        <p className={styles.dateline}>
          {city}, {longDateId(issuedAt)}
        </p>

        <div className={styles.titleBlock}>
          <h2>I N V O I C E</h2>
          <p className={styles.number}>
            {numberParts ? (
              <>
                NO. {numberParts[1]}
                <b>{numberParts[2]}</b> / {numberParts[3]} / {numberParts[4]}
              </>
            ) : (
              <b className={styles.numberPlain}>No. {invoiceNumber}</b>
            )}
          </p>
          {cancelled ? (
            <p className={styles.proforma}>{order.status === 'expired' ? 'Kedaluwarsa, tidak berlaku' : 'Dibatalkan, tidak berlaku'}</p>
          ) : (
            notPaid && <p className={styles.proforma}>Belum dibayar, pro forma</p>
          )}
        </div>

        <div className={`${styles.parties} ${styles.partiesSingle}`}>
          <div className={styles.toBlock}>
            <span>{contract ? 'Kepada Yth ;' : 'Kepada Yth :'}</span>
            {contract && <span>Pimpinan</span>}
            <strong>{portAddress?.companyName || order.customer.company || order.customer.name}</strong>
            {order.customer.companyAddress ? (
              <p>{order.customer.companyAddress}</p>
            ) : (
              address?.addressLine && (
                <p>
                  {address.addressLine}
                  {region ? `, ${region}` : ''}
                  {address.postalCode ? ` ${address.postalCode}` : ''}
                </p>
              )
            )}
          </div>
          {!contract && (
            <p className={styles.intro}>
              Berhutang kepada {companyName.replace('PT. ', 'PT.')}
              <br />
              dengan rincian sebagai berikut:
            </p>
          )}
        </div>

        <table className={styles.table}>
          <thead>
            <tr>
              <th className={styles.colQty}>
                JUMLAH
                {contract ? ' ' : <br />}
                BARANG
              </th>
              <th className={styles.colDesc}>U R A I A N</th>
              <th className={styles.colPrice}>
                {priceHeader ?? (
                  <>
                    HARGA
                    <br />
                    SATUAN
                  </>
                )}
              </th>
              <th className={styles.colTotal}>
                JUMLAH
                {contract ? ' ' : <br />}
                HARGA
              </th>
            </tr>
          </thead>
          <tbody>
            <tr className={`${styles.refRow} ${contract ? styles.refPlain : ''}`}>
              <td />
              <td>
                {contract ? <span>{reference.lead}</span> : <u>{reference.lead}</u>}
                {reference.date && (
                  <>
                    <br />
                    {reference.date}
                  </>
                )}
                {palletMode && singleItem && (
                  <>
                    <br />
                    {pallets.length} Pallet{palletBags > 0 ? ` = ${palletBags.toLocaleString('id-ID')} bags` : ''} {tr(singleItem.name, 'id')}
                  </>
                )}
                {(order.shippingMethod || order.deliveryTerm) && (
                  <span className={styles.refNote}>
                    Pengiriman: {tr(order.deliveryTerm?.name ?? order.shippingMethod?.label, 'id') || tr(order.shippingMethod?.label, 'id')}
                    {pickup
                      ? ` · Ambil di ${pickupText || 'pabrik'}`
                      : port
                        ? ` · Pelabuhan muat ${portAddress?.loadingPort || order.deliveryTerm?.loadingPort || '-'}`
                        : `${order.courier ? ` · ${order.courier}` : ''}${order.trackingNumber ? ` · Resi ${order.trackingNumber}` : ''}`}
                    {order.paymentTerm && <> · Syarat pembayaran: {tr(order.paymentTerm.name, 'id')}</>}
                  </span>
                )}
              </td>
              <td />
              <td />
            </tr>
            {palletMode && singleItem ? (
              <>
                <tr className={styles.palletHead}>
                  <td />
                  <td>
                    <span className={styles.palletGrid}>
                      <u>Pallet No.</u>
                      <u>Batch No.</u>
                      <u>Bags Total</u>
                    </span>
                  </td>
                  <td />
                  <td />
                </tr>
                {pallets.map((row, index) => (
                  <tr key={`${row.palletNo}-${row.batchNo}-${index}`} className={styles.itemRow}>
                    <td className={styles.qty}>{row.netWeightKg != null ? kgText(row.netWeightKg) : ''}</td>
                    <td>
                      <span className={styles.palletGrid}>
                        <span>{row.palletNo || ''}</span>
                        <span>{row.batchNo || ''}</span>
                        <span>{row.bags ?? ''}</span>
                      </span>
                    </td>
                    <td className={styles.money}>
                      <span>{symbol}</span>
                      <span>{money(singleItem.unitPrice)}</span>
                    </td>
                    <td className={styles.money}>
                      {row.netWeightKg != null && (
                        <>
                          <span>{symbol}</span>
                          <span>{money(Math.round(row.netWeightKg * singleItem.unitPrice))}</span>
                        </>
                      )}
                    </td>
                  </tr>
                ))}
              </>
            ) : (
              order.items.map((item) => (
                <tr key={item.id ?? item.productSlug} className={styles.itemRow}>
                  <td className={styles.qty}>
                    {contract && (item.unit || '').toLowerCase() === 'kg' ? (
                      kgText(item.qty)
                    ) : (
                      <>
                        {item.qty.toLocaleString('id-ID')} <small>{(item.unit || '').toUpperCase()}</small>
                      </>
                    )}
                  </td>
                  <td>
                    {tr(item.name, 'id')}
                    {item.code ? <small> ({item.code})</small> : null}
                  </td>
                  <td className={styles.money}>
                    <span>{symbol}</span>
                    <span>{money(item.unitPrice)}</span>
                  </td>
                  <td className={styles.money}>
                    <span>{symbol}</span>
                    <span>{money(item.lineTotal)}</span>
                  </td>
                </tr>
              ))
            )}
            {extraRows}
            <tr className={styles.spacer}>
              <td />
              <td />
              <td />
              <td />
            </tr>
            {contract ? (
              <>
                <tr className={styles.payRow}>
                  <td className={styles.noTop} />
                  <td rowSpan={4} className={styles.noTop} />
                  <td className={styles.sumLabel}>Jumlah</td>
                  <td className={styles.money}>
                    <span>{symbol}</span>
                    <span>{money(beforeTax)}</span>
                  </td>
                </tr>
                <tr className={styles.payRow}>
                  <td className={styles.qtyTotal}>{totalQtyText}</td>
                  <td className={styles.sumLabel}>{taxLabel}</td>
                  <td className={styles.money}>
                    <span>{symbol}</span>
                    <span>{money(order.taxTotal)}</span>
                  </td>
                </tr>
                <tr className={`${styles.payRow} ${styles.totalRow}`}>
                  <td className={styles.noTop} rowSpan={2} />
                  <td className={styles.sumLabel}>TOTAL</td>
                  <td className={styles.money}>
                    <span>{symbol}</span>
                    <span>{money(order.grandTotal)}</span>
                  </td>
                </tr>
                <tr className={styles.payRow}>
                  <td colSpan={2} className={styles.words}>
                    Terbilang :{usd ? `USD ${money(order.grandTotal)}` : `${terbilangRupiah(order.grandTotal)}.`}
                  </td>
                </tr>
              </>
            ) : (
              <>
                <tr className={styles.payRow}>
                  <td rowSpan={4} colSpan={2} className={styles.payCell}>
                    <u>Pembayaran</u>
                    <br />
                    {bank ? (
                      <>
                        Pembayaran di transfer ke rekening {companyTitle} pada {bank.bankName} AC No. {bank.accountNumber}
                        {bank.swiftCode ? `, SWIFT ${bank.swiftCode}` : ''}
                      </>
                    ) : (
                      <>Pembayaran melalui {paidPayment ? tr(paidPayment.methodName, 'id') || paidPayment.method : 'metode yang dipilih saat checkout'}.</>
                    )}
                    {order.paidAt && (
                      <>
                        <br />
                        <em>{cancelled ? `Dibayar ${longDateId(order.paidAt)}, pesanan dibatalkan` : `Lunas ${longDateId(order.paidAt)}`}</em>
                      </>
                    )}
                  </td>
                  <td className={styles.sumLabel}>Jumlah</td>
                  <td className={styles.money}>
                    <span>{symbol}</span>
                    <span>{money(beforeTax)}</span>
                  </td>
                </tr>
                <tr className={styles.payRow}>
                  <td className={styles.sumLabel}>{taxLabel}</td>
                  <td className={styles.money}>
                    <span>{symbol}</span>
                    <span>{money(order.taxTotal)}</span>
                  </td>
                </tr>
                <tr className={`${styles.payRow} ${styles.totalRow}`}>
                  <td className={styles.sumLabel}>TOTAL</td>
                  <td className={styles.money}>
                    <span>{symbol}</span>
                    <span>{money(order.grandTotal)}</span>
                  </td>
                </tr>
                <tr className={styles.payRow}>
                  <td colSpan={2} className={styles.words}>
                    Terbilang :<br />
                    <em>{usd ? `USD ${money(order.grandTotal)}` : terbilangRupiah(order.grandTotal)}</em>
                  </td>
                </tr>
              </>
            )}
          </tbody>
        </table>

        <div className={styles.foot}>
          <div className={styles.cc}>
            {ccList.map((c, i) => (
              <span key={c}>
                {i === 0 ? (contract ? 'cc:' : 'cc. :') : ''}
                {i === 0 ? ' ' : ''}
                {c}
              </span>
            ))}
          </div>
          <div className={styles.sign}>
            <strong>{companyName}</strong>
            {contract && <strong>Direksi,</strong>}
            <span className={styles.signSpace} />
            {profile.signerName && <u>{profile.signerName}</u>}
            {profile.signerTitle && (contract ? <strong>{profile.signerTitle}</strong> : <small>{profile.signerTitle}</small>)}
          </div>
        </div>

        {profile.showFooter &&
          (profile.footerImage ? (
            <footer className={`${styles.pageFoot} ${styles.pageFootImage}`}>
              {/* eslint-disable-next-line @next/next/no-img-element */}
              <img src={profile.footerImage} alt="" />
            </footer>
          ) : (
            <footer className={styles.pageFoot}>
              <span className={styles.values}>– Amanah, Kompeten, Harmonis, Loyal, Adaptif, Kolaboratif</span>
              <div className={styles.office}>
                <strong>Head Office :</strong>
                <span>{office?.address || 'Jl. Medan – Tg. Morawa Km. 9,5 Medan 20148'}</span>
                {officePhones.length > 0 && <span>Telp. {officePhones.join(' – ')}</span>}
                {officeEmail && <span>Email : {officeEmail}</span>}
              </div>
            </footer>
          ))}
      </article>
    </div>
  );
}
