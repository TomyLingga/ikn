import RequestForm from '@/components/RequestForm';

export const metadata = { title: 'Minta Penawaran' };

// Formulir RFQ di portal customer (data perusahaan diisi awal dari profil).
export default function PortalQuoteRequestPage({ searchParams }: { searchParams: Record<string, string | string[] | undefined> }) {
  const product = typeof searchParams.product === 'string' ? searchParams.product : null;
  return (
    <div className="req-portal-form">
      <RequestForm kind="rfq" productSlug={product} portal />
    </div>
  );
}
