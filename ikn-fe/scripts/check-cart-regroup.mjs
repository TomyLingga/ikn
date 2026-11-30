// Self-check for lib/cart-categories.ts regrouping (the repo has no FE test runner). Run from ikn-fe/: node scripts/check-cart-regroup.mjs
// Regression (review 2026-11-30): a product moved to another category (or factory) after it was carted made the group
// quote/checkout fail with 422 MIXED_CATEGORIES/MIXED_FACTORIES forever. CartProvider.regroupFromError applies the
// 422 meta through applyGroupingConflict; this script checks the pure part.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);
const ts = require('typescript');
const source = readFileSync(new URL('../lib/cart-categories.ts', import.meta.url), 'utf8');
const { outputText } = ts.transpileModule(source, { compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2020 } });
const loaded = { exports: {} };
new Function('module', 'exports', 'require', outputText)(loaded, loaded.exports, (name) => {
  throw new Error(`unexpected runtime import ${name}`);
});
const { applyGroupingConflict, groupCartItems } = loaded.exports;

let checks = 0;
const eq = (actual, expected, label) => {
  assert.deepEqual(actual, expected, label);
  checks += 1;
};

const n = (id) => ({ id, en: id });
const resiprene = { slug: 'resiprene', name: n('Resiprene') };
const rubber = { slug: 'rubber-articles', name: n('Aneka Barang Karet') };
const tm = { code: 'TM', name: n('Tanjung Morawa') };
const bl = { code: 'BL', name: n('Belawan') };
const item = (slug, category, factory) => ({ productId: 1, slug, code: slug, name: n(slug), unit: 'kg', image: null, qty: 1, moq: 1, unitPrice: 100, currency: 'IDR', category, factory });
const keys = (items, split) => groupCartItems(items, split).map((g) => `${g.key}:${g.items.map((i) => i.slug).join(',')}`);

// Cart thinks both products are Resiprene; the admin moved "sarung" to rubber articles.
const cart = [item('resiprene-35', resiprene, tm), item('sarung', resiprene, tm)];
eq(keys(cart, false), ['resiprene:resiprene-35,sarung'], 'stale: one group');
const mixedCategories = {
  categories: [
    { id: 1, slug: 'resiprene', name: n('Resiprene'), items: [{ productSlug: 'resiprene-35', name: n('R35') }] },
    { id: 2, slug: 'rubber-articles', name: n('Aneka Barang Karet'), items: [{ productSlug: 'sarung', name: n('Sarung') }] },
  ],
};
const fixed = applyGroupingConflict(cart, 'MIXED_CATEGORIES', mixedCategories, false);
eq(fixed.kind, 'categories', 'kind');
eq(fixed.changed, true, 'changed');
eq(fixed.splitFactories, false, 'categories do not toggle the factory split');
eq(keys(fixed.items, false), ['resiprene:resiprene-35', 'rubber-articles:sarung'], 'regrouped by category');
eq(fixed.items[1].category, rubber, 'new category ref');
eq(fixed.items[1].categoryId, 2, 'category id recorded');
eq(fixed.items[0].qty, 1, 'other fields kept');

// Same meta again (server keeps refusing): nothing changes, so the caller shows the error instead of looping.
eq(applyGroupingConflict(fixed.items, 'MIXED_CATEGORIES', mixedCategories, false).changed, false, 'no loop on repeat');

// Items whose category was unknown (product missing from the old 100-item catalog page) get one from the meta.
const unknown = [item('a', null, null), item('b', null, null)];
eq(keys(unknown, false), [':a,b'], 'unknown category = one "other products" group');
const learned = applyGroupingConflict(
  unknown,
  'MIXED_CATEGORIES',
  { categories: [{ id: 1, slug: 'resiprene', name: n('Resiprene'), items: [{ productSlug: 'a' }] }, { id: 2, slug: 'rubber-articles', name: n('Aneka'), items: [{ productSlug: 'b' }] }] },
  false,
);
eq(keys(learned.items, false), ['resiprene:a', 'rubber-articles:b'], 'unknown categories learned');

// MIXED_FACTORIES while the config said multi-factory orders are allowed (or /commerce/config failed to load).
const sameCategory = [item('x', rubber, tm), item('y', rubber, tm)];
const mixedFactories = {
  factories: [
    { id: 1, code: 'TM', name: n('Tanjung Morawa'), items: [{ productSlug: 'x' }] },
    { id: 2, code: 'BL', name: n('Belawan'), items: [{ productSlug: 'y' }] },
  ],
};
const split = applyGroupingConflict(sameCategory, 'MIXED_FACTORIES', mixedFactories, false);
eq(split.kind, 'factories', 'factory kind');
eq(split.splitFactories, true, 'turns the factory split on');
eq(split.changed, true, 'changed');
eq(split.items[1].factory, bl, 'factory updated');
eq(keys(split.items, true), ['rubber-articles@TM:x', 'rubber-articles@BL:y'], 'regrouped by factory');
eq(applyGroupingConflict(split.items, 'MIXED_FACTORIES', mixedFactories, true).changed, false, 'factory repeat = no loop');

// Split already on, only the factory snapshot was stale.
const staleFactory = [item('x', rubber, tm), item('y', rubber, tm)];
eq(keys(applyGroupingConflict(staleFactory, 'MIXED_FACTORIES', mixedFactories, true).items, true), ['rubber-articles@TM:x', 'rubber-articles@BL:y'], 'stale factory');

// Other errors and malformed meta.
eq(applyGroupingConflict(cart, 'INSUFFICIENT_STOCK', {}, false), null, 'other code');
eq(applyGroupingConflict(cart, 'MIXED_CATEGORIES', null, false).changed, false, 'no meta');
eq(applyGroupingConflict(cart, 'MIXED_CATEGORIES', { categories: 'x' }, false).changed, false, 'bad meta');
eq(applyGroupingConflict(cart, 'MIXED_CATEGORIES', { categories: [{ slug: 'resiprene', items: [{ productSlug: 'not-in-cart' }] }] }, false).changed, false, 'unknown slug');

console.log(`check-cart-regroup: ${checks} checks passed`);
