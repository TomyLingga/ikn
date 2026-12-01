'use client';

import ExportDocument, { type ExportDocumentBaseProps } from '@/components/ExportDocument';

/**
 * Cetakan "PROFORMA INVOICE" berbahasa Inggris mengikuti contoh klien (ASUMSI A-88, A-113): nomor dari pola proforma
 * kategori (tetap + Rev.N; proforma lama PI/{order}), blok pembeli/PO/tanggal, kapal + bulan muat, pelabuhan, rincian
 * barang, Notes dari data yang ada (syarat bayar + rekening, biaya bank, bulan muat, HS code, masa berlaku, catatan),
 * FOB/ongkos/CIF, jumlah dalam kata, dan tanda tangan. Dibuka dari /print/proforma/{number}.
 */
export default function ProformaDocument(props: ExportDocumentBaseProps) {
  return <ExportDocument {...props} kind="proforma" />;
}
