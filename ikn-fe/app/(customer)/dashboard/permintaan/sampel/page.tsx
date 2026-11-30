import RequestForm from '@/components/RequestForm';

export const metadata = { title: 'Minta Sampel' };

// Formulir permintaan sampel di portal customer (data perusahaan diisi awal dari profil).
export default function PortalSampleRequestPage({ searchParams }: { searchParams: Record<string, string | string[] | undefined> }) {
  const product = typeof searchParams.product === 'string' ? searchParams.product : null;
  return (
    <div className="req-portal-form">
      <RequestForm kind="sample" productSlug={product} portal />
    </div>
  );
}
