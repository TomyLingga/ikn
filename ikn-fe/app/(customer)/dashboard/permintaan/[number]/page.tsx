import CustomerRequestDetail from '@/components/customer/CustomerRequestDetail';

export function generateMetadata({ params }: { params: { number: string } }) {
  return { title: `Permintaan ${params.number}` };
}

export default function CustomerRequestDetailPage({ params }: { params: { number: string } }) {
  return <CustomerRequestDetail number={params.number} />;
}
