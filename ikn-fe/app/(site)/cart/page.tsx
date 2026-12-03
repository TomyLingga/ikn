'use client';

import { useEffect, useState } from 'react';
import Link from 'next/link';
import Image from 'next/image';
import Icon from '@/components/Icon';
import Breadcrumb from '@/components/Breadcrumb';
import EmptyState from '@/components/EmptyState';
import { useCart } from '@/components/CartProvider';
import { useAuth } from '@/components/AuthProvider';
import { useLang } from '@/components/LanguageProvider';
import { api, errorMessage } from '@/lib/api';
import { toastOk } from '@/components/Toast';
import { tr } from '@/lib/cms';
import { formatMoney, formatNumber } from '@/lib/format';
import type { CartItem, QuoteResult } from '@/lib/types';
import NumberInput from '@/components/NumberInput';
import { cartGroupLabel, cartGroupQuery, type CartGroup } from '@/lib/cart-categories';

// Keranjang: item dari localStorage; ringkasan (harga berlaku, diskon, pajak, biaya) dari
// POST /cart/quote tanpa alamat untuk customer login. Tamu diarahkan login saat checkout.
// Semua angka dalam mata uang quote (IDR/USD mengikuti pasar customer, ASUMSI A-86).
// Keranjang boleh berisi beberapa kategori (2026-11-30): item dikelompokkan per kategori (+ pabrik bila order dua pabrik
// tidak diizinkan), quote dijalankan per kelompok, dan tiap kelompok punya tombol checkout sendiri (?category=…).
export default function CartPage() {
  const { items, updateQty, remove, subtotal, count, ready, syncQuote, regroupFromError, currency: cartCurrency, notice, dismissNotice, groups } = useCart();
  const { customer, ready: authReady } = useAuth();
  const { lang } = useLang();
  const t = (id: string, en: string) => (lang === 'en' ? en : id);

  // Quote per kelompok (key kelompok → hasil); galat per kelompok ditampilkan di kelompok itu.
  const [quotes, setQuotes] = useState<Record<string, QuoteResult>>({});
  const [quoteErrors, setQuoteErrors] = useState<Record<string, string>>({});
  const [quoting, setQuoting] = useState(false);

  const groupsKey = groups.map((g) => `${g.key}=${g.items.map((i) => `${i.slug}:${i.qty}`).join(',')}`).join('|');
  const multi = groups.length > 1;

  useEffect(() => {
    if (!ready || !authReady || !customer || groups.length === 0) {
      setQuotes({});
      setQuoteErrors({});
      return;
    }
    let active = true;
    setQuoting(true);
    void Promise.all(
      groups.map((group) =>
        api<QuoteResult>('/cart/quote', { method: 'POST', body: { items: group.items.map((i) => ({ productSlug: i.slug, qty: i.qty })) } })
          .then((res) => ({ key: group.key, res, error: '', regrouped: false }))
          // 422 MIXED_CATEGORIES/MIXED_FACTORIES (produk dipindah kategori/pabrik oleh admin): keranjang disusun ulang
          // dari meta server dan efek ini jalan lagi untuk kelompok baru; galat lain ditampilkan di kelompoknya.
          .catch((err) =>
            regroupFromError(err)
              ? { key: group.key, res: null, error: '', regrouped: true }
              : { key: group.key, res: null, error: errorMessage(err, t('Ringkasan belum bisa dihitung.', 'Summary could not be calculated.')), regrouped: false },
          ),
      ),
    ).then((results) => {
      if (!active) return;
      const nextQuotes: Record<string, QuoteResult> = {};
      const nextErrors: Record<string, string> = {};
      for (const r of results) {
        if (r.res) {
          nextQuotes[r.key] = r.res;
          syncQuote(r.res);
        } else if (!r.regrouped) nextErrors[r.key] = r.error;
      }
      setQuotes(nextQuotes);
      setQuoteErrors(nextErrors);
      setQuoting(false);
    });
    return () => {
      active = false;
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [groupsKey, ready, authReady, customer?.id]);

  const single = !multi && groups[0] ? quotes[groups[0].key] ?? null : null;
  const anyQuote = Object.values(quotes)[0];
  const currency = anyQuote?.currency ?? cartCurrency;
  const money = (value: number | null | undefined) => formatMoney(value, currency);
  const quoteItem = (slug: string) => {
    for (const q of Object.values(quotes)) {
      const line = q.items.find((i) => i.productSlug === slug);
      if (line) return line;
    }
    return null;
  };
  const groupSubtotal = (group: CartGroup) => quotes[group.key]?.subtotal ?? group.items.reduce((n, i) => n + (i.unitPrice || 0) * i.qty, 0);
  const checkoutHref = (group?: CartGroup) => {
    const query = group && multi ? cartGroupQuery(group) : '';
    const target = query ? `/checkout?${query}` : '/checkout';
    return customer ? target : `/login?next=${encodeURIComponent(target)}`;
  };
  const allSubtotal = multi ? groups.reduce((n, g) => n + groupSubtotal(g), 0) : subtotal;

  // Ubah jumlah tanpa toast: angka dan subtotal yang berubah sudah menjadi umpan baliknya, dan tombol +/− diklik beruntun.
  const changeQty = (it: CartItem, qty: number) => updateQty(it.slug, qty);
  const removeItem = (it: CartItem) => {
    remove(it.slug);
    toastOk(t('Produk dihapus dari keranjang', 'Product removed from cart'), tr(it.name, lang));
  };

  const row = (it: CartItem) => {
    const q = quoteItem(it.slug);
    const unitPrice = q?.unitPrice ?? it.unitPrice;
    const lineTotal = q?.lineTotal ?? (it.unitPrice || 0) * it.qty;
    const name = tr(it.name, lang);
    const overStock = q ? q.qty > q.available : false;
    return (
      <div key={it.slug} className="cart-row">
        <Link href={`/catalog/${it.slug}`} className="cart-thumb">
          {it.image ? <Image src={it.image} alt={name} fill sizes="88px" style={{ objectFit: 'cover' }} /> : <Icon name="drop" size={28} />}
        </Link>
        <div className="cart-info">
          <span className="pcard-kind">{it.code}</span>
          <h3 className="cart-name">
            <Link href={`/catalog/${it.slug}`}>{name}</Link>
          </h3>
          <span className="cart-unit-price">
            {money(unitPrice)}/{it.unit}
            {q?.promoApplied && <span className="pcard-promo-inline">{t('Promo', 'Promo')}</span>}
          </span>
          {it.moq > 1 && <span className="cart-moq">{t('Min.', 'Min.')} {formatNumber(it.moq, lang)} {it.unit}</span>}
          {overStock && (
            <span className="cart-warn">
              {t('Stok tersedia', 'Available stock')}: {q ? formatNumber(q.available, lang) : ''} {it.unit}
            </span>
          )}
        </div>
        <div className="qty-ctl qty-ctl-sm">
          <button type="button" onClick={() => changeQty(it, it.qty - 1)} aria-label={t('Kurangi', 'Decrease')} disabled={it.qty <= it.moq}>−</button>
          <NumberInput min={it.moq} value={it.qty} onChange={(e) => changeQty(it, Number(e.target.value) || it.moq)} aria-label={`${t('Jumlah', 'Quantity')} ${name}`} />
          <button type="button" onClick={() => changeQty(it, it.qty + 1)} aria-label={t('Tambah', 'Increase')}>+</button>
        </div>
        <span className="cart-line-total">{money(lineTotal)}</span>
        <button type="button" className="cart-remove" onClick={() => removeItem(it)} aria-label={`${t('Hapus', 'Remove')} ${name}`}>
          <Icon name="close" size={18} />
        </button>
      </div>
    );
  };

  return (
    <>
      <section className="pagehead commerce-head">
        <div className="container">
          <Breadcrumb items={[{ label: t('Beranda', 'Home'), href: '/' }, { label: t('Keranjang', 'Cart') }]} />
          <span className="label label-amber">/ {t('Keranjang', 'Cart')}</span>
          <h1 className="display pagehead-title">{t('Keranjang belanja.', 'Shopping cart.')}</h1>
        </div>
      </section>

      <section className="section-tight">
        <div className="container">
          {ready && items.length === 0 ? (
            <EmptyState
              icon="drop"
              title={t('Keranjang masih kosong', 'Your cart is empty')}
              body={t('Jelajahi katalog produk hilir karet kami dan tambahkan produk ke keranjang.', 'Browse our downstream rubber catalog and add products to your cart.')}
              action={{ href: '/catalog', label: t('Lihat katalog', 'View catalog') }}
            />
          ) : (
            <div className="cart-grid">
              <div className="cart-groups">
                {notice && (
                  <p className="cart-notice" role="status">
                    <span>{notice}</span>
                    <button type="button" onClick={dismissNotice}>{t('Tutup', 'Dismiss')}</button>
                  </p>
                )}
                {multi && (
                  <p className="cart-split-note" role="note">
                    <Icon name="package" size={18} />
                    <span>
                      {t(
                        'Keranjang berisi produk dari beberapa kategori. Setiap kategori dipesan terpisah dan mendapat invoice sendiri; produk lain tetap di keranjang.',
                        'Your cart has products from more than one category. Each category is ordered separately with its own invoice; the other products stay in your cart.',
                      )}
                    </span>
                  </p>
                )}
                {multi ? (
                  groups.map((group) => {
                    const label = cartGroupLabel(group, lang);
                    return (
                      <section key={group.key || 'other'} className="cart-group" aria-label={label}>
                        <header className="cart-group-head">
                          <h2 className="cart-group-title">{label}</h2>
                          <span className="cart-group-count">
                            {group.items.length} {t('produk', group.items.length === 1 ? 'product' : 'products')}
                          </span>
                        </header>
                        <div className="cart-items">{group.items.map(row)}</div>
                        <footer className="cart-group-foot">
                          <div className="cart-group-sum">
                            <span>Subtotal</span>
                            <strong>{quoting && !quotes[group.key] ? '…' : money(groupSubtotal(group))}</strong>
                          </div>
                          {quoteErrors[group.key] && <p className="form-error" role="alert">{quoteErrors[group.key]}</p>}
                          <Link href={checkoutHref(group)} className="btn btn-solid btn-sm">
                            {customer ? `${t('Checkout', 'Check out')} ${label}` : t('Masuk untuk checkout', 'Log in to check out')} <Icon name="arrow" />
                          </Link>
                        </footer>
                      </section>
                    );
                  })
                ) : (
                  <div className="cart-items">{items.map(row)}</div>
                )}
              </div>

              <aside className="summary">
                <h2 className="summary-title">{t('Ringkasan', 'Summary')}</h2>
                {single ? (
                  <>
                    <div className="summary-row">
                      <span>Subtotal ({count} {t('produk', count === 1 ? 'product' : 'products')})</span>
                      <span>{money(single.subtotal)}</span>
                    </div>
                    {single.discountTotal > 0 && (
                      <div className="summary-row">
                        <span>{t('Diskon', 'Discount')}</span>
                        <span>−{money(single.discountTotal)}</span>
                      </div>
                    )}
                    {single.fees.map((fee) => (
                      <div key={fee.id} className="summary-row">
                        <span>{tr(fee.name, lang)}</span>
                        <span>{money(fee.amount)}</span>
                      </div>
                    ))}
                    <div className="summary-row summary-muted">
                      <span>{single.priceIncludesTax ? t(`Termasuk PPN ${single.taxRate}%`, `Includes VAT ${single.taxRate}%`) : `PPN ${single.taxRate}%`}</span>
                      <span>{money(single.taxTotal)}</span>
                    </div>
                    <div className="summary-row summary-muted">
                      <span>{t('Ongkir', 'Shipping')}</span>
                      <span>{t('Dihitung saat checkout', 'Calculated at checkout')}</span>
                    </div>
                    <div className="summary-row summary-total">
                      <span>{t('Estimasi total', 'Estimated total')}</span>
                      <span>{money(single.grandTotal)}</span>
                    </div>
                  </>
                ) : (
                  <>
                    {multi &&
                      groups.map((group) => (
                        <div key={group.key || 'other'} className="summary-row">
                          <span>{cartGroupLabel(group, lang)}</span>
                          <span>{money(groupSubtotal(group))}</span>
                        </div>
                      ))}
                    <div className="summary-row">
                      <span>Subtotal ({count} {t('produk', count === 1 ? 'product' : 'products')})</span>
                      <span>{money(allSubtotal)}</span>
                    </div>
                    <div className="summary-row summary-muted">
                      <span>{t('Ongkir, pajak & biaya', 'Shipping, tax & fees')}</span>
                      <span>{t('Dihitung saat checkout', 'Calculated at checkout')}</span>
                    </div>
                    <div className="summary-row summary-total">
                      <span>{t('Estimasi subtotal', 'Estimated subtotal')}</span>
                      <span>{quoting ? '…' : money(allSubtotal)}</span>
                    </div>
                  </>
                )}
                {!multi && groups[0] && quoteErrors[groups[0].key] && <p className="form-error" role="alert">{quoteErrors[groups[0].key]}</p>}
                {!customer && authReady && (
                  <p className="form-note" style={{ marginTop: 10 }}>
                    {t('Masuk untuk melihat harga yang berlaku dan lanjut ke checkout.', 'Log in to see current pricing and continue to checkout.')}
                  </p>
                )}
                {multi ? (
                  <p className="form-note" style={{ marginTop: 14 }}>
                    {t('Pilih tombol checkout di setiap kategori.', 'Use the checkout button in each category.')}
                  </p>
                ) : (
                  <Link href={checkoutHref()} className="btn btn-solid btn-block" style={{ marginTop: 18 }}>
                    {customer ? t('Lanjut ke checkout', 'Proceed to checkout') : t('Masuk untuk checkout', 'Log in to check out')} <Icon name="arrow" />
                  </Link>
                )}
                <Link href="/catalog" className="link" style={{ marginTop: 16, justifyContent: 'center' }}>
                  {t('Lanjut belanja', 'Continue shopping')}
                </Link>
              </aside>
            </div>
          )}
        </div>
      </section>
    </>
  );
}
