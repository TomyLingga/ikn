'use client';

import { Fragment } from 'react';
import Image from 'next/image';
import Icon from '@/components/Icon';
import { useLang } from '@/components/LanguageProvider';
import { documentProfile, monthYearEn, shortDateEn } from '@/components/InvoiceDocument/documentProfile';
import { useOrderForPrint } from '@/components/InvoiceDocument/useOrderForPrint';
import sheet from '@/components/InvoiceDocument/InvoiceDocument.module.css';
import { usdWords } from '@/lib/amount-words';
import { tr, type SiteData } from '@/lib/cms';
import { isPortAddress } from '@/lib/commerce';
import { countryName, useCountries } from '@/lib/countries';
import { formatMoney } from '@/lib/format';
import type { CommerceConfig, Order } from '@/lib/types';
import styles from './ExportDocument.module.css';

export type ExportDocumentKind = 'proforma' | 'commercial';

export interface ExportDocumentBaseProps {
  number: string;
  site: SiteData;
  config: CommerceConfig | null;
  /** Order yang sudah dimuat pemanggil (pemilih dokumen InvoicePrint); tanpa ini komponen memuat sendiri. */
  order?: Order | null;
}

export interface ExportDocumentProps extends ExportDocumentBaseProps {
  kind: ExportDocumentKind;
}

const upper = (value: string | null | undefined) => (value || '').toUpperCase();

/** "1000 KGS" seperti dokumen klien; satuan lain apa adanya (PCS, SET). */
/** Nomor dokumen panjang hanya boleh patah sesudah "/" (bukan di tengah angka). */
const breakAtSlash = (value: string) =>
  value.split('/').map((part, index, parts) => (
    <Fragment key={index}>
      {part}
      {index < parts.length - 1 && (<>/<wbr /></>)}
    </Fragment>
  ));
const unitPlural = (unit: string | null | undefined) => ((unit || '').toLowerCase() === 'kg' ? 'KGS' : upper(unit));

/** "BELAWAN, INDONESIA": pelabuhan muat selalu di Indonesia (pabrik IKN). */
function loadingPortText(port: string): string {
  if (!port) return '';
  return /indonesia/i.test(port) ? upper(port) : `${upper(port)}, INDONESIA`;
}

/**
 * Dokumen ekspor berbahasa Inggris mengikuti contoh klien (doc/Invoice: Invoice Resiprene Ekspor, Proforma Invoice
 * Ekspor; ASUMSI A-88, A-113). Satu tabel berbingkai: blok pembeli + nomor/PO/tanggal, kapal + tanggal berlayar,
 * pelabuhan muat + tujuan, L/C, lalu MARKS & NOS | DESCRIPTION | UNIT PRICE | AMOUNT dengan rincian FOB / baris ongkos
 * kapal dan asuransi (penawaran ongkir CIF) / CIF {pelabuhan}, jumlah dalam kata, dan "YOURS FAITHFULLY".
 * - `commercial`: "I N V O I C E" bernomor order.invoiceNumber, PO, "As Per Proforma Invoice No.", marks + kontainer +
 *   segel + tabel palet (rincian palet, A-113), HS code, "FREIGHT PREPAID" untuk CIF; rekening hanya bila belum lunas.
 * - `proforma`: "P R O F O R M A  I N V O I C E" bernomor proforma (tetap + Rev.N), Notes dari data yang ada (syarat bayar
 *   + rekening, biaya bank, bulan muat, HS code, masa berlaku, catatan admin), blok bank, nama pembeli di kiri bawah.
 * Nilai yang tidak ada di order/pengaturan dibiarkan kosong, tidak dikarang. Kop/kaki/penanda tangan dari kategori order.
 */
export default function ExportDocument({ number, site, config, order: preloaded, kind }: ExportDocumentProps) {
  const { lang } = useLang();
  const t = (id: string, en: string) => (lang === 'en' ? en : id);
  const { order, error } = useOrderForPrint(number, preloaded);
  const { countries } = useCountries();

  const office = site.contact?.locations?.[0];
  const officePhones = (office?.phones || []).map((p) => p.number).filter(Boolean);
  const officeEmail = site.contact?.emails?.[0]?.address || '';
  const companyName = (site.settings.company?.name || 'PT Industri Karet Nusantara').toUpperCase();
  const isProforma = kind === 'proforma';

  if (error) {
    return (
      <div className={sheet.state}>
        <p>{error}</p>
      </div>
    );
  }
  if (!order) {
    return (
      <div className={sheet.state}>
        <p>{t('Menyiapkan dokumen…', 'Preparing the document…')}</p>
      </div>
    );
  }
  const proforma = order.proforma || null;
  if (isProforma && !proforma) {
    return (
      <div className={sheet.state}>
        <p>{t('Proforma invoice belum dibuat untuk pesanan ini.', 'No proforma invoice has been issued for this order yet.')}</p>
      </div>
    );
  }

  const profile = documentProfile(order, site, config);
  const portAddress = isPortAddress(order.shippingAddress) ? order.shippingAddress : null;
  const paidPayment = order.payments.find((p) => p.status === 'paid') || order.activePayment || order.payment || null;
  // awaiting_freight belum punya payment (A-89): rekening diambil dari metode yang ditunda lewat daftar rekening config.
  const pendingBankId = order.pendingPaymentMethod?.bankAccountId ?? null;
  const bank = paidPayment?.bankAccount || (pendingBankId != null ? config?.bankAccounts?.find((b) => b.id === pendingBankId) || null : null);
  const currency = order.currency;
  const amount = (value: number | null | undefined) => formatMoney(value, currency).replace(/^[−-]?(Rp|USD|IDR)\s?/, (m) => (m.startsWith('−') || m.startsWith('-') ? '−' : ''));
  const withCode = (value: number | null | undefined) => `${currency} ${amount(value)}`;
  const cancelled = order.status === 'cancelled' || order.status === 'expired';
  const unpaid = !order.paidAt;
  const installments = order.installments || [];
  const progress = order.paymentProgress || null;
  const fullyPaid = installments.length > 0 ? progress?.status === 'paid' : !!order.paidAt;

  const docNumber = isProforma ? proforma!.label : order.invoiceNumber || `(${t('terbit setelah lunas', 'issued on payment')}) ${order.number}`;
  const docDate = isProforma ? proforma!.issuedAt || proforma!.updatedAt : order.paidAt || order.date;

  const buyerName = portAddress?.companyName || order.customer.company || order.customer.name;
  const buyerAddress = portAddress?.companyAddress || order.customer.companyAddress || '';
  const buyerCountry = upper(countryName(portAddress?.countryCode || order.customer.countryCode, 'en', countries));
  const buyerPhone = portAddress?.phone || order.customer.phone || '';

  const quoted = order.deliveryTerm?.pricingMode === 'quoted' || order.shippingMethod?.type === 'quoted';
  const destinationPort = order.destinationPort ? [order.destinationPort.name, order.destinationPort.country].filter(Boolean).join('-') : '';
  const destination = (isProforma ? proforma!.portOfDischarge : null) || destinationPort || proforma?.portOfDischarge || '';
  const loadingPort = (isProforma ? proforma!.portOfLoading : null) || portAddress?.loadingPort || order.deliveryTerm?.loadingPort || proforma?.portOfLoading || '';
  const vessel = isProforma
    ? [proforma!.vesselName, proforma!.voyage].filter(Boolean).join(' ')
    : [order.shipmentDetails?.vessel, order.shipmentDetails?.voyage].filter(Boolean).join(' ');
  const sailing = isProforma ? monthYearEn(proforma!.etd) : shortDateEn(order.shipmentDetails?.blDate || (order.shipmentDetails?.vessel ? order.shippedAt : null));
  const paymentTermName = tr(order.paymentTerm?.name, 'en') || '';
  const paymentTermsText = (isProforma ? proforma!.paymentTerms : null) || tr(order.paymentTerm?.description, 'en') || paymentTermName;

  // Rincian palet & batch (A-113): tabel palet di deskripsi, marks/kontainer/segel di kolom MARKS & NOS.
  const details = order.shipmentDetails;
  const pallets = details?.pallets || [];
  const palletBags = pallets.reduce((sum, row) => sum + (row.bags || 0), 0);
  const marks = (details?.marks || '').split('\n').map((line) => line.trim()).filter(Boolean);
  const hsCodes = Array.from(new Set(order.items.map((item) => (item.hsCode || '').trim()).filter(Boolean)));
  const unitHead = (order.items[0]?.unit || '').toUpperCase();
  const po = order.poNumber || '';

  // Ringkasan nilai: FOB = total tanpa ongkos kapal; baris penawaran ongkir CIF (A-89) di bawahnya; total CIF {pelabuhan}.
  const freightLines = (order.shippingMethod?.lines || []).map((line) => ({ label: typeof line.label === 'string' ? line.label : tr(line.label, 'en'), amount: line.amount }));
  const freightPending = quoted && (order.status === 'awaiting_freight' || (freightLines.length === 0 && !(order.shippingTotal > 0)));
  const fob = order.grandTotal - (quoted ? order.shippingTotal : 0);
  const adjustments: { label: string; value: number }[] = [];
  if (order.discountTotal > 0) adjustments.push({ label: `DISCOUNT${order.voucherCode ? ` (${order.voucherCode})` : ''}`, value: -order.discountTotal });
  (order.fees || []).forEach((fee) => adjustments.push({ label: upper(tr(fee.name, 'en')), value: fee.amount }));
  if ((!order.fees || order.fees.length === 0) && order.feeTotal > 0) adjustments.push({ label: 'OTHER CHARGES', value: order.feeTotal });
  if (order.taxTotal > 0 && !order.priceIncludesTax) adjustments.push({ label: `VAT ${order.taxRate ?? 0}%`, value: order.taxTotal });
  if (!quoted && order.shippingTotal > 0) adjustments.push({ label: 'FREIGHT', value: order.shippingTotal });
  const fobLabel = `FOB${!quoted && loadingPort ? ` ${upper(loadingPort)}` : ''}`;
  const cifLabel = `CIF ${upper(order.destinationPort?.name || destination || '')}`.trim();
  // Baris ringkasan di kolom UNIT PRICE (label) dan AMOUNT ("USD" + angka), rata bawah seperti dokumen klien.
  const summaryRows: { label: string; value?: number; text?: string; total?: boolean; muted?: boolean }[] = [];
  if (adjustments.length > 0) summaryRows.push({ label: '', value: order.subtotal });
  adjustments.forEach((row) => summaryRows.push({ label: row.label, value: row.value }));
  summaryRows.push({ label: fobLabel, value: fob, total: !quoted });
  if (quoted) {
    freightLines.forEach((line) => summaryRows.push({ label: upper(line.label), value: line.amount }));
    if (freightLines.length === 0 && order.shippingTotal > 0) summaryRows.push({ label: 'FREIGHT', value: order.shippingTotal });
    if (freightPending) summaryRows.push({ label: 'FREIGHT & INSURANCE', text: 'TO BE QUOTED', muted: true });
    summaryRows.push({ label: freightPending ? 'TOTAL, GOODS ONLY' : cifLabel, value: order.grandTotal, total: true });
  }

  const bankBlock = bank ? (
    <div className={styles.bankBlock}>
      <span>{upper(bank.bankName)}</span>
      {bank.bankAddress && <span>{upper(bank.bankAddress)}</span>}
      <span>
        ACCOUNT NO. {bank.accountNumber}
        {bank.currency ? ` (${bank.currency})` : ''}
      </span>
      {bank.swiftCode && <span>SWIFT ID : {bank.swiftCode}</span>}
      {bank.correspondentBank && <span>CORRESPONDENT BANK : {upper(bank.correspondentBank)}</span>}
    </div>
  ) : null;

  const notes: { label: string; text: string }[] = [];
  if (isProforma) {
    if (paymentTermsText || bank) {
      notes.push({
        label: 'Payment',
        text: [paymentTermsText.replace(/[.\s]+$/, ''), bank ? `through ${bank.bankName}${bank.bankAddress ? `, ${bank.bankAddress}` : ''}, Account No. ${bank.accountNumber}` : ''].filter(Boolean).join(' '),
      });
    }
    notes.push({ label: 'Bank Charges', text: 'outside Indonesia by buyer account' });
    if (proforma!.etd) notes.push({ label: 'Despatch', text: monthYearEn(proforma!.etd) });
    if (hsCodes.length > 0) notes.push({ label: 'Custom tarif Nr.', text: hsCodes.join(', ') });
    if (proforma!.validUntil) notes.push({ label: 'Validity', text: `until ${shortDateEn(proforma!.validUntil)}` });
    if (proforma!.notes) notes.push({ label: 'Remarks', text: proforma!.notes });
  }

  const installmentStatusEn = (row: (typeof installments)[number]): string => {
    if (row.status === 'paid') return row.paidAt ? `Paid ${shortDateEn(row.paidAt)}` : 'Paid';
    if (row.status === 'void') return 'Void';
    if (row.status === 'awaiting_verification') return 'Under verification';
    if (row.status === 'due') return row.overdue ? 'Overdue' : 'Awaiting payment';
    return 'Not billed yet';
  };
  const installmentDueEn = (row: (typeof installments)[number], index: number): string => {
    if (row.dueAt) return shortDateEn(row.dueAt);
    if (index === 0) return 'On order';
    const when = row.trigger === 'shipped' ? 'after shipment' : row.trigger === 'delivered' ? 'after delivery' : 'after the first payment';
    return row.dueDays > 0 ? `${row.dueDays} days ${when}` : `On billing, ${when}`;
  };

  return (
    <div className={sheet.sheetWrap}>
      <div className={`${sheet.toolbar} no-print`}>
        <button type="button" className={sheet.printBtn} onClick={() => window.print()}>
          <Icon name="arrowDown" size={16} /> {t('Cetak / simpan PDF', 'Print / save PDF')}
        </button>
        <span>{t('Pastikan ukuran kertas A4, potret.', 'Use A4 paper, portrait.')}</span>
      </div>

      <article className={`${sheet.sheet} ${styles.doc} ${profile.showFooter ? '' : sheet.noFoot}`}>
        {profile.headerImage ? (
          // eslint-disable-next-line @next/next/no-img-element
          <img src={profile.headerImage} alt={companyName} className={sheet.headImage} />
        ) : (
          <>
            <header className={sheet.head}>
              <div className={sheet.headLeft}>
                <Image src="/img/rubin-logo.png" alt="" width={74} height={74} priority />
                <div>
                  <h1>{companyName}</h1>
                  <p>(NUSANTARA RUBBER INDUSTRY)</p>
                </div>
              </div>
              <div className={sheet.headRight}>
                <strong>{site.settings.company?.parent || 'PTPN III (Persero)'}</strong>
                <span>{tr(site.settings.site?.subsidiary_note, 'en') || 'Subsidiary of PTPN III (Persero)'}</span>
              </div>
            </header>
            <div className={sheet.rule} />
          </>
        )}

        <div className={styles.title}>
          <h2>{isProforma ? 'PROFORMA INVOICE' : 'INVOICE'}</h2>
          <div className={styles.stamps}>
            {cancelled ? (
              <p className={sheet.proforma}>{order.status === 'expired' ? 'Expired, void' : 'Cancelled, void'}</p>
            ) : (
              !isProforma && (unpaid ? <p className={sheet.proforma}>Unpaid</p> : !fullyPaid && <p className={sheet.proforma}>Partially paid</p>)
            )}
          </div>
        </div>

        <div className={styles.frame}>
          <table className={styles.headGrid}>
            <tbody>
              <tr>
                <td className={styles.buyer}>
                  <span>{isProforma ? 'To.' : 'Sold By Order and For Account and Risk Of Messrs,'}</span>
                  <strong>{upper(buyerName)}</strong>
                  {buyerAddress && <span>{buyerAddress}</span>}
                  {buyerCountry && <span>{buyerCountry}</span>}
                  {buyerPhone && <span>TEL. {buyerPhone}</span>}
                </td>
                <td className={styles.refs}>
                  <dl className={styles.kv}>
                    <dt>Invoice No.</dt>
                    <dd>{breakAtSlash(docNumber)}</dd>
                    <dt>{isProforma ? 'Purchase Order No.' : 'Purchase Order'}</dt>
                    <dd>{po}</dd>
                    {!isProforma && (
                      <>
                        <dt>As Per Proforma Invoice No.</dt>
                        <dd>{proforma ? breakAtSlash(proforma.number) : ''}</dd>
                      </>
                    )}
                    <dt className={styles.spaced}>DATE</dt>
                    <dd>{shortDateEn(docDate)}</dd>
                  </dl>
                </td>
              </tr>
              <tr>
                <td>
                  <dl className={styles.kv}>
                    <dt>Name Of Vessel</dt>
                    <dd>{upper(vessel)}</dd>
                    <dt>Loading Port</dt>
                    <dd>{loadingPortText(loadingPort)}</dd>
                  </dl>
                </td>
                <td>
                  <dl className={styles.kv}>
                    <dt>Sailing Date</dt>
                    <dd>{sailing}</dd>
                    <dt>{isProforma ? 'Destination Port' : 'Final Destination'}</dt>
                    <dd>{isProforma ? destination : upper(destination)}</dd>
                  </dl>
                </td>
              </tr>
              <tr>
                <td>
                  <dl className={styles.kv}>
                    <dt>L/C No</dt>
                    <dd>{isProforma ? '' : upper(paymentTermName)}</dd>
                  </dl>
                </td>
                <td>
                  <dl className={styles.kv}>
                    <dt className={styles.spaced}>DATE</dt>
                    <dd />
                  </dl>
                </td>
              </tr>
              <tr>
                <td colSpan={2}>
                  <dl className={styles.kv}>
                    <dt>Issued By Bank</dt>
                    <dd />
                  </dl>
                </td>
              </tr>
            </tbody>
          </table>

          <table className={styles.grid}>
            <colgroup>
              <col className={styles.cMarks} />
              <col className={styles.cDesc} />
              <col className={styles.cPrice} />
              <col className={styles.cAmount} />
            </colgroup>
            <thead>
              <tr>
                <th>{isProforma ? 'MARKS NO.' : 'MARKS & NOS'}</th>
                <th>{isProforma ? 'DESCRIPTION OF GOODS' : 'DESCRIPTION & QUANTITY'}</th>
                <th>{isProforma ? `UNIT PRICE (${currency}${unitHead ? ` / ${unitHead}` : ''})` : `UNIT PRICE ( ${currency} )`}</th>
                <th>AMOUNT ({currency})</th>
              </tr>
            </thead>
            <tbody>
              {order.items.map((item, index) => (
                <tr key={item.id ?? item.productSlug} className={styles.itemRow}>
                  {index === 0 && (
                    <td rowSpan={order.items.length + summaryRows.length + 2} className={styles.marks}>
                      {marks.map((line, i) => (
                        <span key={`${line}-${i}`}>{line}</span>
                      ))}
                      {(details?.containerNo || details?.sealNo) && (
                        <span className={styles.contSeal}>
                          {details?.containerNo && <span>CONT : {details.containerNo}</span>}
                          {details?.sealNo && <span>SEAL : {details.sealNo}</span>}
                        </span>
                      )}
                    </td>
                  )}
                  <td className={styles.desc}>
                    {index === 0 && pallets.length > 0 && (
                      <span>
                        {pallets.length} PALLETS{palletBags > 0 ? ` = ${palletBags.toLocaleString('en-US')} BAGS` : ''}
                      </span>
                    )}
                    {isProforma ? (
                      <span className={styles.proformaItem}>
                        <u>{upper(tr(item.name, 'en'))}</u>
                        <b>
                          {item.qty.toLocaleString('en-US')} {upper(item.unit)}
                        </b>
                      </span>
                    ) : (
                      <>
                        <span>{upper(tr(item.name, 'en'))}</span>
                        <span>
                          {item.qty.toLocaleString('en-US')} {unitPlural(item.unit)} {upper(tr(item.name, 'en'))}
                          {po ? ` - PO NO.${po}` : ''}
                        </span>
                        {proforma && index === 0 && <span>AS PER PROFORMA INVOICE NO. {proforma.number}</span>}
                      </>
                    )}
                    {item.hsCode && !isProforma && <span>H.S. {item.hsCode}</span>}
                  </td>
                  <td className={styles.num}>{isProforma ? amount(item.unitPrice) : withCode(item.unitPrice)}</td>
                  <td className={styles.num}>{isProforma ? amount(item.lineTotal) : withCode(item.lineTotal)}</td>
                </tr>
              ))}
              <tr className={styles.fillRow}>
                <td rowSpan={summaryRows.length + 2} className={styles.desc}>
                  {!isProforma && pallets.length > 0 && (
                    <table className={styles.pallets}>
                      <thead>
                        <tr>
                          <th>PALLET NO.</th>
                          <th>BATCH NO.</th>
                          <th>BAGS / PALLET</th>
                          <th>NETT WEIGHT (KGS)</th>
                        </tr>
                      </thead>
                      <tbody>
                        {pallets.map((row, i) => (
                          <tr key={`${row.palletNo}-${row.batchNo}-${i}`}>
                            <td>{row.palletNo || ''}</td>
                            <td>{row.batchNo || ''}</td>
                            <td>{row.bags ?? ''}</td>
                            <td>{row.netWeightKg != null ? row.netWeightKg.toLocaleString('en-US', { maximumFractionDigits: 3 }) : ''}</td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  )}
                  {notes.length > 0 && (
                    <div className={styles.notes}>
                      <u>Note :</u>
                      <ol>
                        {notes.map((note) => (
                          <li key={note.label}>
                            <span>{note.label}</span>
                            <span>: {note.text}</span>
                          </li>
                        ))}
                      </ol>
                    </div>
                  )}
                  {(isProforma || unpaid) && !cancelled && bankBlock}
                  {quoted && <p className={styles.prepaid}>&quot;FREIGHT PREPAID&quot;</p>}
                </td>
                <td />
                <td />
              </tr>
              {summaryRows.map((row, i) => (
                <tr key={`${row.label}-${i}`} className={`${styles.sumRow} ${row.total ? styles.sumTotal : ''} ${row.muted ? styles.sumMuted : ''}`}>
                  <td>{row.label}</td>
                  <td>
                    <span className={styles.sumAmount}>
                      {row.text ? (
                        <span>{row.text}</span>
                      ) : (
                        <>
                          <span>{currency}</span>
                          <span>{amount(row.value)}</span>
                        </>
                      )}
                    </span>
                  </td>
                </tr>
              ))}
              <tr className={styles.sumRow}>
                <td colSpan={2} className={styles.words}>
                  (IN {currency}: {usdWords(order.grandTotal)})
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        {installments.length > 0 && (
          <table className={styles.schedule}>
            <caption>Payment schedule</caption>
            <thead>
              <tr>
                <th>No.</th>
                <th>Installment</th>
                <th>%</th>
                <th>Amount ({currency})</th>
                <th>Due</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody>
              {installments.map((row, index) => (
                <tr key={row.id}>
                  <td>{row.seq}</td>
                  <td>{tr(row.label, 'en')}</td>
                  <td>{Number(row.percent).toLocaleString('en-US', { maximumFractionDigits: 2 })}%</td>
                  <td className={styles.num}>{amount(row.amount)}</td>
                  <td>{installmentDueEn(row, index)}</td>
                  <td>{installmentStatusEn(row)}</td>
                </tr>
              ))}
              {progress && (
                <tr className={styles.sumTotal}>
                  <td colSpan={3}>Paid {amount(progress.paidTotal)} · BALANCE DUE</td>
                  <td className={styles.num}>{amount(progress.outstandingTotal)}</td>
                  <td colSpan={2} />
                </tr>
              )}
            </tbody>
          </table>
        )}

        <div className={styles.foot}>
          <div className={styles.buyerSign}>{isProforma && <strong>{upper(buyerName)}</strong>}</div>
          <div className={styles.sign}>
            <strong>YOURS FAITHFULLY</strong>
            <span className={styles.signSpace} />
            {profile.signerName && <u>{profile.signerName}</u>}
            {profile.signerTitle && <strong>{profile.signerTitle}</strong>}
          </div>
        </div>

        {profile.showFooter &&
          (profile.footerImage ? (
            <footer className={`${sheet.pageFoot} ${sheet.pageFootImage}`}>
              {/* eslint-disable-next-line @next/next/no-img-element */}
              <img src={profile.footerImage} alt="" />
            </footer>
          ) : (
            <footer className={sheet.pageFoot}>
              <span className={sheet.values}>– Amanah, Kompeten, Harmonis, Loyal, Adaptif, Kolaboratif</span>
              <div className={sheet.office}>
                <strong>Head Office :</strong>
                <span>{office?.address || 'Jl. Medan – Tg. Morawa Km. 9,5 Medan 20148'}</span>
                {officePhones.length > 0 && <span>Tel. {officePhones.join(' – ')}</span>}
                {officeEmail && <span>Email : {officeEmail}</span>}
              </div>
            </footer>
          ))}
      </article>
    </div>
  );
}
