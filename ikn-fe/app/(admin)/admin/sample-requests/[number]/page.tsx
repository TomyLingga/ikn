import AdminRequestDetail from '@/components/admin/AdminRequestDetail';

export function generateMetadata({ params }: { params: { number: string } }) {
  return { title: `Permintaan ${params.number}` };
}

export default function AdminSampleRequestDetailPage({ params }: { params: { number: string } }) {
  return <AdminRequestDetail kind="sample" number={params.number} />;
}
