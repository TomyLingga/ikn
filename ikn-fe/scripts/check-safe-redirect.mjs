// Self-check for lib/safe-redirect.ts (the repo has no FE test runner). Run from ikn-fe/: node scripts/check-safe-redirect.mjs
// Transpiles the TypeScript source with the installed `typescript` package, then asserts open-redirect attack strings are
// rejected and ordinary internal paths pass. Also checks how the WHATWG URL parser (same as the browser) resolves the
// accepted values: every accepted value must stay on the base origin.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);
const ts = require('typescript');
const source = readFileSync(new URL('../lib/safe-redirect.ts', import.meta.url), 'utf8');
const { outputText } = ts.transpileModule(source, { compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2020 } });
const loaded = { exports: {} };
new Function('module', 'exports', outputText)(loaded, loaded.exports);
const { safeRedirect, safeRedirectPath } = loaded.exports;

const ORIGIN = 'https://www.ptikn.example';
let checks = 0;
const eq = (actual, expected, label) => {
  assert.deepEqual(actual, expected, label);
  checks += 1;
};

// Attack strings: none may pass, with any admin rule.
const attacks = [
  '//evil.com',
  '///evil.com',
  '/\\evil.com',
  '\\\\evil.com',
  '\\/evil.com',
  '/\t/evil.com',
  '/\n/evil.com',
  '/\r/evil.com',
  '\t//evil.com',
  ' /evil',
  '/ /evil.com',
  '/%5Cevil.com',
  '/%5cevil.com',
  '/%09/evil.com',
  '/%0A/evil.com',
  '/%2F%2Fevil.com',
  '/%2f/evil.com',
  '/%252F%252Fevil.com',
  '/%25252F%25252Fevil.com',
  '/%E0%A4%A',
  'https://evil.com',
  'http:evil.com',
  'javascript:alert(1)',
  'JavaScript:alert(1)',
  'data:text/html,hi',
  'evil.com',
  './dashboard',
  '../dashboard',
  '',
  '/\u2028/evil.com',
  '/\u00a0/evil.com',
  '/\ufeff/evil.com',
  '/\u0000/evil.com',
  '/x'.repeat(1100),
];
for (const value of attacks) {
  for (const admin of ['deny', 'allow', 'only']) {
    eq(safeRedirectPath(value, { admin, origin: ORIGIN }), null, `reject ${JSON.stringify(value)} (${admin})`);
  }
  eq(safeRedirect(value, '/dashboard', { origin: ORIGIN }), '/dashboard', `fallback ${JSON.stringify(value)}`);
}
eq(safeRedirectPath(null), null, 'null');
eq(safeRedirectPath(undefined), null, 'undefined');

// The reported bug: the old check accepted these and the browser resolved them off-site.
eq(new URL('/\\evil.com', `${ORIGIN}/`).origin, 'https://evil.com', 'parser: /\\ is //');
eq(new URL('/\t/evil.com', `${ORIGIN}/`).origin, 'https://evil.com', 'parser: tab is stripped');

// Valid internal paths pass unchanged (normalised by the URL parser).
const valid = [
  ['/dashboard', '/dashboard'],
  ['/dashboard/pesanan/INV-1?placed=1', '/dashboard/pesanan/INV-1?placed=1'],
  ['/checkout?category=resiprene&factory=TM', '/checkout?category=resiprene&factory=TM'],
  ['/catalog?q=karet%20alam#hasil', '/catalog?q=karet%20alam#hasil'],
  ['/produk/resiprene-35', '/produk/resiprene-35'],
  ['/dashboard/./pesanan', '/dashboard/pesanan'],
  ['/a/../dashboard', '/dashboard'],
  ['/change-password?next=%2Fdashboard', '/change-password?next=%2Fdashboard'],
];
for (const [value, expected] of valid) {
  eq(safeRedirectPath(value, { origin: ORIGIN }), expected, `accept ${value}`);
  eq(new URL(expected, `${ORIGIN}/`).origin, ORIGIN, `same origin ${value}`);
}
// A single encoded slash inside a segment is not an open redirect: allowed.
eq(safeRedirectPath('/checkout/success/INV%2F1', { origin: ORIGIN }), '/checkout/success/INV%2F1', 'encoded slash in a segment');

// Admin rule.
eq(safeRedirectPath('/admin', { origin: ORIGIN }), null, 'admin denied by default');
eq(safeRedirectPath('/admin/orders', { admin: 'deny', origin: ORIGIN }), null, 'admin sub denied');
eq(safeRedirectPath('/ADMIN/orders', { admin: 'deny', origin: ORIGIN }), null, 'admin case-insensitive');
eq(safeRedirectPath('/%61dmin/orders', { admin: 'deny', origin: ORIGIN }), null, 'admin percent-encoded');
eq(safeRedirectPath('/dashboard/../admin', { admin: 'deny', origin: ORIGIN }), null, 'admin via dot segments');
eq(safeRedirectPath('/%2e%2e/admin', { admin: 'deny', origin: ORIGIN }), null, 'admin via encoded dot segments');
eq(safeRedirectPath('/administrasi', { admin: 'deny', origin: ORIGIN }), '/administrasi', 'prefix only per segment');
eq(safeRedirectPath('/admin/orders?status=paid', { admin: 'only', origin: ORIGIN }), '/admin/orders?status=paid', 'admin only accepts admin');
eq(safeRedirectPath('/dashboard', { admin: 'only', origin: ORIGIN }), null, 'admin only rejects customer path');
eq(safeRedirect('/dashboard', '/admin', { admin: 'only', origin: ORIGIN }), '/admin', 'admin fallback');
eq(safeRedirectPath('/admin', { admin: 'allow', origin: ORIGIN }), '/admin', 'allow both');
eq(safeRedirectPath('/dashboard', { admin: 'allow', origin: ORIGIN }), '/dashboard', 'allow both (customer)');

// Exclude list (change-password must not send the user back to itself).
eq(safeRedirectPath('/change-password', { exclude: ['/change-password'], origin: ORIGIN }), null, 'exclude exact');
eq(safeRedirectPath('/change-password?next=/x', { exclude: ['/change-password'], origin: ORIGIN }), null, 'exclude with query');
eq(safeRedirectPath('/change-password-help', { exclude: ['/change-password'], origin: ORIGIN }), '/change-password-help', 'exclude per segment');

// Without an explicit origin (Node has no window): a fixed base is used and relative paths still pass.
eq(safeRedirectPath('/dashboard'), '/dashboard', 'server base');
eq(safeRedirectPath('//evil.com'), null, 'server base rejects');

console.log(`check-safe-redirect: ${checks} checks passed`);
