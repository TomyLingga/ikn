'use client';

import { useEffect, useState } from 'react';
import { createPortal } from 'react-dom';
import { useBackdropClose } from '@/lib/backdrop-close';
import Link from 'next/link';
import Image from 'next/image';
import { useCart } from '@/components/CartProvider';
import { useLang } from '@/components/LanguageProvider';
import Icon from '@/components/Icon';
import { tr } from '@/lib/cms';
import { formatMoney } from '@/lib/format';
import { CART_OPEN_EVENT, shopPaths } from '@/lib/shop';
import styles from './CustomerCart.module.css';
import NumberInput from '@/components/NumberInput';
import { cartGroupLabel, cartGroupQuery, type CartGroup } from '@/lib/cart-categories';
import type { CartItem } from '@/lib/types';

const paths = shopPaths(true);

// Laci keranjang di topbar portal customer. Tautan produk dan checkout tetap di dalam portal.
// Harga ditampilkan dalam mata uang item (IDR/USD mengikuti pasar customer, ASUMSI A-86).
export default function CustomerCart() {
  const [isOpen, setIsOpen] = useState(false);
  const overlayClose = useBackdropClose(() => setIsOpen(false));
  const { items, count, subtotal, remove, updateQty, ready, currency, notice, dismissNotice, groups } = useCart();
  const { lang } = useLang();
  const t = (id: string, en: string) => (lang === 'en' ? en : id);

  useEffect(() => {
    if (!isOpen) return;

    const previousOverflow = document.body.style.overflow;
    const closeOnEscape = (event: KeyboardEvent) => {
      if (event.key === 'Escape') setIsOpen(false);
    };

    document.body.style.overflow = 'hidden';
    document.addEventListener('keydown', closeOnEscape);

    return () => {
      document.body.style.overflow = previousOverflow;
      document.removeEventListener('keydown', closeOnEscape);
    };
  }, [isOpen]);

  // Komponen lain (mis. tombol "Lihat keranjang" di detail produk) membuka laci lewat openCartDrawer().
  useEffect(() => {
    const onOpen = () => setIsOpen(true);
    window.addEventListener(CART_OPEN_EVENT, onOpen);
    return () => window.removeEventListener(CART_OPEN_EVENT, onOpen);
  }, []);

  if (!ready) return null;

  // Keranjang boleh multi kategori; checkout per kelompok (kategori, + pabrik bila setting mematikan order dua pabrik).
  // Laci tidak memanggil quote: subtotal kelompok dari harga item lokal.
  const multi = groups.length > 1;
  const groupSubtotal = (group: CartGroup) => group.items.reduce((n, i) => n + (i.unitPrice || 0) * i.qty, 0);
  const groupHref = (group: CartGroup) => `${paths.checkout}?${cartGroupQuery(group)}`;

  const renderItem = (item: CartItem) => {
    const name = tr(item.name, lang);
    return (
      <div key={item.slug} className={styles.item}>
        <div className={styles.thumb}>
          {item.image ? <Image src={item.image} alt={name} fill sizes="60px" /> : <Icon name="image" size={24} />}
        </div>
        <div className={styles.info}>
          <Link href={paths.product(item.slug)} className={styles.name} onClick={() => setIsOpen(false)}>
            {name}
          </Link>
          <div className={styles.price}>{formatMoney(item.unitPrice ?? 0, item.currency)}/{item.unit}</div>
          <div className={styles.actions}>
            <div className={styles.qtyCtl}>
              <button type="button" onClick={() => updateQty(item.slug, item.qty - 1)} disabled={item.qty <= item.moq} aria-label={t('Kurangi', 'Decrease')}>-</button>
              <NumberInput readOnly value={item.qty} aria-label={t('Jumlah', 'Quantity')} />
              <button type="button" onClick={() => updateQty(item.slug, item.qty + 1)} aria-label={t('Tambah', 'Increase')}>+</button>
            </div>
            <button type="button" onClick={() => remove(item.slug)} className={styles.removeBtn} aria-label={`${t('Hapus', 'Remove')} ${name}`}>
              <Icon name="trash" size={16} />
            </button>
          </div>
        </div>
      </div>
    );
  };

  return (
    <>
      <button
        type="button"
        className={styles.cartBtn}
        onClick={() => setIsOpen(true)}
        aria-label={`${t('Keranjang', 'Cart')} (${count} ${t('produk', 'products')})`}
      >
        <Icon name="bag" size={21} strokeWidth={2} />
        {count > 0 && <span className={styles.badge}>{count > 9 ? '9+' : count}</span>}
      </button>

      {isOpen && createPortal(
        <div className={styles.overlay} {...overlayClose}>
          <div
            className={styles.drawer}
            role="dialog"
            aria-modal="true"
            aria-labelledby="customer-cart-title"
            onClick={(e) => e.stopPropagation()}
          >
            <div className={styles.header}>
              <h2 id="customer-cart-title" className="h3">{t('Keranjang Anda', 'Your cart')}</h2>
              <button type="button" onClick={() => setIsOpen(false)} className={styles.closeBtn} aria-label={t('Tutup keranjang', 'Close cart')}>
                <Icon name="close" size={20} />
              </button>
            </div>

            <div className={styles.body}>
              {items.length === 0 ? (
                <div className={styles.empty}>
                  <Icon name="bag" size={48} strokeWidth={1} />
                  <p>{t('Keranjang Anda kosong.', 'Your cart is empty.')}</p>
                  <Link href="/dashboard/katalog" onClick={() => setIsOpen(false)} className="btn btn-line">{t('Belanja sekarang', 'Shop now')}</Link>
                </div>
              ) : (
                <div className={styles.list}>
                  {notice && (
                    <p className="cart-notice" role="status">
                      <span>{notice}</span>
                      <button type="button" onClick={dismissNotice}>{t('Tutup', 'Dismiss')}</button>
                    </p>
                  )}
                  {multi && (
                    <p className={styles.splitNote}>
                      {t('Setiap kategori dipesan terpisah. Produk lain tetap di keranjang.', 'Each category is ordered separately. Other products stay in your cart.')}
                    </p>
                  )}
                  {multi
                    ? groups.map((group) => {
                        const label = cartGroupLabel(group, lang);
                        return (
                          <section key={group.key || 'other'} className={styles.group} aria-label={label}>
                            <h3 className={styles.groupTitle}>{label}</h3>
                            {group.items.map(renderItem)}
                            <div className={styles.groupFoot}>
                              <span>
                                Subtotal <strong>{formatMoney(groupSubtotal(group), currency)}</strong>
                              </span>
                              <Link href={groupHref(group)} className="btn btn-solid btn-sm" onClick={() => setIsOpen(false)}>
                                {t('Checkout', 'Check out')} {label} <Icon name="arrow" size={16} />
                              </Link>
                            </div>
                          </section>
                        );
                      })
                    : items.map(renderItem)}
                </div>
              )}
            </div>

            {items.length > 0 && (
              <div className={styles.footer}>
                <div className={styles.subtotal}>
                  <span>{t('Estimasi subtotal', 'Estimated subtotal')}</span>
                  <strong>{formatMoney(subtotal, currency)}</strong>
                </div>
                {!multi && (
                  <Link href={paths.checkout} className="btn btn-solid btn-full" onClick={() => setIsOpen(false)}>
                    {t('Checkout', 'Checkout')} <Icon name="arrow" />
                  </Link>
                )}
              </div>
            )}
          </div>
        </div>,
        document.body,
      )}
    </>
  );
}
