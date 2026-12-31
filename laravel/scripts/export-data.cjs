// Node manbalaridan (src/i18n.js, src/geo.js, src/catalog.js) PHP uchun JSON ma'lumot.
// Ishga tushirish: node laravel/scripts/export-data.js
const fs = require('node:fs');
const path = require('node:path');
const i18n = require('../../src/i18n');
const geo = require('../../src/geo');
const { CATALOG, REMOVED_ROOTS } = require('../../src/catalog');
const re = (x) => (x instanceof RegExp ? x.source : x);
const names = { country: {}, currency: {} };
for (const l of i18n.LANGS) {
  names.country[l] = Object.fromEntries(geo.COUNTRIES.map((c) => [c.code, geo.countryName(c.code, l)]));
  names.currency[l] = Object.fromEntries(geo.CURRENCIES.map((c) => [c.code, geo.currencyName(c.code, l)]));
}
// Narx formatlari: Intl.NumberFormat (narrowSymbol) natijalaridan namuna — PHP bir xil chiqarishi uchun
const money = require('../../src/lib/money');
const fmt = {};
for (const l of i18n.LANGS) {
  fmt[l] = {};
  fmt[l]._digits = new Intl.NumberFormat(i18n.byCode[l].locale, { useGrouping: false }).format(1234567890);
  for (const c of geo.CURRENCIES) fmt[l][c.code] = { a: money.formatAmount(1234567, c.code, l), b: money.formatAmount(1234.5, c.code, l), c: money.formatAmount(12.25, c.code, l) };
}
const legal = require('../../src/lib/legal');
const legalOut = { countries: legal.COUNTRIES, docs: legal.DOCS, required_docs: legal.REQUIRED_DOCS, spec: {} };
for (const cc of Object.keys(legal.COUNTRIES)) { legalOut.spec[cc] = {}; for (const l of i18n.LANGS) legalOut.spec[cc][l] = legal.spec(cc, l); }
// Hafta kunlari qisqa nomi (Intl, UTC): 0 = yakshanba
const weekdays = {};
for (const l of i18n.LANGS) {
  const f = new Intl.DateTimeFormat(i18n.byCode[l].locale || 'en-US', { weekday: 'short', timeZone: 'UTC' });
  weekdays[l] = [0, 1, 2, 3, 4, 5, 6].map((d) => f.format(new Date(Date.UTC(2023, 0, 1 + d))));
}
const out = {
  pages_defaults: require('../../src/lib/pages').DEFAULTS,
  weekdays,
  legal: legalOut,
  legal_fields: legal.FIELDS,
  money_fmt: fmt,
  languages: i18n.LANGUAGES,
  messages: i18n.MESSAGES,
  countries: geo.COUNTRIES.map((c) => ({ ...c, nsnPrefix: c.nsnPrefix ? re(c.nsnPrefix) : null })),
  currencies: geo.CURRENCIES,
  regions: geo.REGIONS,
  names,
  catalog: CATALOG,
  removed_roots: REMOVED_ROOTS,
};
const dst = path.join(__dirname, '..', 'resources', 'hemu', 'data.json');
fs.writeFileSync(dst, JSON.stringify(out));
console.log('ok', dst, fs.statSync(dst).size);
