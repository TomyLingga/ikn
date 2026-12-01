'use client';

import ExportDocument, { type ExportDocumentBaseProps } from '@/components/ExportDocument';

/**
 * Cetakan "INVOICE" (commercial invoice) berbahasa Inggris untuk order USD mengikuti contoh klien (ASUMSI A-88, A-113):
 * nomor dari pola invoice ekspor kategori (nomor urut sama dengan proformanya), PO, rujukan proforma, kapal + tanggal
 * berlayar, MARKS & NOS + kontainer/segel + tabel palet, HS code, FOB/ongkos/CIF, "FREIGHT PREPAID" untuk CIF, jumlah
 * dalam kata, dan tanda tangan. Rute /print/invoice/{number} memilihnya lewat InvoicePrint untuk order bermata uang USD.
 */
export default function ExportInvoiceDocument(props: ExportDocumentBaseProps) {
  return <ExportDocument {...props} kind="commercial" />;
}
