import RequestPublicPage from '@/components/RequestPublicPage';
import { buildMetadata } from '@/lib/seo';

// Formulir permintaan penawaran harga (RFQ, ASUMSI A-100); ?product=slug memilih produk lebih dulu.
export const metadata = buildMetadata({
  title: 'Minta Penawaran Harga Produk Karet',
  description:
    'Kirim permintaan penawaran harga untuk Resiprene 35 dan barang karet PT Industri Karet Nusantara. Isi produk, jumlah, dan data perusahaan, lalu lacak statusnya.',
  path: '/permintaan/penawaran',
});

export default function QuoteRequestPage({ searchParams }: { searchParams: Record<string, string | string[] | undefined> }) {
  const product = typeof searchParams.product === 'string' ? searchParams.product : null;
  return <RequestPublicPage mode="rfq" productSlug={product} />;
}
