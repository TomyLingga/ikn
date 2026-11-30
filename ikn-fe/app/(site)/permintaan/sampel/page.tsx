import RequestPublicPage from '@/components/RequestPublicPage';
import { buildMetadata } from '@/lib/seo';

// Formulir permintaan sampel (ASUMSI A-101); ?product=slug memilih produk lebih dulu.
export const metadata = buildMetadata({
  title: 'Minta Sampel Produk Karet',
  description:
    'Ajukan permintaan sampel Resiprene 35 atau barang karet PT Industri Karet Nusantara. Isi data perusahaan dan alamat kirim; tim kami meninjau dan mengabari lewat email.',
  path: '/permintaan/sampel',
});

export default function SampleRequestPage({ searchParams }: { searchParams: Record<string, string | string[] | undefined> }) {
  const product = typeof searchParams.product === 'string' ? searchParams.product : null;
  return <RequestPublicPage mode="sample" productSlug={product} />;
}
