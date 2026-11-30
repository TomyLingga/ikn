// Self-check for components/admin/cms/schema.ts boolean defaults (the repo has no FE test runner).
// Run from ikn-fe/: node scripts/check-cms-schema.mjs
// Regression (review 2026-11-30): a new customer_logos section was saved with show_logos = false because missing booleans
// ignored the field `default`. The two runtime imports of schema.ts are stubbed; the rest is the real module.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);
const ts = require('typescript');
const source = readFileSync(new URL('../components/admin/cms/schema.ts', import.meta.url), 'utf8');
const { outputText } = ts.transpileModule(source, { compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2020 } });
const stubs = {
  '@/lib/cms': { emptyI18n: () => ({ id: '', en: '' }) },
  '@/lib/media-frame': { toFrame: () => null },
};
const loaded = { exports: {} };
new Function('module', 'exports', 'require', outputText)(loaded, loaded.exports, (name) => {
  if (!(name in stubs)) throw new Error(`unexpected import ${name}`);
  return stubs[name];
});
const { defaultValue, normalizeContent, toPayload } = loaded.exports;

let checks = 0;
const eq = (actual, expected, label) => {
  assert.deepEqual(actual, expected, label);
  checks += 1;
};

const name = { id: 'x', en: 'x' };
const showLogos = { type: 'boolean', name, default: true };
const showCustomers = { type: 'boolean', name };
const breadcrumb = { type: 'boolean', name };
const fields = { show_logos: showLogos, show_customers: showCustomers, breadcrumb, layout: { type: 'select', name, options: { grid: 'Grid', marquee: 'Marquee' }, default: 'grid' } };

// "Add section" form: defaultValue per field.
eq(defaultValue(showLogos), true, 'default true');
eq(defaultValue(showCustomers), false, 'no default = false');
eq(defaultValue({ type: 'boolean', name, default: false }), false, 'default false');

// Editing a section whose content lacks the key (content saved before the field existed).
eq(normalizeContent(fields, {}).show_logos, true, 'missing key = default true');
eq(normalizeContent(fields, { show_logos: null }).show_logos, true, 'null = default true');
eq(normalizeContent(fields, {}).show_customers, false, 'missing key without default = false');
eq(normalizeContent(fields, {}).breadcrumb, false, 'breadcrumb missing = false');
eq(normalizeContent(fields, null).show_logos, true, 'no content at all');

// Explicit values always win over the default.
eq(normalizeContent(fields, { show_logos: false }).show_logos, false, 'explicit false kept');
eq(normalizeContent(fields, { show_logos: 0 }).show_logos, false, 'numeric 0 = false');
eq(normalizeContent(fields, { show_logos: '0' }).show_logos, false, "'0' = false");
eq(normalizeContent(fields, { show_logos: 'false' }).show_logos, false, "'false' = false");
eq(normalizeContent(fields, { show_customers: true }).show_customers, true, 'explicit true');
eq(normalizeContent(fields, { show_customers: '1' }).show_customers, true, "'1' = true");

// Payload sent to the API keeps the default for a fresh section and false when the admin turned it off.
eq(toPayload(fields, normalizeContent(fields, {})).show_logos, true, 'payload default');
eq(toPayload(fields, normalizeContent(fields, { show_logos: false })).show_logos, false, 'payload explicit false');

// Nested list items follow the same rule.
const listFields = { items: { type: 'list', name, fields: { new_tab: { type: 'boolean', name }, featured: { type: 'boolean', name, default: true } } } };
eq(normalizeContent(listFields, { items: [{}] }).items, [{ new_tab: false, featured: true }], 'list item defaults');

console.log(`check-cms-schema: ${checks} checks passed`);
