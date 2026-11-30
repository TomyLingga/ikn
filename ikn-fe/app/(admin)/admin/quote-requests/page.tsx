import AdminRequests from '@/components/admin/AdminRequests';

export const metadata = { title: 'Permintaan Penawaran' };

export default function AdminQuoteRequestsPage() {
  return <AdminRequests kind="rfq" />;
}
