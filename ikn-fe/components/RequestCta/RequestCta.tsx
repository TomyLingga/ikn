'use client';

// Pita ajakan di katalog: minta penawaran atau sampel untuk produk apa pun (ASUMSI A-100, A-101).
// Di portal customer tautannya tetap di /dashboard/permintaan/...
import Link from 'next/link';
import Icon from '@/components/Icon';
import { useLang } from '@/components/LanguageProvider';
import { requestFormHref } from '@/lib/requests';
import { useShopPaths } from '@/lib/shop';

export default function RequestCta() {
  const { lang } = useLang();
  const { portal } = useShopPaths();
  const t = (id: string, en: string) => (lang === 'en' ? en : id);

  return (
    <div className="req-cta">
      <p>{t('Butuh harga untuk jumlah besar, spesifikasi khusus, atau sampel untuk uji coba?', 'Need a price for a large volume, a custom specification, or samples to test?')}</p>
      <div className="req-cta-actions">
        <Link href={requestFormHref('rfq', portal)} className="btn btn-line btn-sm">
          <Icon name="tag" size={15} /> {t('Minta penawaran', 'Request a quote')}
        </Link>
        <Link href={requestFormHref('sample', portal)} className="btn btn-line btn-sm">
          <Icon name="flask" size={15} /> {t('Minta sampel', 'Request samples')}
        </Link>
      </div>
    </div>
  );
}
