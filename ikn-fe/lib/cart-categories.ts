// Satu kategori produk per pesanan (ASUMSI A-102): server menolak daftar item lintas kategori dengan 422
// MIXED_CATEGORIES, dan lintas pabrik asal dengan 422 MIXED_FACTORIES bila setting allowMultiFactoryOrders mati.
import type { I18n } from '@/lib/cms';
import type { CartItem } from '@/lib/types';

// ---------------------------------------------------------------------------------------------------------------
// Keranjang boleh berisi beberapa kategori; checkout satu kelompok sekaligus (permintaan pemilik 2026-11-30 sore).
// Kelompok = kategori, ditambah pabrik asal bila setting commerce `allowMultiFactoryOrders` mati (422 MIXED_FACTORIES).
// Item menyimpan kategori + pabrik saat ditambahkan; item lama dilengkapi CartProvider dari GET /catalog/products.
// Checkout memilih kelompok lewat `?category=<slug>[&factory=<kode>]` dan hanya menghapus item kelompok itu.

export interface CartGroup {
  /** `${categorySlug}` atau `${categorySlug}@${factoryCode}`; '' = kategori belum diketahui. */
  key: string;
  category: { slug: string; name: I18n } | null;
  factory: { code: string; name: I18n } | null;
  items: CartItem[];
}

export function cartGroupKey(categorySlug: string | null | undefined, factoryCode?: string | null): string {
  return factoryCode ? `${categorySlug || ''}@${factoryCode}` : categorySlug || '';
}

/** Kelompokkan item per kategori (+ pabrik bila `splitFactories`), urutan kemunculan pertama. */
export function groupCartItems(items: CartItem[], splitFactories: boolean): CartGroup[] {
  const groups = new Map<string, CartGroup>();
  for (const item of items) {
    const factory = splitFactories && item.factory ? { code: item.factory.code, name: item.factory.name } : null;
    const key = cartGroupKey(item.category?.slug, factory?.code);
    const group = groups.get(key) ?? { key, category: item.category ? { slug: item.category.slug, name: item.category.name } : null, factory, items: [] };
    group.items.push(item);
    groups.set(key, group);
  }
  return Array.from(groups.values());
}

/** Query string checkout untuk satu kelompok (tanpa `?`). */
export function cartGroupQuery(group: CartGroup): string {
  const params = new URLSearchParams();
  if (group.category?.slug) params.set('category', group.category.slug);
  if (group.factory?.code) params.set('factory', group.factory.code);
  return params.toString();
}

/** Kelompok yang cocok dengan `?category=&factory=`; null bila tidak ada yang cocok. */
export function findCartGroup(groups: CartGroup[], category: string | null, factory: string | null): CartGroup | null {
  if (!category && !factory) return null;
  return (
    groups.find((g) => (g.category?.slug ?? '') === (category ?? '') && (!factory || g.factory?.code === factory)) ??
    groups.find((g) => (g.category?.slug ?? '') === (category ?? '')) ??
    null
  );
}

/** Nama kelompok untuk judul/tombol: "Resiprene" atau "Aneka Barang Karet · Pabrik Tanjung Morawa". */
export function cartGroupLabel(group: CartGroup, lang: 'id' | 'en'): string {
  const category = group.category ? (lang === 'en' ? group.category.name.en || group.category.name.id : group.category.name.id || group.category.name.en) : lang === 'en' ? 'Other products' : 'Produk lain';
  if (!group.factory) return category;
  const factory = lang === 'en' ? group.factory.name.en || group.factory.name.id : group.factory.name.id || group.factory.name.en;
  return `${category} · ${factory}`;
}

// ---------------------------------------------------------------------------------------------------------------
// Kategori/pabrik item bisa basi: admin memindah produk ke kategori lain (atau pabrik lain) setelah produk masuk keranjang.
// Server lalu menolak quote/checkout kelompok itu dengan 422 MIXED_CATEGORIES / MIXED_FACTORIES; meta-nya memuat
// kategori/pabrik terbaru per item, jadi keranjang disusun ulang dari situ (CartProvider.regroupFromError).

export type GroupingConflictCode = 'MIXED_CATEGORIES' | 'MIXED_FACTORIES';

export interface GroupingConflict {
  kind: 'categories' | 'factories';
  items: CartItem[];
  /** true = pengelompokan berubah (perlu quote ulang); false = meta tidak mengubah apa pun (tampilkan galat). */
  changed: boolean;
  /** MIXED_FACTORIES selalu berarti server memisah per pabrik (berguna bila GET /commerce/config gagal dimuat). */
  splitFactories: boolean;
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function i18nName(value: unknown): I18n {
  if (isRecord(value)) return { id: String(value.id ?? ''), en: String(value.en ?? '') };
  if (typeof value === 'string') return { id: value, en: '' };
  return { id: '', en: '' };
}

export function isGroupingConflictCode(code: unknown): code is GroupingConflictCode {
  return code === 'MIXED_CATEGORIES' || code === 'MIXED_FACTORIES';
}

/**
 * Terapkan meta 422 MIXED_CATEGORIES (`categories[{id, slug, name, items[{productSlug}]}]`) atau MIXED_FACTORIES
 * (`factories[{code, name, items[{productSlug}]}]`) ke item keranjang. null bila kode lain.
 */
export function applyGroupingConflict(items: CartItem[], code: string, meta: unknown, splitFactories: boolean): GroupingConflict | null {
  if (!isGroupingConflictCode(code)) return null;
  const categories = code === 'MIXED_CATEGORIES';
  const list = isRecord(meta) ? meta[categories ? 'categories' : 'factories'] : null;
  const updates = new Map<string, Partial<CartItem>>();
  for (const group of Array.isArray(list) ? list : []) {
    if (!isRecord(group)) continue;
    let update: Partial<CartItem>;
    if (categories) {
      const slug = typeof group.slug === 'string' && group.slug ? group.slug : null;
      update = { category: slug ? { slug, name: i18nName(group.name) } : null };
      if (typeof group.id === 'number' && group.id > 0) update.categoryId = group.id;
    } else {
      const factoryCode = typeof group.code === 'string' && group.code ? group.code : null;
      update = { factory: factoryCode ? { code: factoryCode, name: i18nName(group.name) } : null };
    }
    for (const entry of Array.isArray(group.items) ? group.items : []) {
      if (isRecord(entry) && typeof entry.productSlug === 'string') updates.set(entry.productSlug, update);
    }
  }

  let changed = false;
  const next = items.map((item) => {
    const update = updates.get(item.slug);
    if (!update) return item;
    const before = categories ? item.category?.slug ?? null : item.factory?.code ?? null;
    const after = categories ? update.category?.slug ?? null : update.factory?.code ?? null;
    if (before !== after) changed = true;
    return { ...item, ...update };
  });
  const nextSplit = categories ? splitFactories : true;
  return { kind: categories ? 'categories' : 'factories', items: next, changed: changed || nextSplit !== splitFactories, splitFactories: nextSplit };
}
