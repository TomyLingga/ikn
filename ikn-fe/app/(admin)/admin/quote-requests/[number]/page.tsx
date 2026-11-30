import AdminRequestDetail from '@/components/admin/AdminRequestDetail';

export function generateMetadata({ params }: { params: { number: string } }) {
  return { title: `Permintaan ${params.number}` };
}

export default function AdminQuoteRequestDetailPage({ params }: { params: { number: string } }) {
  return <AdminRequestDetail kind="rfq" number={params.number} />;
}
