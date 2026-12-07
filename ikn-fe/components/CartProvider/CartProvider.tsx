'use client';

// Keranjang belanja disimpan di localStorage (ASUMSI A-11); harga final selalu dari
// POST /cart/quote. Item menyimpan snapshot ringan produk (slug, nama, moq, harga efektif + mata uangnya).
// Mata uang item mengikuti pasar customer (ASUMSI A-86): bila customer yang login memakai mata uang lain
// (mis. item ditambah sebagai tamu dalam rupiah lalu login sebagai customer ekspor), keranjang di-quote ulang
// dan harga/mata uangnya ditimpa; item tanpa harga di mata uang itu dibuang dengan pemberitahuan sekali.
// Keranjang boleh berisi beberapa kategori (2026-11-30); `groups` = kelompok checkout (kategori, + pabrik bila setting
// `allowMultiFactoryOrders` mati). Quote selalu per kelompok agar tidak kena 422 MIXED_CATEGORIES/MIXED_FACTORIES.
// Kategori/pabrik item disegarkan dari server: item lama/tanpa data lewat GET /catalog/products/{slug}, `categoryId`
// dan pabrik dari tiap quote (kategori berubah = dimuat ulang), dan meta 422 MIXED_* lewat `regroupFromError`.
import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { useAuth } from '@/components/AuthProvider';
import { useLang } from '@/components/LanguageProvider';
import { toastWarn } from '@/components/Toast';
import { api, ApiError, fieldErrors } from '@/lib/api';
import { applyGroupingConflict, groupCartItems, type CartGroup } from '@/lib/cart-categories';
import { productPrice } from '@/lib/commerce';
import type { CartItem, CommerceConfig, Currency, Product, QuoteResult } from '@/lib/types';

interface CartContextValue {
  items: CartItem[];
  /** Tambah produk (qty dibulatkan ke atas minimal `moq`; ditolak bila tidak tersedia). */
  add: (product: Product, qty?: number) => boolean;
  updateQty: (slug: string, qty: number) => void;
  remove: (slug: string) => void;
  /** Hapus beberapa item sekaligus (mis. item satu kelompok setelah pesanan dibuat). */
  removeMany: (slugs: string[]) => void;
  clear: () => void;
  /** Salin harga/mata uang/pabrik/kategori item dari respons POST /cart/quote (halaman keranjang dan checkout). */
  syncQuote: (quote: QuoteResult) => void;
  /**
   * Galat quote/checkout 422 MIXED_CATEGORIES / MIXED_FACTORIES: kategori/pabrik item diperbarui dari meta server dan
   * keranjang disusun ulang (dengan pemberitahuan). true = keranjang berubah, cukup quote ulang; false = galat lain atau
   * meta tidak mengubah apa pun (tampilkan galatnya). Dibatasi agar tidak berputar bila server terus menolak.
   */
  regroupFromError: (err: unknown) => boolean;
  count: number;
  /** Estimasi subtotal dari harga saat item ditambahkan (bukan angka final). */
  subtotal: number;
  /** Mata uang item di keranjang (IDR bila kosong atau item lama). */
  currency: Currency;
  /** Pemberitahuan sekali setelah keranjang disesuaikan ke mata uang customer; null bila tidak ada. */
  notice: string | null;
  dismissNotice: () => void;
  ready: boolean;
  /** Kelompok checkout; lebih dari satu = setiap kelompok dipesan terpisah. */
  groups: CartGroup[];
  /** Setting commerce allowMultiFactoryOrders mati: kelompok juga dipisah per pabrik asal. */
  splitFactories: boolean;
}

const CartContext = createContext<CartContextValue | null>(null);
const KEY = 'ikn_cart';
const RETRY_LIMIT = 5;
const RETRY_DELAY_MS = 20000;
// GET /commerce/config dan GET /catalog/products/{slug} yang gagal (jaringan/server) dicoba lagi dengan jeda bertambah.
const LOAD_RETRY_LIMIT = 4;
const LOAD_RETRY_DELAY_MS = 5000;
// Paling banyak 3 penyusunan ulang dari 422 MIXED_* per menit; lebih dari itu galat ditampilkan apa adanya.
const REGROUP_LIMIT = 3;
const REGROUP_WINDOW_MS = 60000;

const categoryRef = (category: Product['category']): CartItem['category'] => (category ? { slug: category.slug, name: category.name } : null);
const factoryRef = (factory: Product['factory'] | null | undefined): CartItem['factory'] => (factory ? { code: factory.code, name: factory.name } : null);
/** Batas jumlah di keranjang: stok tersedia; null untuk produk yang dibuat sesuai pesanan. */
const stockLimit = (product: Pick<Product, 'stockStatus' | 'available'>): number | null =>
  product.stockStatus === 'made_to_order' ? null : Math.max(0, Math.floor(product.available || 0));

/** Produk boleh dimasukkan keranjang: harga tetap di mata uang pengunjung, published, dan stok tersedia. */
export function isSellable(product: Pick<Product, 'priceMode' | 'available' | 'stockStatus' | 'currency' | 'price' | 'promoPrice' | 'effectivePrice' | 'priceUsd'>): boolean {
  if (product.priceMode !== 'fixed') return false;
  if (productPrice(product).amount == null) return false;
  if (product.stockStatus === 'made_to_order') return true;
  return product.stockStatus === 'in_stock' && product.available > 0;
}

function toCartItem(product: Product, qty: number): CartItem {
  const price = productPrice(product);
  return {
    productId: product.id,
    slug: product.slug,
    code: product.code,
    name: product.name,
    unit: product.unit,
    image: product.image ?? product.images?.[0]?.url ?? null,
    qty,
    moq: Math.max(1, product.moq || 1),
    unitPrice: price.amount,
    currency: price.currency,
    category: categoryRef(product.category),
    factory: factoryRef(product.factory),
    maxQty: stockLimit(product),
  };
}

function isCartItem(value: unknown): value is CartItem {
  if (!value || typeof value !== 'object') return false;
  const v = value as Record<string, unknown>;
  return typeof v.slug === 'string' && typeof v.qty === 'number' && typeof v.productId === 'number' && !!v.name && typeof v.name === 'object';
}

/** Item dari penyimpanan lama belum punya `currency`: dianggap rupiah. */
function normalizeItem(item: CartItem): CartItem {
  return { ...item, currency: item.currency === 'USD' ? 'USD' : 'IDR' };
}

export function CartProvider({ children }: { children: ReactNode }) {
  const { customer } = useAuth();
  const { lang } = useLang();
  const [items, setItems] = useState<CartItem[]>([]);
  const [ready, setReady] = useState(false);
  const [notice, setNotice] = useState<string | null>(null);
  const converting = useRef(false);
  // Quote ulang mata uang yang gagal karena jaringan/server dicoba lagi dengan jeda (maks. RETRY_LIMIT kali per sesi).
  const [retryTick, setRetryTick] = useState(0);
  const retries = useRef(0);
  const [splitFactories, setSplitFactories] = useState(false);
  const itemsRef = useRef<CartItem[]>([]);
  const langRef = useRef(lang);
  langRef.current = lang;
  const splitRef = useRef(false);
  const regroupTimes = useRef<number[]>([]);
  // Penyegaran kategori/pabrik per slug: sedang berjalan, dan categoryId terakhir yang sudah disegarkan (cegah putaran).
  const refreshing = useRef(new Set<string>());
  const refreshedFor = useRef(new Map<string, number>());
  const refreshAttempts = useRef(0);
  const [refreshTick, setRefreshTick] = useState(0);

  useEffect(() => {
    itemsRef.current = items;
  }, [items]);
  useEffect(() => {
    splitRef.current = splitFactories;
  }, [splitFactories]);

  // Setting publik: pesanan dua pabrik diizinkan? (bawaan ya). Gagal dimuat = dicoba lagi beberapa kali; sementara itu
  // dianggap diizinkan, dan 422 MIXED_FACTORIES dari server tetap menyusun ulang keranjang per pabrik (regroupFromError).
  useEffect(() => {
    let active = true;
    let timer: number | undefined;
    let attempt = 0;
    const load = () => {
      api<CommerceConfig>('/commerce/config')
        .then((config) => {
          if (active) setSplitFactories(config.allowMultiFactoryOrders === false);
        })
        .catch(() => {
          if (!active || attempt >= LOAD_RETRY_LIMIT) return;
          attempt += 1;
          timer = window.setTimeout(load, LOAD_RETRY_DELAY_MS * attempt);
        });
    };
    load();
    return () => {
      active = false;
      if (timer !== undefined) window.clearTimeout(timer);
    };
  }, []);

  const regroupNotice = useCallback(
    (kind: 'categories' | 'factories') =>
      kind === 'categories'
        ? lang === 'en'
          ? 'Some products changed category, so your cart has been regrouped.'
          : 'Kategori beberapa produk berubah, keranjang sudah disusun ulang.'
        : lang === 'en'
          ? 'Products from different factories are ordered separately, so your cart has been regrouped.'
          : 'Produk dari pabrik asal yang berbeda dipesan terpisah, keranjang sudah disusun ulang.',
    [lang],
  );

  // Muat ulang kategori + pabrik item dari GET /catalog/products/{slug} (bukan satu halaman katalog berisi 100 produk).
  // 404 = produk tidak terbit lagi: kategori/pabrik dianggap tidak diketahui (null); quote akan menolak item itu.
  const refreshItems = useCallback(
    (slugs: string[]) => {
      const todo = Array.from(new Set(slugs)).filter((slug) => !refreshing.current.has(slug));
      if (todo.length === 0) return;
      todo.forEach((slug) => refreshing.current.add(slug));
      void Promise.all(
        todo.map((slug) =>
          api<Product>(`/catalog/products/${encodeURIComponent(slug)}`)
            .then((product) => ({ slug, product, gone: false }))
            .catch((err) => ({ slug, product: null, gone: err instanceof ApiError && err.status === 404 })),
        ),
      ).then((results) => {
        todo.forEach((slug) => refreshing.current.delete(slug));
        const found = new Map(results.filter((r) => r.product).map((r) => [r.slug, r.product as Product]));
        const gone = new Set(results.filter((r) => r.gone).map((r) => r.slug));
        const failed = results.some((r) => !r.product && !r.gone);
        // Item yang kategorinya sudah diketahui lalu berganti = keranjang tersusun ulang; beri tahu customer.
        const regrouped = itemsRef.current.some((item) => {
          const product = found.get(item.slug);
          return !!product && item.category !== undefined && (item.category?.slug ?? null) !== (product.category?.slug ?? null);
        });
        setItems((prev) =>
          prev.map((item) => {
            const product = found.get(item.slug);
            if (product) return { ...item, category: categoryRef(product.category), factory: factoryRef(product.factory), maxQty: stockLimit(product) };
            if (gone.has(item.slug)) return { ...item, category: item.category ?? null, factory: item.factory ?? null };
            return item;
          }),
        );
        if (regrouped) setNotice(regroupNotice('categories'));
        if (failed && refreshAttempts.current < LOAD_RETRY_LIMIT) {
          refreshAttempts.current += 1;
          window.setTimeout(() => setRefreshTick((n) => n + 1), LOAD_RETRY_DELAY_MS * refreshAttempts.current);
        }
      });
    },
    [regroupNotice],
  );

  useEffect(() => {
    try {
      const raw = localStorage.getItem(KEY);
      if (raw) {
        const parsed = JSON.parse(raw);
        // Buang item dari format keranjang lama (sebelum phase e-commerce).
        if (Array.isArray(parsed)) setItems(parsed.filter(isCartItem).map(normalizeItem));
      }
    } catch {}
    setReady(true);
  }, []);

  useEffect(() => {
    if (!ready) return;
    try {
      localStorage.setItem(KEY, JSON.stringify(items));
    } catch {}
  }, [items, ready]);

  const add = useCallback((product: Product, qty = 1): boolean => {
    if (!isSellable(product)) return false;
    const moq = Math.max(1, product.moq || 1);
    const wanted = Math.max(moq, Math.floor(qty) || moq);
    // Jumlah di keranjang (yang sudah ada + yang ditambahkan) tidak boleh melebihi stok tersedia.
    const limit = stockLimit(product);
    const inCart = itemsRef.current.find((i) => i.slug === product.slug)?.qty ?? 0;
    const total = limit === null ? inCart + wanted : Math.min(inCart + wanted, limit);
    const unit = product.unit || '';
    if (limit !== null && (total <= inCart || total < moq)) {
      toastWarn(
        langRef.current === 'en' ? 'Cannot add more than the available stock' : 'Tidak bisa menambah melebihi stok',
        langRef.current === 'en'
          ? `Available: ${limit.toLocaleString('en-US')} ${unit}${inCart ? `, ${inCart.toLocaleString('en-US')} already in your cart` : ''}.`
          : `Stok tersedia ${limit.toLocaleString('id-ID')} ${unit}${inCart ? `, ${inCart.toLocaleString('id-ID')} sudah ada di keranjang` : ''}.`,
      );
      return false;
    }
    if (total < inCart + wanted) {
      toastWarn(
        langRef.current === 'en' ? 'Quantity adjusted to the available stock' : 'Jumlah disesuaikan dengan stok',
        langRef.current === 'en' ? `Your cart now holds ${total.toLocaleString('en-US')} ${unit}, the stock available.` : `Keranjang kini berisi ${total.toLocaleString('id-ID')} ${unit}, sesuai stok tersedia.`,
      );
    }
    // Ref diperbarui seketika agar dua klik beruntun tidak sama-sama membaca jumlah lama.
    const prev = itemsRef.current;
    const nextItems = prev.some((i) => i.slug === product.slug)
      ? prev.map((i) => (i.slug === product.slug ? toCartItem(product, total) : i))
      : [...prev, toCartItem(product, total)];
    itemsRef.current = nextItems;
    setItems(nextItems);
    return true;
  }, []);

  const updateQty = useCallback((slug: string, qty: number) => {
    const current = itemsRef.current.find((i) => i.slug === slug);
    const wanted = Math.max(current?.moq || 1, Math.floor(qty) || 0);
    // Batas stok (item lama tanpa maxQty belum dibatasi sampai datanya dimuat ulang).
    const limit = current?.maxQty ?? null;
    const next = limit === null ? wanted : Math.min(wanted, Math.max(current?.moq || 1, limit));
    if (current && next < wanted) {
      toastWarn(
        langRef.current === 'en' ? 'Cannot exceed the available stock' : 'Tidak bisa melebihi stok',
        langRef.current === 'en' ? `Available: ${Number(limit).toLocaleString('en-US')} ${current.unit}.` : `Stok tersedia ${Number(limit).toLocaleString('id-ID')} ${current.unit}.`,
      );
    }
    const nextItems = itemsRef.current.map((i) => (i.slug === slug ? { ...i, qty: next } : i));
    itemsRef.current = nextItems;
    setItems(nextItems);
  }, []);

  const remove = useCallback((slug: string) => {
    setItems((prev) => prev.filter((i) => i.slug !== slug));
  }, []);

  const removeMany = useCallback((slugs: string[]) => {
    const drop = new Set(slugs);
    setItems((prev) => prev.filter((i) => !drop.has(i.slug)));
  }, []);

  const clear = useCallback(() => setItems([]), []);

  // Item lama (sebelum kategori/pabrik disimpan di keranjang) dilengkapi per produk; gagal jaringan = dicoba lagi.
  const missingKey = items.filter((i) => i.category === undefined || i.factory === undefined || i.maxQty === undefined).map((i) => i.slug).join('|');
  useEffect(() => {
    if (!ready || !missingKey) return;
    refreshItems(missingKey.split('|'));
  }, [ready, missingKey, refreshTick, refreshItems]);

  const syncQuote = useCallback(
    (quote: QuoteResult) => {
      const currency: Currency = quote.currency === 'USD' ? 'USD' : 'IDR';
      const lineOf = (slug: string) => quote.items.find((q) => q.productSlug === slug);
      // categoryId quote berbeda dari yang terakhir tercatat (atau kategori item belum diketahui) = produk dipindah
      // kategori: muat ulang slug/nama kategorinya. Sekali per (slug, categoryId) agar tidak berputar.
      const stale = itemsRef.current
        .filter((item) => {
          const id = lineOf(item.slug)?.categoryId;
          if (typeof id !== 'number' || id <= 0 || refreshedFor.current.get(item.slug) === id) return false;
          return (item.categoryId !== undefined && item.categoryId !== id) || item.category === null;
        })
        .map((item) => item.slug);
      stale.forEach((slug) => refreshedFor.current.set(slug, lineOf(slug)?.categoryId ?? 0));

      setItems((prev) => {
        let changed = false;
        const next = prev.map((item) => {
          const line = lineOf(item.slug);
          if (!line) return item;
          let updated = item;
          if (item.unitPrice !== line.unitPrice || item.currency !== currency) updated = { ...updated, unitPrice: line.unitPrice, currency };
          // Pabrik asal efektif dari server (A-90) menggantikan snapshot saat item ditambahkan.
          if (line.factory !== undefined && (item.factory?.code ?? null) !== (line.factory?.code ?? null)) updated = { ...updated, factory: factoryRef(line.factory) };
          if (typeof line.categoryId === 'number' && line.categoryId > 0 && item.categoryId !== line.categoryId) updated = { ...updated, categoryId: line.categoryId };
          if (updated !== item) changed = true;
          return updated;
        });
        return changed ? next : prev;
      });
      if (stale.length > 0) refreshItems(stale);
    },
    [refreshItems],
  );

  const regroupFromError = useCallback(
    (err: unknown): boolean => {
      if (!(err instanceof ApiError) || err.status !== 422) return false;
      const result = applyGroupingConflict(itemsRef.current, err.code, err.meta, splitRef.current);
      if (!result || !result.changed) return false;
      const now = Date.now();
      regroupTimes.current = regroupTimes.current.filter((t) => now - t < REGROUP_WINDOW_MS);
      if (regroupTimes.current.length >= REGROUP_LIMIT) return false;
      regroupTimes.current.push(now);
      itemsRef.current = result.items;
      setItems((prev) => applyGroupingConflict(prev, err.code, err.meta, splitRef.current)?.items ?? prev);
      if (result.splitFactories && !splitRef.current) {
        splitRef.current = true;
        setSplitFactories(true);
      }
      setNotice(regroupNotice(result.kind));
      return true;
    },
    [regroupNotice],
  );

  const dismissNotice = useCallback(() => setNotice(null), []);

  // Mata uang customer yang login berbeda dari item keranjang → quote ulang dan timpa harga (ASUMSI A-86).
  const target: Currency | null = customer?.status === 'active' ? (customer.currency === 'USD' ? 'USD' : 'IDR') : null;
  const staleKey = target ? items.filter((i) => i.currency !== target).map((i) => i.slug).join('|') : '';
  useEffect(() => {
    if (!ready || !target || !staleKey || converting.current) return;
    converting.current = true;
    // Quote per kelompok checkout (keranjang boleh multi kategori); galat item dipetakan ke slug kelompoknya.
    const groupList = groupCartItems(items, splitFactories);
    Promise.all(
      groupList.map((group) =>
        api<QuoteResult>('/cart/quote', { method: 'POST', body: { items: group.items.map((i) => ({ productSlug: i.slug, qty: i.qty })) } }).catch((err) => {
          throw { err, group };
        }),
      ),
    )
      .then((quotes) => {
        retries.current = 0;
        quotes.forEach(syncQuote);
        setNotice(
          lang === 'en'
            ? `Cart prices were updated to ${target} to match your account.`
            : `Harga keranjang disesuaikan ke ${target} sesuai akun Anda.`,
        );
      })
      .catch((failure: { err?: unknown; group?: CartGroup } | undefined) => {
        const err = failure?.err;
        const group = failure?.group;
        // Kategori/pabrik item basi (422 MIXED_*): keranjang disusun ulang, lalu quote ulang mata uang per kelompok baru.
        if (regroupFromError(err)) {
          window.setTimeout(() => setRetryTick((n) => n + 1), 0);
          return;
        }
        // 422 items.N.productSlug: produk tidak bisa dijual di mata uang customer (tanpa harga USD, harga minta penawaran,
        // atau sudah tidak ada) → dibuang dengan pesan server; sisanya di-quote ulang pada putaran berikutnya.
        // Galat qty (items.N.qty) atau jaringan/server tidak membuang apa pun.
        const errors = fieldErrors(err);
        const bad = Object.keys(errors)
          .map((key) => key.match(/^items\.(\d+)\.productSlug$/)?.[1])
          .filter((idx): idx is string => idx !== undefined)
          .map(Number);
        if (bad.length > 0) {
          const message = errors[`items.${bad[0]}.productSlug`];
          const badSlugs = new Set(bad.map((index) => group?.items[index]?.slug).filter(Boolean));
          setItems((prev) => prev.filter((item) => !badSlugs.has(item.slug)));
          setNotice(
            message
              ? lang === 'en'
                ? `Removed from your cart: ${message}`
                : `Dihapus dari keranjang: ${message}`
              : lang === 'en'
                ? `${bad.length} item(s) without a ${target} price were removed from your cart.`
                : `${bad.length} item tanpa harga ${target} dihapus dari keranjang.`,
          );
        } else if (retries.current < RETRY_LIMIT) {
          // Item dan mata uangnya dibiarkan apa adanya (tidak ada harga null yang tampil "USD 0.00"); coba lagi nanti.
          retries.current += 1;
          window.setTimeout(() => setRetryTick((n) => n + 1), RETRY_DELAY_MS);
        }
      })
      .finally(() => {
        converting.current = false;
      });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [ready, target, staleKey, retryTick]);

  const value = useMemo<CartContextValue>(() => {
    // Badge = number of distinct products in the cart, not the summed quantity (25 kg Resiprene counts as 1).
    const count = items.length;
    const subtotal = items.reduce((n, i) => n + (i.unitPrice || 0) * i.qty, 0);
    const currency: Currency = items.find((i) => i.currency === 'USD') ? 'USD' : 'IDR';
    const groups = groupCartItems(items, splitFactories);
    return { items, add, updateQty, remove, removeMany, clear, syncQuote, regroupFromError, count, subtotal, currency, notice, dismissNotice, ready, groups, splitFactories };
  }, [items, add, updateQty, remove, removeMany, clear, syncQuote, regroupFromError, notice, dismissNotice, ready, splitFactories]);

  return <CartContext.Provider value={value}>{children}</CartContext.Provider>;
}

export function useCart(): CartContextValue {
  const ctx = useContext(CartContext);
  if (!ctx) {
    // Fallback aman jika dipakai di luar provider (mis. saat prerender)
    return {
      items: [],
      add: () => false,
      updateQty: () => {},
      remove: () => {},
      removeMany: () => {},
      clear: () => {},
      syncQuote: () => {},
      regroupFromError: () => false,
      count: 0,
      subtotal: 0,
      currency: 'IDR',
      notice: null,
      dismissNotice: () => {},
      ready: false,
      groups: [],
      splitFactories: false,
    };
  }
  return ctx;
}
