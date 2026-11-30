import RequestPublicPage from '@/components/RequestPublicPage';
import { buildMetadata } from '@/lib/seo';

// Lacak permintaan penawaran/sampel (ASUMSI A-100): nomor + email, atau ?token= dari email pemohon.
export const metadata = buildMetadata({
  title: 'Lacak Permintaan Penawaran dan Sampel',
  description:
    'Lihat status permintaan penawaran harga atau permintaan sampel produk PT Industri Karet Nusantara dengan nomor permintaan dan email PIC dari email konfirmasi.',
  path: '/permintaan',
  noindex: true,
});

export default function RequestTrackPage({ searchParams }: { searchParams: Record<string, string | string[] | undefined> }) {
  const token = typeof searchParams.token === 'string' ? searchParams.token : null;
  return <RequestPublicPage mode="track" token={token} />;
}
