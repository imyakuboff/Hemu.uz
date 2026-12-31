const { test, before, after } = require('node:test');
const assert = require('node:assert/strict');
const crypto = require('node:crypto');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');

const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'hemu-feat-'));
process.env.NODE_ENV = 'test';
const { setConfig } = require('./_server');
process.env.PROMO_TOP = '1'; // TOP paketlari ham sinovdan o'tadi
process.env.LISTING_MODERATION = '1'; // moderatsiya oqimi sinovdan o'tadi
process.env.DB_FILE = path.join(tmp, 'test.db');
process.env.UPLOAD_DIR = path.join(tmp, 'uploads');
process.env.OTP_DEV_ECHO = '1';
process.env.PAYMENTS_DEV = '1';
process.env.CLICK_SERVICE_ID = '111';
process.env.CLICK_MERCHANT_ID = '222';
process.env.CLICK_SECRET_KEY = 'click-secret';
process.env.PAYME_MERCHANT_ID = 'pm-merchant';
process.env.PAYME_KEY = 'payme-key';
process.env.FREE_LISTING_LIMIT = '1';

const db = require('../src/db');
const { seed } = require('../seed');
const { boot } = require('../src/server');

let server;
let base;
const S = {};
const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', 'base64');

async function api(method, url, { token, body, lang = 'ru', currency, form, headers = {} } = {}) {
  const h = { 'X-Lang': lang, ...headers };
  if (token) h.Authorization = `Bearer ${token}`;
  if (currency) h['X-Currency'] = currency;
  let payload;
  if (form) payload = form;
  else if (body !== undefined) { h['Content-Type'] = 'application/json'; payload = JSON.stringify(body); }
  const res = await fetch(base + url, { method, headers: h, body: payload });
  const text = await res.text();
  let json = null;
  try { json = JSON.parse(text); } catch { json = text; }
  return { status: res.status, body: json, headers: res.headers };
}

async function login(phone) {
  const r1 = await api('POST', '/api/v1/auth/otp/request', { body: { phone } });
  const r2 = await api('POST', '/api/v1/auth/otp/verify', { body: { phone, code: r1.body.dev_code, name: 'Test' } });
  return r2.body;
}

before(async () => {
  seed(process.env.DB_FILE);
  db.close();
  server = await require('./_server').start(process.env.DB_FILE);
  base = server.base;
  S.seller = await login('+998901234567');
  S.buyer = await login('+998907654321');
  S.admin = await login('+998900000001');
  S.kz = await login('+77015550011');
});

after(() => {
  server.close();
  db.close();
  fs.rmSync(tmp, { recursive: true, force: true });
});

test("reklama: VIP/GOLD/PREMIUM, sinov to'lovi, VIP birinchi o'rinda, tarif krediti", async () => {
  const pk = await api('GET', '/api/v1/promo/packages', { token: S.seller.token, currency: 'UZS' });
  // Kompaniya: 3 ta biznes darajasi + 3 ta TOP paketi
  assert.equal(pk.body.is_company, true);
  assert.deepEqual(pk.body.items.map((x) => x.id), ['vip', 'gold', 'premium', 'top', 'highlight', 'combo']);
  assert.equal(pk.body.items[0].place, 'Самые верхние места в поиске и каталоге');
  assert.ok(pk.body.providers.some((p) => p.id === 'click') && pk.body.providers.some((p) => p.id === 'payme'));
  const mine = await api('GET', '/api/v1/my/listings?status=active', { token: S.seller.token });
  const target = mine.body.items.find((x) => !x.promoted && !x.tier);
  const p = await api('POST', `/api/v1/listings/${target.id}/promote`, { token: S.seller.token, body: { package: 'vip', provider: 'dev' }, currency: 'USD' });
  assert.equal(p.status, 201);
  assert.equal(p.body.amount, 15);
  assert.equal((await api('POST', `/api/v1/payments/${p.body.id}/dev-confirm`, { token: S.buyer.token })).status, 403);
  const ok = await api('POST', `/api/v1/payments/${p.body.id}/dev-confirm`, { token: S.seller.token });
  assert.equal(ok.body.status, 'paid');
  const list = await api('GET', '/api/v1/listings');
  assert.equal(list.body.items[0].id, target.id, "VIP e'lon eng yuqorida");
  assert.equal(list.body.items[0].tier, 'vip');
  const home = await api('GET', '/api/v1/home');
  assert.ok(home.body.tiers.vip.some((x) => x.id === target.id), 'VIP karuselida');
  // Biznes tarif krediti
  const other = mine.body.items.find((x) => x.id !== target.id && !x.promoted && !x.tier);
  assert.equal((await api('POST', `/api/v1/listings/${other.id}/promote`, { token: S.seller.token, body: { package: 'vip', provider: 'credit' } })).status, 402);
  const c = await api('POST', `/api/v1/listings/${other.id}/promote`, { token: S.seller.token, body: { package: 'premium', provider: 'credit' } });
  assert.equal(c.body.status, 'paid');
  const n = await api('GET', '/api/v1/notifications', { token: S.seller.token });
  assert.ok(n.body.items.some((x) => x.text.startsWith('Оплата получена: Продвижение объявления')));
});

test("tariflar: e'lon joylash bepul va cheklovsiz, Biznes obunasi", async () => {
  const plans = await api('GET', '/api/v1/plans', { token: S.kz.token });
  assert.equal(plans.body.current.plan, 'free');
  assert.equal(plans.body.current.listings_limit, null);
  const mk = async (title) => {
    const c = await api('POST', '/api/v1/listings', { token: S.kz.token, body: { deal_type: 'sale', category: 'special', subcategory: 'loaders', title, description: 'Погрузчик в хорошем состоянии, документы есть.', price: 10000, currency: 'USD', region: 'almaty-city', city: 'Алматы' } });
    const fd = new FormData();
    fd.append('files[]', new Blob([PNG], { type: 'image/png' }), 'a.png');
    await api('POST', `/api/v1/listings/${c.body.id}/photos`, { token: S.kz.token, form: fd });
    return c.body.id;
  };
  const a = await mk('Погрузчик SDLG 936');
  assert.equal((await api('POST', `/api/v1/listings/${a}/publish`, { token: S.kz.token })).body.status, 'moderation');
  const b = await mk('Погрузчик XCMG 500');
  const lim = await api('POST', `/api/v1/listings/${b}/publish`, { token: S.kz.token });
  assert.equal(lim.status, 200, JSON.stringify(lim.body));
  assert.equal(lim.body.status, 'moderation');
  const sub = await api('POST', '/api/v1/plans/subscribe', { token: S.kz.token, body: { plan: 'business', provider: 'dev', months: 2 }, currency: 'KZT' });
  assert.equal(sub.body.currency, 'KZT');
  await api('POST', `/api/v1/payments/${sub.body.id}/dev-confirm`, { token: S.kz.token });
  const me = await api('GET', '/api/v1/me', { token: S.kz.token });
  assert.equal(me.body.plan.plan, 'business');
  assert.equal(me.body.plan.top_credits, 6);
  assert.equal(db.get('SELECT status FROM listings WHERE id = ?', b).status, 'moderation');
  S.kzListing = a;
});

test('Click SHOP API: imzo, prepare, complete', async () => {
  const p = await api('POST', '/api/v1/plans/subscribe', { token: S.buyer.token, body: { plan: 'business', provider: 'click' } });
  assert.equal(p.body.currency, 'UZS');
  assert.match(p.body.pay_url, /^https:\/\/my\.click\.uz\/services\/pay\?service_id=111&merchant_id=222/);
  const amount = p.body.amount.toFixed(2);
  const sign = (o, prep = '') => crypto.createHash('md5').update(`${o.click_trans_id}${o.service_id}click-secret${o.merchant_trans_id}${prep}${o.amount}${o.action}${o.sign_time}`).digest('hex');
  const prep = { click_trans_id: '9001', service_id: '111', click_paydoc_id: '1', merchant_trans_id: String(p.body.id), amount, action: '0', error: '0', error_note: 'Success', sign_time: '2026-10-12 10:00:00' };
  const bad = await fetch(`${base}/api/v1/pay/click/prepare`, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ ...prep, sign_string: 'x' }) }).then((r) => r.json());
  assert.equal(bad.error, -1);
  const r1 = await fetch(`${base}/api/v1/pay/click/prepare`, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ ...prep, sign_string: sign(prep) }) }).then((r) => r.json());
  assert.equal(r1.error, 0);
  const comp = { ...prep, action: '1', merchant_prepare_id: String(r1.merchant_prepare_id) };
  const r2 = await fetch(`${base}/api/v1/pay/click/complete`, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ ...comp, sign_string: sign(comp, comp.merchant_prepare_id) }) }).then((r) => r.json());
  assert.equal(r2.error, 0);
  assert.equal((await api('GET', `/api/v1/payments/${p.body.id}`, { token: S.buyer.token })).body.status, 'paid');
  const again = await fetch(`${base}/api/v1/pay/click/complete`, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ ...comp, sign_string: sign(comp, comp.merchant_prepare_id) }) }).then((r) => r.json());
  assert.equal(again.error, -4);
});

test('Payme Merchant API: Check → Create → Perform → CheckTransaction', async () => {
  const p = await api('POST', '/api/v1/inspection/price', { token: S.buyer.token });
  const insp = await api('POST', '/api/v1/listings/1/inspections', { token: S.buyer.token, body: { provider: 'payme', note: 'Проверить гидравлику' } });
  assert.equal(insp.status, 201, JSON.stringify(insp.body));
  assert.match(insp.body.pay_url, /^https:\/\/checkout\.paycom\.uz\//);
  const decoded = Buffer.from(insp.body.pay_url.split('/').pop(), 'base64').toString();
  assert.match(decoded, new RegExp(`ac.payment_id=${insp.body.id};a=${Math.round(insp.body.amount * 100)}`));
  const rpc = (method, params, key = 'payme-key') => fetch(`${base}/api/v1/pay/payme`, {
    method: 'POST', headers: { 'Content-Type': 'application/json', Authorization: `Basic ${Buffer.from(`Paycom:${key}`).toString('base64')}` },
    body: JSON.stringify({ jsonrpc: '2.0', id: 1, method, params }),
  }).then((r) => r.json());
  const tiyin = Math.round(insp.body.amount * 100);
  assert.equal((await rpc('CheckPerformTransaction', { amount: tiyin, account: { payment_id: String(insp.body.id) } }, 'wrong')).error.code, -32504);
  assert.equal((await rpc('CheckPerformTransaction', { amount: tiyin + 1, account: { payment_id: String(insp.body.id) } })).error.code, -31001);
  assert.equal((await rpc('CheckPerformTransaction', { amount: tiyin, account: { payment_id: String(insp.body.id) } })).result.allow, true);
  const now = Date.now();
  const c = await rpc('CreateTransaction', { id: 'pm-tx-1', time: now, amount: tiyin, account: { payment_id: String(insp.body.id) } });
  assert.equal(c.result.state, 1);
  assert.equal((await rpc('CreateTransaction', { id: 'pm-tx-2', time: now, amount: tiyin, account: { payment_id: String(insp.body.id) } })).error.code, -31050);
  const pf = await rpc('PerformTransaction', { id: 'pm-tx-1' });
  assert.equal(pf.result.state, 2);
  assert.equal((await rpc('CheckTransaction', { id: 'pm-tx-1' })).result.state, 2);
  assert.equal((await rpc('CancelTransaction', { id: 'pm-tx-1', reason: 5 })).error.code, -31007);
  const my = await api('GET', '/api/v1/my/inspections', { token: S.buyer.token });
  assert.equal(my.body[0].status, 'paid');
  // Admin hisobot yuklaydi
  const fd = new FormData();
  fd.append('status', 'done');
  fd.append('inspector', 'Ахмед Каримов');
  fd.append('verdict', 'good');
  fd.append('report', 'Гидравлика без течей, двигатель в норме.');
  fd.append('files[]', new Blob([PNG], { type: 'image/png' }), 'r.png');
  const done = await api('POST', `/api/v1/admin/inspections/${my.body[0].id}`, { token: S.admin.token, form: fd });
  assert.equal(done.body.status, 'done');
  assert.equal(done.body.report_files.length, 1);
  const n = await api('GET', '/api/v1/notifications', { token: S.buyer.token });
  assert.ok(n.body.items.some((x) => x.text.includes('Отчёт готов')));
  assert.ok(p.status === 404 || p.status === 200);
});

test("xavfsiz bitim: to'lovsiz tasdiqlab bo'lmaydi, nizo, admin qarori", async () => {
  const o = await api('POST', '/api/v1/orders', { token: S.buyer.token, body: { listing_id: 2, qty: 1, delivery_method: 'pickup', escrow: true } });
  assert.equal(o.status, 201);
  assert.equal(o.body.escrow.status, 'unpaid');
  assert.ok(o.body.escrow.fee > 0);
  assert.deepEqual(o.body.actions, ['pay', 'cancel']);
  const conf = await api('POST', `/api/v1/orders/${o.body.id}/confirm`, { token: S.seller.token });
  assert.equal(conf.status, 409);
  const p = await api('POST', `/api/v1/orders/${o.body.id}/escrow/pay`, { token: S.buyer.token, body: { provider: 'dev' } });
  assert.equal(p.body.amount, o.body.total + o.body.escrow.fee);
  await api('POST', `/api/v1/payments/${p.body.id}/dev-confirm`, { token: S.buyer.token });
  const held = await api('GET', `/api/v1/orders/${o.body.id}`, { token: S.seller.token });
  assert.equal(held.body.escrow.status, 'held');
  assert.ok(held.body.actions.includes('confirm') && held.body.actions.includes('dispute'));
  await api('POST', `/api/v1/orders/${o.body.id}/confirm`, { token: S.seller.token });
  const d = await api('POST', `/api/v1/orders/${o.body.id}/dispute`, { token: S.buyer.token, body: { reason: 'Продавец не отвечает уже 3 дня' } });
  assert.equal(d.body.escrow_status, 'disputed');
  const list = await api('GET', '/api/v1/admin/disputes', { token: S.admin.token });
  assert.equal(list.body.length, 1);
  const res = await api('POST', `/api/v1/admin/disputes/${list.body[0].id}/resolve`, { token: S.admin.token, body: { resolution: 'refund', note: 'Возврат' } });
  assert.equal(res.body.escrow_status, 'refunded');
  const fin = await api('GET', `/api/v1/orders/${o.body.id}`, { token: S.buyer.token });
  assert.equal(fin.body.status, 'cancelled');
  assert.equal((await api('GET', '/api/v1/listings/2')).body.facts.stock_qty, 12, 'zaxira qaytdi');
});

test("shikoyat, seriya raqami tekshiruvi (qidiruvdagi texnika)", async () => {
  const hy = db.get("SELECT id FROM listings WHERE title = 'Гусеничный экскаватор Hyundai R220'").id;
  const r = await api('POST', `/api/v1/listings/${hy}/report`, { token: S.buyer.token, body: { reason: 'fake', comment: 'Фото из интернета' } });
  assert.equal(r.status, 201);
  assert.equal((await api('POST', '/api/v1/listings/1/report', { token: S.seller.token, body: { reason: 'fake' } })).status, 409);
  const q = await api('GET', '/api/v1/admin/reports', { token: S.admin.token });
  assert.equal(q.body[0].reason, 'fake');
  const ok = await api('POST', `/api/v1/admin/reports/${q.body[0].id}/resolve`, { token: S.admin.token, body: { reason: 'Фото не соответствуют' } });
  assert.equal(ok.body.status, 'resolved');
  assert.equal((await api('GET', `/api/v1/listings/${hy}`)).status, 404, "e'lon katalogdan olindi");
  const s1 = await api('GET', '/api/v1/listings/1/serial-check');
  assert.equal(s1.body.ok, true);
  await api('PATCH', '/api/v1/listings/5', { token: S.seller.token, body: { serial_number: 'CAT-320D-0WANTED1' } });
  const s2 = await api('GET', '/api/v1/listings/5/serial-check');
  assert.equal(s2.body.wanted, true);
  assert.equal(s2.body.ok, false);
  const d = await api('GET', '/api/v1/listings/1');
  assert.equal(d.body.serial.checked, true);
});

test('ijara: bandlik, narx hisobi, band kunlarga bron qilib bo\'lmaydi, tasdiqlash', async () => {
  const crane = (await api('GET', '/api/v1/listings?deal_type=rent&country=KZ')).body.items[0];
  const av = await api('GET', `/api/v1/listings/${crane.id}/availability`);
  assert.equal(av.body.busy.length, 3);
  assert.equal(av.body.blocked.length, 2);
  const d = (n) => new Date(Date.now() + n * 86400000).toISOString().slice(0, 10);
  const q = await api('POST', `/api/v1/listings/${crane.id}/bookings/quote`, { body: { start_date: d(20), end_date: d(21), hours_per_day: 10 }, lang: 'ru' });
  assert.equal(q.body.total, 18000 * 2 * 10);
  assert.equal(q.body.available, true);
  const busy = await api('POST', `/api/v1/listings/${crane.id}/bookings`, { token: S.buyer.token, body: { start_date: d(4), end_date: d(6) } });
  assert.equal(busy.status, 409);
  assert.equal(busy.body.error.code, 'dates_busy');
  const b = await api('POST', `/api/v1/listings/${crane.id}/bookings`, { token: S.buyer.token, body: { start_date: d(20), end_date: d(21), hours_per_day: 10, note: 'Монтаж' } });
  assert.equal(b.status, 201);
  assert.equal(b.body.status, 'pending');
  const seller = await login('+77011234567');
  const sb = await api('GET', '/api/v1/my/bookings?role=seller', { token: seller.token });
  assert.ok(sb.body.length >= 2);
  const c = await api('POST', `/api/v1/bookings/${b.body.id}/confirm`, { token: seller.token });
  assert.equal(c.body.status, 'confirmed');
  assert.ok(c.body.with.phone);
  const av2 = await api('GET', `/api/v1/listings/${crane.id}/availability`);
  assert.equal(av2.body.busy.length, 5);
});

test("xaritada qidiruv, narx tarixi, solishtirish", async () => {
  const near = await api('GET', '/api/v1/listings?near=41.31,69.28&radius_km=60&sort=distance');
  assert.ok(near.body.total >= 5);
  assert.ok(near.body.items.every((x) => x.location.country === 'UZ'));
  assert.ok(near.body.items[0].distance_km <= near.body.items.at(-1).distance_km);
  const far = await api('GET', '/api/v1/listings?near=43.24,76.95&radius_km=50');
  assert.ok(far.body.items.every((x) => x.location.country === 'KZ'));
  const h = await api('GET', '/api/v1/listings/1/price-history');
  assert.equal(h.body.length, 3);
  assert.ok(h.body[0].price > h.body[2].price);
  const ids = db.all("SELECT id FROM listings WHERE status = 'active' AND kind = 'equipment' ORDER BY id LIMIT 3").map((x) => x.id);
  const cmp = await api('GET', `/api/v1/compare?ids=${ids.join(',')}`);
  assert.equal(cmp.body.length, 3);
});

test('avtojavob, shablonlar, CSV import, statistika, Telegram', async () => {
  const conv = await api('POST', '/api/v1/conversations', { token: S.kz.token, body: { listing_id: 2, body: 'Есть в наличии?' } });
  const msgs = await api('GET', `/api/v1/conversations/${conv.body.id}/messages`, { token: S.kz.token });
  assert.equal(msgs.body.items.length, 2);
  assert.match(msgs.body.items[1].body, /Спасибо за обращение в ТехноПарк/);
  await api('POST', `/api/v1/conversations/${conv.body.id}/messages`, { token: S.kz.token, body: { body: 'Ещё вопрос' } });
  assert.equal((await api('GET', `/api/v1/conversations/${conv.body.id}/messages`, { token: S.kz.token })).body.items.length, 3, 'avtojavob bir marta');
  const tpl = await api('GET', '/api/v1/me/templates', { token: S.seller.token });
  assert.equal(tpl.body.length, 3);

  const tplCsv = await fetch(`${base}/api/v1/my/listings/import/template?format=csv`, { headers: { Authorization: `Bearer ${S.seller.token}` } });
  assert.match(await tplCsv.text(), /deal_type,category,subcategory,title/);
  const csv = 'deal_type;category;subcategory;title;description;price;currency;condition;brand;stock_qty;region;city\n'
    + 'sale;parts;filters;Фильтр воздушный JCB 32/917804;Оригинальный воздушный фильтр JCB, в наличии;410000;UZS;new;JCB;7;tashkent;Ташкент\n'
    + 'sale;parts;nope;Ab;Описание достаточно длинное;1;UZS;new;JCB;1;tashkent;Ташкент\n';
  const fd = new FormData();
  fd.append('file', new Blob([csv], { type: 'text/csv' }), 'import.csv');
  const imp = await api('POST', '/api/v1/my/listings/import', { token: S.seller.token, form: fd });
  assert.equal(imp.body.total, 2);
  assert.equal(imp.body.created, 1);
  assert.equal(imp.body.results[1].ok, false);

  const an = await api('GET', '/api/v1/seller/analytics?days=30', { token: S.seller.token });
  assert.equal(an.body.funnel[0].key, 'views');
  assert.ok(an.body.funnel[0].value > 100);
  await api('GET', '/api/v1/listings/3', { token: S.buyer.token, headers: { 'X-View-Source': 'search' } });
  const an2 = await api('GET', '/api/v1/seller/analytics', { token: S.seller.token });
  assert.ok(an2.body.sources.some((s) => s.source === 'search'));

  const tg = await api('GET', '/api/v1/me/telegram', { token: S.seller.token });
  assert.equal(tg.body.enabled, false);
  assert.equal((await api('POST', '/api/v1/me/telegram/link', { token: S.seller.token })).status, 503);
});

test('SEO: sahifa meta, JSON-LD, sitemap, robots', async () => {
  const html = await (await fetch(`${base}/listing/1`)).text();
  assert.match(html, /<title>Экскаватор-погрузчик JCB 3CX — /);
  assert.match(html, /"@type":"Product"/);
  assert.match(html, /og:image" content="[^"]*\/img\/demo\/jcb\.jpg"/);
  const cat = await (await fetch(`${base}/catalog?category=special`, { headers: { 'Accept-Language': 'ru' } })).text();
  assert.match(cat, /<title>Спецтехника — купить и арендовать/);
  // Sayt xaritasi: indeks + har til uchun alohida fayl
  const idx = await (await fetch(`${base}/sitemap.xml`)).text();
  assert.match(idx, /<sitemapindex/);
  assert.match(idx, /sitemap-uz\.xml/);
  const sm = await (await fetch(`${base}/sitemap-main.xml`)).text();
  assert.match(sm, /<loc>[^<]*\/listing\/1<\/loc>/);
  assert.match(await (await fetch(`${base}/sitemap-uz.xml`)).text(), /\/listing\/1\?lang=uz<\/loc>/);
  // 10 tilli sahifa: hreflang, til bo'yicha sarlavha va serverda chizilgan matn
  const uz = await (await fetch(`${base}/catalog?category=special&lang=uz`)).text();
  assert.match(uz, /<html lang="uz"/);
  assert.match(uz, /hreflang="kk" href="[^"]*catalog\?category=special&amp;lang=kk"/);
  assert.match(uz, /hreflang="x-default"/);
  assert.match(uz, /sotib olish va ijaraga olish/);
  assert.match(uz, /<main class="page seo-ssr">[\s\S]*\/listing\/\d+\?lang=uz/);
  const pr = await (await fetch(`${base}/prices?category=special&lang=ru`)).text();
  assert.match(pr, /<title>Цены на /);
  assert.match(pr, /<table class="seo-table">/);
  assert.match(await (await fetch(`${base}/robots.txt`)).text(), /Disallow: \/api\//);
});

test("ulashish: havola orqali 5 noyob tashrif — e'lon bepul TOPga chiqadi", async () => {
  const id = db.get(`SELECT id FROM listings WHERE status = 'active' AND user_id = (SELECT id FROM users WHERE phone = '+998901234567') ORDER BY id LIMIT 1`).id;
  const visit = (ua, extra = {}) => api('GET', `/api/v1/listings/${id}`, { headers: { 'User-Agent': ua, 'X-Share-Channel': 'telegram' }, ...extra });
  // Egasi va botlar hisoblanmaydi
  await visit('Mozilla/5.0 owner', { token: S.seller.token });
  await visit('TelegramBot (like TwitterBot)');
  for (let i = 0; i < 4; i++) await visit(`Mozilla/5.0 visitor-${i}`);
  await visit('Mozilla/5.0 visitor-0'); // takror — hisoblanmaydi
  let mine = await api('GET', `/api/v1/listings/${id}`, { token: S.seller.token });
  assert.equal(mine.body.share.count, 4);
  assert.equal(mine.body.share.to_next, 1);
  assert.equal(mine.body.share.top_until, null);
  await visit('Mozilla/5.0 visitor-4');
  mine = await api('GET', `/api/v1/listings/${id}`, { token: S.seller.token });
  assert.equal(mine.body.share.count, 5);
  assert.ok(mine.body.share.top_until, 'ulashish TOPi berilishi kerak');
  // Ro'yxatda belgisi bor; "Ko'p ulashilgan" saralashida birinchi
  const list = await api('GET', '/api/v1/listings?sort=shared');
  assert.equal(list.body.items[0].id, id);
  assert.equal(list.body.items[0].share_top, true);
  const n = await api('GET', '/api/v1/notifications', { token: S.seller.token });
  assert.ok(JSON.stringify(n.body).includes('share_top'));
});

test("tasdiq belgisi: guvohnoma YaTT/MChJ uchun majburiy, oylik obuna bilan galochka", async () => {
  // Ro'yxatdan o'tish shakllari: YaTT va MChJ — guvohnoma majburiy, XK/AJ — ixtiyoriy
  const sp = (await api('GET', '/api/v1/legal-forms?country=UZ')).body;
  const req = Object.fromEntries(sp.forms.map((f) => [f.code, f.docs.find((d) => d.type === 'reg_cert')?.required]));
  assert.equal(req.yatt, true);
  assert.equal(req.mchj, true);
  assert.equal(req.xk, false);
  assert.equal(req.aj, false);
  // Narx: oyiga 15$, to'lov admin orqali
  const b = await api('GET', '/api/v1/badge', { token: S.buyer.token, currency: 'USD' });
  assert.equal(b.body.price.amount, 15);
  assert.equal(b.body.status.active, false);
  assert.deepEqual(b.body.providers.map((x) => x.id), ['admin']);
  // Xaridor (kompaniyasiz) e'lon joylaydi — avval belgisiz
  const uid = db.get(`SELECT id FROM users WHERE phone = '+998907654321'`).id;
  const L = require('../src/lib/listings');
  assert.equal(L.hasPaidBadge(uid), false);
  const config = require('../src/config');
  setConfig({ 'manualPay.card': '8600 1234 5678 9012' });
  setConfig({ 'manualPay.holder': 'HEMU ADMIN' });
  // Rad etiladigan so'rov
  const p0 = await api('POST', '/api/v1/badge/subscribe', { token: S.buyer.token, body: { months: 1 }, currency: 'USD' });
  assert.equal(p0.status, 201);
  assert.equal(p0.body.status, 'pending');
  assert.equal(p0.body.provider, 'admin');
  const v0 = await api('GET', `/api/v1/payments/${p0.body.id}`, { token: S.buyer.token });
  assert.equal(v0.body.manual.card, '8600 1234 5678 9012');
  assert.equal(v0.body.manual.claimed_at, null);
  // Sinov "To'lash" tugmasi admin to'lovida ishlamaydi
  assert.equal((await api('POST', `/api/v1/payments/${p0.body.id}/dev-confirm`, { token: S.buyer.token })).status, 403);
  // Boshqa foydalanuvchi "To'ladim" bosa olmaydi
  assert.equal((await api('POST', `/api/v1/payments/${p0.body.id}/claim`, { token: S.seller.token, body: {} })).status, 403);
  assert.equal((await api('POST', `/api/v1/payments/${p0.body.id}/claim`, { token: S.buyer.token, body: { note: 'chek 111' } })).status, 200);
  const adminId = db.get(`SELECT id FROM users WHERE phone = '+998900000001'`).id;
  assert.ok(db.get(`SELECT 1 FROM notifications WHERE user_id = ? AND type = 'badge_request'`, adminId), 'admin xabar oladi');
  assert.equal((await api('POST', `/api/v1/admin/payments/${p0.body.id}/reject`, { token: S.buyer.token, body: {} })).status, 403);
  assert.equal((await api('POST', `/api/v1/admin/payments/${p0.body.id}/reject`, { token: S.admin.token, body: { reason: "Pul tushmadi" } })).status, 200);
  assert.equal(L.hasPaidBadge(uid), false);
  const rj = await api('GET', `/api/v1/payments/${p0.body.id}`, { token: S.buyer.token });
  assert.equal(rj.body.status, 'cancelled');
  assert.equal(rj.body.manual.reject_reason, 'Pul tushmadi');
  // Tasdiqlanadigan so'rov: 2 oy
  const p = await api('POST', '/api/v1/badge/subscribe', { token: S.buyer.token, body: { months: 2 }, currency: 'USD' });
  assert.equal(p.status, 201);
  assert.equal(p.body.amount, 30);
  assert.equal((await api('POST', `/api/v1/payments/${p.body.id}/claim`, { token: S.buyer.token, body: { note: 'chek 222' } })).status, 200);
  const queue = await api('GET', '/api/v1/admin/payments?manual=1', { token: S.admin.token });
  const row = queue.body.find((x) => x.id === p.body.id);
  assert.equal(row.manual.note, 'chek 222');
  assert.equal(row.user_phone, '+998907654321');
  assert.ok(!queue.body.some((x) => x.id === p0.body.id), "rad etilgani ro'yxatda yo'q");
  assert.equal(L.hasPaidBadge(uid), false, 'admin tasdiqlamaguncha galochka yo\'q');
  assert.equal((await api('POST', `/api/v1/admin/payments/${p.body.id}/mark-paid`, { token: S.admin.token })).status, 200);
  assert.equal(L.hasPaidBadge(uid), true);
  const after = await api('GET', '/api/v1/badge', { token: S.buyer.token });
  assert.equal(after.body.status.active, true);
  const me = await api('GET', '/api/v1/me', { token: S.buyer.token });
  assert.ok(me.body.badge_until);
  assert.ok(Date.parse(`${me.body.badge_until.replace(' ', 'T')}Z`) > Date.now() + 55 * 86400000, '2 oy');
  assert.equal(L.verifiedType(uid, null), 'paid');
});

test('SEO: IndexNow kalit fayli va Google/Yandex tasdiqlash tegi', async () => {
  const k = require('../src/lib/indexnow').key();
  assert.match(k, /^[a-f0-9]{32}$/);
  const r = await fetch(`${base}/${k}.txt`);
  assert.equal(r.status, 200);
  assert.equal(await r.text(), k);
  assert.equal((await fetch(`${base}/${'0'.repeat(32)}.txt`)).status, 404);
  const config = require('../src/config');
  setConfig({ 'googleVerification': 'GoogleCode_123-x' });
  const html = await (await fetch(`${base}/`)).text();
  assert.match(html, /<meta name="google-site-verification" content="GoogleCode_123-x">/);
  setConfig({ 'googleVerification': '' });
});

test("SEO: asosiy domenga 301 (www, nip.io, IP), API yo'naltirilmaydi; tashkilot va qidiruv JSON-LD", async () => {
  const config = require('../src/config');
  const http = require('node:http');
  const prev = config.siteUrl;
  const get = (path, host) => new Promise((resolve, reject) => {
    const u = new URL(base);
    http.get({ host: u.hostname, port: u.port, path, headers: { Host: host } }, (res) => { res.resume(); resolve({ status: res.statusCode, location: res.headers.location }); }).on('error', reject);
  });
  setConfig({ 'siteUrl': 'https://hemu.uz' });
  try {
    assert.deepEqual(await get('/catalog?q=jcb', 'www.hemu.uz'), { status: 301, location: 'https://hemu.uz/catalog?q=jcb' });
    assert.equal((await get('/listing/1', '189-74-98-45.nip.io')).location, 'https://hemu.uz/listing/1');
    assert.equal((await get('/', '189.74.98.45')).status, 301);
    assert.equal((await get('/api/v1/meta', 'www.hemu.uz')).status, 200);
    assert.equal((await get('/health', '127.0.0.1')).status, 200);
    assert.equal((await get('/', 'hemu.uz')).status, 200);
    const html = await (await fetch(`${base}/?lang=uz`)).text();
    assert.match(html, /<link rel="canonical" href="https:\/\/hemu\.uz\/\?lang=uz">/);
    assert.match(html, /"@type":"WebSite"/);
    assert.match(html, /"urlTemplate":"https:\/\/hemu\.uz\/catalog\?q=\{search_term_string\}"/);
  } finally {
    setConfig({ 'siteUrl': prev });
  }
  // Texnik manzil asosiy bo'lsa — hech qayerga yo'naltirilmaydi
  assert.equal((await get('/', 'www.example.com')).status, 200);
});

test("Do'kon tarifi: admin orqali to'lov, qisqa manzil, qadalgan e'lonlar, faqat o'z tavsiyalari", async () => {
  const sellerId = db.get(`SELECT id FROM users WHERE phone = '+998901234567'`).id;
  const comp = db.get('SELECT * FROM companies WHERE owner_id = ?', sellerId);
  assert.ok(comp, 'seed: sotuvchining kompaniyasi bor');
  const g = await api('GET', '/api/v1/store-plan', { token: S.seller.token, currency: 'USD' });
  assert.equal(g.body.price.amount, 25);
  assert.equal(g.body.has_company, true);
  assert.equal(g.body.status.active, false);
  // Tarif faol bo'lmaguncha bezaklarni sozlab bo'lmaydi (qisqa manzil esa bepul)
  assert.equal((await api('PATCH', '/api/v1/my/store', { token: S.seller.token, body: { tagline: 'Rasmiy diler' } })).status, 402);
  // Kompaniyasiz foydalanuvchi ulay olmaydi
  const buyerId = db.get(`SELECT id FROM users WHERE phone = '+998907654321'`).id;
  if (!db.get('SELECT 1 FROM companies WHERE owner_id = ?', buyerId)) {
    assert.equal((await api('POST', '/api/v1/store-plan/subscribe', { token: S.buyer.token, body: { months: 1 } })).status, 403);
  }
  const p = await api('POST', '/api/v1/store-plan/subscribe', { token: S.seller.token, body: { months: 1 }, currency: 'USD' });
  assert.equal(p.status, 201);
  assert.equal(p.body.amount, 25);
  assert.equal((await api('POST', `/api/v1/payments/${p.body.id}/claim`, { token: S.seller.token, body: { note: 'store' } })).status, 200);
  assert.equal((await api('POST', `/api/v1/admin/payments/${p.body.id}/mark-paid`, { token: S.admin.token })).status, 200);
  const g2 = await api('GET', '/api/v1/store-plan', { token: S.seller.token });
  assert.equal(g2.body.status.active, true);
  // Sozlamalar
  assert.equal((await api('PATCH', '/api/v1/my/store', { token: S.seller.token, body: { slug: 'admin' } })).status, 422);
  assert.equal((await api('PATCH', '/api/v1/my/store', { token: S.seller.token, body: { slug: 'a b' } })).status, 422);
  assert.equal((await api('PATCH', '/api/v1/my/store', { token: S.seller.token, body: { color: '#123456' } })).status, 422);
  const own = db.all(`SELECT id FROM listings WHERE company_id = ? AND status = 'active' ORDER BY id LIMIT 2`, comp.id).map((x) => x.id);
  const other = db.get(`SELECT id FROM listings WHERE (company_id IS NULL OR company_id != ?) AND status = 'active' LIMIT 1`, comp.id)?.id;
  assert.ok(own.length >= 1);
  const ok = await api('PATCH', '/api/v1/my/store', { token: S.seller.token, body: { slug: 'JCB-Diler', tagline: 'Rasmiy JCB diler', color: '#0b6fcf', pinned: [...own, other].filter(Boolean) } });
  assert.equal(ok.status, 200, JSON.stringify(ok.body));
  const c2 = db.get('SELECT * FROM companies WHERE id = ?', comp.id);
  assert.equal(c2.store_slug, 'jcb-diler');
  assert.deepEqual(JSON.parse(c2.store_pinned), own, "faqat o'z e'lonlari qadaladi");
  // Qisqa manzil
  const red = await fetch(`${base}/s/jcb-diler`, { redirect: 'manual' });
  assert.equal(red.status, 302);
  assert.equal(red.headers.get('location'), `/company/${comp.id}`);
  // Do'kon sahifasi
  const page = await api('GET', `/api/v1/companies/${comp.id}`);
  assert.equal(page.body.store_plan.tagline, 'Rasmiy JCB diler');
  assert.equal(page.body.store_plan.color, '#0b6fcf');
  assert.deepEqual(page.body.store_plan.pinned.map((x) => x.id), own);
  // E'lon sahifasi: "Rasmiy do'kon" va tavsiyalar faqat shu do'kondan
  const l = await api('GET', `/api/v1/listings/${own[0]}`);
  assert.equal(l.body.store.id, comp.id);
  for (const x of l.body.similar) assert.equal(db.get('SELECT company_id FROM listings WHERE id = ?', x.id).company_id, comp.id);
  // Muddat tugasa — oddiy holat
  db.run(`UPDATE companies SET store_until = datetime('now', '-1 day') WHERE id = ?`, comp.id);
  assert.equal((await api('GET', `/api/v1/companies/${comp.id}`)).body.store_plan, null);
  // Tarif tugagach ham qisqa manzil ishlaydi (u har bir kompaniyaga bepul); mavjud bo'lmagan manzil — haqiqiy 404
  assert.equal((await fetch(`${base}/s/jcb-diler`, { redirect: 'manual' })).status, 302);
  assert.equal((await fetch(`${base}/s/bunday-dokon-yoq`, { redirect: 'manual' })).status, 404);
  assert.equal((await api('GET', `/api/v1/listings/${own[0]}`)).body.store, null);
});

test("texnik ko'rik: kartaga o'tkazma (admin tasdiqlaydi) — Click/Payme bo'lmasa ham ishlaydi", async () => {
  const pr = await api('GET', '/api/v1/inspection/price', { token: S.buyer.token });
  assert.ok(pr.body.providers.some((p) => p.id === 'admin'));
  const lid = db.get(`SELECT id FROM listings WHERE status = 'active' AND user_id != (SELECT id FROM users WHERE phone = '+998907654321') ORDER BY id LIMIT 1`).id;
  const r = await api('POST', `/api/v1/listings/${lid}/inspections`, { token: S.buyer.token, body: { provider: 'admin', note: 'Gidravlikani tekshiring' } });
  assert.equal(r.status, 201, JSON.stringify(r.body));
  assert.equal(r.body.provider, 'admin');
  const v = await api('GET', `/api/v1/payments/${r.body.id}`, { token: S.buyer.token });
  assert.ok(v.body.manual, "karta rekvizitlari ko'rsatiladi");
  assert.equal(v.body.ref.id, lid);
  assert.equal((await api('POST', `/api/v1/payments/${r.body.id}/claim`, { token: S.buyer.token, body: { note: 'chek 555' } })).status, 200);
  assert.equal((await api('POST', `/api/v1/admin/payments/${r.body.id}/mark-paid`, { token: S.admin.token })).status, 200);
  assert.equal(db.get('SELECT status FROM inspections WHERE id = ?', r.body.inspection_id).status, 'paid');
  // Boshqa xizmatlar uchun "admin" usuli yo'q
  assert.equal((await api('POST', '/api/v1/me/wallet/topup', { token: S.buyer.token, body: { amount: 10, provider: 'admin' } })).status >= 400, true);
});

test("shikoyat: adminga xabar; 3 kishi firibgar desa e'lon tekshiruvga olinadi", async () => {
  const kzId = db.get(`SELECT id FROM users WHERE phone = '+77015550011'`)?.id;
  const l = db.get(`SELECT id, user_id FROM listings WHERE status = 'active' ORDER BY id DESC LIMIT 1`);
  const adminId = db.get(`SELECT id FROM users WHERE phone = '+998900000001'`).id;
  const before = db.get(`SELECT COUNT(*) AS n FROM notifications WHERE user_id = ? AND type = 'report_new'`, adminId).n;
  const users = [];
  for (const ph of ['+998931110001', '+998931110002', '+998931110003']) users.push(await login(ph));
  assert.equal((await api('POST', `/api/v1/listings/${l.id}/report`, { token: users[0].token, body: { reason: 'fraud' } })).status, 201);
  assert.equal(db.get(`SELECT COUNT(*) AS n FROM notifications WHERE user_id = ? AND type = 'report_new'`, adminId).n, before + 1);
  const nt = (await api('GET', '/api/v1/notifications?lang=uz', { token: S.admin.token })).body.items.find((x) => x.type === 'report_new' || /Shikoyat/.test(x.text));
  assert.ok(/Firibgarlik/.test(nt.text), nt.text);
  // Ikkita "narx" shikoyati hisobga olinmaydi
  await api('POST', `/api/v1/listings/${l.id}/report`, { token: users[1].token, body: { reason: 'price' } });
  assert.equal(db.get('SELECT status FROM listings WHERE id = ?', l.id).status, 'active');
  await api('POST', `/api/v1/listings/${l.id}/report`, { token: users[1].token, body: { reason: 'fake' } });
  assert.equal(db.get('SELECT status FROM listings WHERE id = ?', l.id).status, 'active');
  await api('POST', `/api/v1/listings/${l.id}/report`, { token: users[2].token, body: { reason: 'fraud' } });
  assert.equal(db.get('SELECT status FROM listings WHERE id = ?', l.id).status, 'moderation');
  assert.ok(db.get(`SELECT 1 FROM notifications WHERE user_id = ? AND type = 'listing_on_review'`, l.user_id));
  void kzId;
});

test('CSS versiyasi fayl mazmunidan: o\'zgarsa brauzer yangisini oladi', async () => {
  const html = await (await fetch(`${base}/`)).text();
  const hash = crypto.createHash('md5').update(fs.readFileSync(path.join(__dirname, '..', 'public', 'css', 'app.css'))).digest('hex').slice(0, 10);
  assert.ok(html.includes(`/css/app.css?v=${hash}`), html.match(/app\.css\?v=[\w-]+/)?.[0]);
});

test("moderatsiya o'chiq: e'lon darhol faol bo'ladi; yoqilsa tekshiruvga tushadi", async () => {
  const config = require('../src/config');
  const u = await login('+998935550011');
  const mk = async (title) => {
    const c = await api('POST', '/api/v1/listings', { token: u.token, body: { deal_type: 'sale', category: 'special', subcategory: 'loaders', title, price: 5000, currency: 'USD', region: 'tashkent', city: 'Toshkent' } });
    const fd = new FormData();
    fd.append('files[]', new Blob([PNG], { type: 'image/png' }), 'a.png');
    await api('POST', `/api/v1/listings/${c.body.id}/photos`, { token: u.token, form: fd });
    return c.body.id;
  };
  const prev = config.listingModeration;
  try {
    setConfig({ 'listingModeration': false });
    const a = await mk('Yuklagich SDLG 956');
    const pub = await api('POST', `/api/v1/listings/${a}/publish`, { token: u.token });
    assert.equal(pub.body.status, 'active', JSON.stringify(pub.body));
    assert.equal((await api('GET', `/api/v1/listings/${a}`)).status, 200, "e'lon darhol ko'rinadi");
    // Faol e'lon nomi o'zgarsa ham faol qoladi
    await api('PATCH', `/api/v1/listings/${a}`, { token: u.token, body: { title: 'Yuklagich SDLG 956 (2024)' } });
    assert.equal(db.get('SELECT status FROM listings WHERE id = ?', a).status, 'active');
    setConfig({ 'listingModeration': true });
    await api('PATCH', `/api/v1/listings/${a}`, { token: u.token, body: { title: 'Yuklagich SDLG 956, 2024-yil' } });
    assert.equal(db.get('SELECT status FROM listings WHERE id = ?', a).status, 'moderation');
  } finally { setConfig({ 'listingModeration': prev }); }
});

test("CRM: raqamni ochgan va yozgan xaridorlar; Do'kon tarifisiz faqat sonlar; bosqich, izoh, chat", async () => {
  const me = S.seller.user.id;
  const l = db.get(`SELECT id FROM listings WHERE user_id = ? AND status = 'active' ORDER BY id LIMIT 1`, me);
  const b = await login('+998935557788');
  db.run('UPDATE companies SET store_until = NULL WHERE owner_id = ?', me);
  // Raqamni ikki marta ochish — sutkada bitta yozuv
  assert.equal((await api('POST', `/api/v1/listings/${l.id}/phone`, { token: b.token })).status, 200);
  await api('POST', `/api/v1/listings/${l.id}/phone`, { token: b.token });
  assert.equal(db.get('SELECT COUNT(*) AS n FROM phone_reveal_log WHERE buyer_id = ? AND listing_id = ?', b.user.id, l.id).n, 1);
  // Tarifsiz: ism-sharif yo'q, faqat statistik son
  const locked = await api('GET', '/api/v1/crm', { token: S.seller.token });
  assert.equal(locked.body.locked, true);
  assert.ok(locked.body.summary.contacts >= 1 && locked.body.summary.calls >= 1);
  assert.equal(locked.body.items, undefined);
  assert.equal((await api('PATCH', `/api/v1/crm/contacts/${b.user.id}`, { token: S.seller.token, body: { stage: 'talking' } })).status, 402);
  // Do'kon tarifi faol
  db.run(`UPDATE companies SET store_until = datetime('now', '+1 month') WHERE owner_id = ?`, me);
  const open = await api('GET', '/api/v1/crm', { token: S.seller.token });
  assert.equal(open.body.locked, false);
  const c = open.body.items.find((x) => x.buyer_id === b.user.id);
  assert.ok(c, JSON.stringify(open.body.items.map((x) => x.buyer_id)));
  assert.equal(c.calls, 1);
  assert.equal(c.stage, 'new');
  assert.equal(c.phone, undefined, "xaridor raqami ko'rsatilmaydi");
  const up = await api('PATCH', `/api/v1/crm/contacts/${b.user.id}`, { token: S.seller.token, body: { stage: 'agreed', note: 'Ertaga ko\'rishga keladi', remind_on: '2026-01-01' } });
  assert.equal(up.status, 200, JSON.stringify(up.body));
  const again = (await api('GET', '/api/v1/crm', { token: S.seller.token })).body;
  const c2 = again.items.find((x) => x.buyer_id === b.user.id);
  assert.equal(c2.stage, 'agreed');
  assert.equal(c2.note, "Ertaga ko'rishga keladi");
  assert.ok(again.reminders >= 1);
  // Begona (murojaat qilmagan) foydalanuvchi — 404
  const stranger = await login('+998935557799');
  assert.equal((await api('PATCH', `/api/v1/crm/contacts/${stranger.user.id}`, { token: S.seller.token, body: { stage: 'won' } })).status, 404);
  // Sotuvchi o'zi yozishi uchun suhbat; xaridor bir xil suhbatda
  const ch = await api('POST', `/api/v1/crm/contacts/${b.user.id}/chat`, { token: S.seller.token });
  assert.equal(ch.status, 200);
  const conv = db.get('SELECT * FROM conversations WHERE id = ?', ch.body.id);
  assert.equal(conv.buyer_id, b.user.id);
  assert.equal(conv.seller_id, me);
  assert.equal((await api('POST', `/api/v1/crm/contacts/${b.user.id}/chat`, { token: S.seller.token })).body.id, ch.body.id);
  // Boshqa sotuvchi bu mijozni ko'rmaydi
  const kz = (await api('GET', '/api/v1/crm', { token: S.kz.token })).body;
  assert.ok(!kz.items?.some((x) => x.buyer_id === b.user.id));
});

test("push: yangi e'lon xabarida rasm, teg va o'qilmaganlar soni; saqlangan qidiruv havolasi to'g'ri", async () => {
  const { pushExtras } = require('../src/lib/notify');
  const l = db.get(`SELECT l.id FROM listings l JOIN listing_photos p ON p.listing_id = l.id WHERE l.status = 'active' LIMIT 1`);
  const x = pushExtras(S.buyer.user.id, 'interest', { listing_id: l.id });
  assert.equal(x.tag, `interest-${l.id}`);
  assert.match(x.image, /^https?:\/\//);
  assert.equal(typeof x.count, 'number');
  const src = require('node:fs').readFileSync(require('node:path').join(__dirname, '..', 'src', 'routes', 'listings.js'), 'utf8');
  assert.ok(!src.includes('`/listings/${l.id}`'), "saqlangan qidiruv havolasi /listing/ bo'lishi kerak");
});

test("qidiruv: kirill va lotin, sinonimlar (погрузчик = yuklagich, Ташкент = Toshkent, цемент = sement)", async () => {
  const L = require('../src/lib/listings');
  const { normalizeSearch, searchVariants } = require('../src/i18n');
  assert.equal(normalizeSearch('Самарканд'), normalizeSearch('Samarqand'));
  assert.equal(normalizeSearch('хаво'), normalizeSearch('havo'));
  assert.equal(normalizeSearch('цемент'), normalizeSearch('sement'));
  assert.equal(normalizeSearch('Чирчиқ'), normalizeSearch('Chirchiq'));
  assert.ok(searchVariants(normalizeSearch('Ташкент')).includes('toshkent'));
  const ids = db.all(`SELECT id FROM listings WHERE status = 'active' ORDER BY id LIMIT 2`).map((r) => r.id);
  const set = (id, title, city) => {
    db.run('UPDATE listings SET title = ?, city = ? WHERE id = ?', title, city, id);
    db.run('UPDATE listings SET search_text = ? WHERE id = ?', L.buildSearchText(db.get('SELECT * FROM listings WHERE id = ?', id)), id);
  };
  set(ids[0], 'Фронтальный погрузчик Цементный завод', 'Ташкент');
  set(ids[1], "Frontal yuklagich XGMA Qarshi", 'Qarshi');
  const find = async (q) => (await api('GET', `/api/v1/listings?q=${encodeURIComponent(q)}`)).body.items.map((x) => x.id);
  for (const q of ['pogruzchik', 'yuklagich', 'Погрузчик', 'юклагич', 'loader']) {
    const got = await find(q);
    assert.ok(got.includes(ids[0]) && got.includes(ids[1]), `${q}: ${got}`);
  }
  assert.ok((await find('Toshkent yuklagich')).includes(ids[0]));
  // Viloyat nomi va bitim turi ham qidiriladi
  const r0 = db.get('SELECT country, region, deal_type FROM listings WHERE id = ?', ids[0]);
  if (r0.region) assert.ok((await find(require('../src/geo').regionName(r0.country, r0.region, 'ru'))).includes(ids[0]));
  db.run(`UPDATE listings SET deal_type = 'rent' WHERE id = ?`, ids[1]);
  db.run('UPDATE listings SET search_text = ? WHERE id = ?', L.buildSearchText(db.get('SELECT * FROM listings WHERE id = ?', ids[1])), ids[1]);
  assert.ok((await find('аренда погрузчик')).includes(ids[1]));
  assert.ok((await find('ijara')).includes(ids[1]));
  assert.ok((await find('sement')).includes(ids[0]));
  assert.ok((await find('Карши')).includes(ids[1]));
  assert.ok((await find('хгма')).includes(ids[1]));
  // Takliflar ham ikkala yozuvda
  const sug = await api('GET', `/api/v1/search/suggest?q=${encodeURIComponent('юклагич')}`);
  assert.ok(sug.body.total >= 2);
});

test('model katalogi: /models, marka va model sahifalari, SEO va sitemap', async () => {
  const idx = await api('GET', '/api/v1/models');
  const jcb = idx.body.brands.find((b) => b.slug === 'jcb');
  assert.ok(jcb && jcb.models.some((m) => m.slug === '3cx'), JSON.stringify(idx.body.brands.slice(0, 3)));
  const br = await api('GET', '/api/v1/models/jcb');
  assert.equal(br.status, 200);
  assert.ok(br.body.listings.length >= 1);
  const m = await api('GET', '/api/v1/models/jcb/3cx', { lang: 'uz' });
  assert.equal(m.status, 200);
  assert.equal(m.body.model.name, '3CX');
  assert.ok(m.body.listings.length >= 1);
  assert.ok(m.body.parts.length >= 1, 'JCB 3CX ga mos zapchastlar');
  assert.ok(m.body.stats.total >= 1);
  assert.equal((await api('GET', '/api/v1/models/jcb/no-such')).status, 404);
  assert.equal((await api('GET', '/api/v1/models/nobrand')).status, 404);
  // Serverda tayyorlangan sahifa (qidiruv botlari uchun)
  const html = await (await fetch(`${base}/model/jcb/3cx?lang=uz`)).text();
  assert.match(html, /<title>[^<]*JCB 3CX/);
  assert.match(html, /<h1>[^<]*JCB 3CX/);
  assert.match(html, /application\/ld\+json/);
  assert.equal((await fetch(`${base}/models`)).status, 200);
  const sm = await (await fetch(`${base}/sitemap-main.xml`)).text();
  assert.match(sm, /\/model\/jcb\/3cx/);
  // E'lon sahifasida model havolasi
  const lid = db.get(`SELECT id FROM listings WHERE status = 'active' AND brand = 'JCB' AND model = '3CX' LIMIT 1`).id;
  assert.equal((await api('GET', `/api/v1/listings/${lid}`)).body.model_url, '/model/jcb/3cx');
});

test("zapchastni topib beramiz: qisqa so'rov, mos do'konlarga xabar", async () => {
  const buyer = await login('+998935559911');
  const seller = db.get(`SELECT user_id FROM listings WHERE status = 'active' AND kind = 'part' AND search_text LIKE '%jcb%' LIMIT 1`).user_id;
  const before = db.get(`SELECT COUNT(*) AS n FROM notifications WHERE user_id = ? AND type = 'request_match'`, seller).n;
  const r = await api('POST', '/api/v1/parts/find', { token: buyer.token, body: { name: 'Gidravlika filtri', part_number: '32/925346', machine: 'JCB 3CX 2019', quantity: '2', region: 'tashkent' } });
  assert.equal(r.status, 201, JSON.stringify(r.body));
  assert.equal(r.body.want, 'part');
  assert.ok(r.body.notified_sellers >= 1);
  assert.ok(db.get(`SELECT COUNT(*) AS n FROM notifications WHERE user_id = ? AND type = 'request_match'`, seller).n > before);
  const x = db.get('SELECT * FROM requests WHERE id = ?', r.body.id);
  assert.equal(x.status, 'open');
  assert.match(x.title, /Gidravlika filtri 32\/925346 — JCB 3CX/);
  assert.equal((await api('POST', '/api/v1/parts/find', { token: buyer.token, body: { name: 'ab' } })).status, 422);
  assert.equal((await api('POST', '/api/v1/parts/find', { body: { name: 'Filtr' } })).status, 401);
});

test("elektron vizitka: /u/manzil, QR, vizitka va stiker, SEO", async () => {
  const s = db.get(`SELECT * FROM specialists WHERE status = 'active' AND demo = 0 ORDER BY id LIMIT 1`) || db.get(`SELECT * FROM specialists WHERE status = 'active' ORDER BY id LIMIT 1`);
  const v = await api('GET', `/api/v1/specialists/${s.id}`);
  assert.match(v.body.slug, /^[a-z0-9-]+-(mexanik|haydovchi)(-\d+)?$/);
  assert.equal(v.body.card_url, `/u/${v.body.slug}`);
  // Manzil bo'yicha ham ochiladi
  const bySlug = await api('GET', `/api/v1/specialists/${v.body.slug}`);
  assert.equal(bySlug.body.id, s.id);
  assert.equal((await api('GET', '/api/v1/specialists/no-such-usta')).status, 404);
  // QR va vizitka SVG
  const qr = await fetch(`${base}/u/${v.body.slug}/qr.svg`);
  assert.equal(qr.status, 200);
  assert.match(qr.headers.get('content-type'), /svg/);
  assert.match(await qr.text(), /<path d="M/);
  const card = await (await fetch(`${base}/u/${v.body.slug}/vizitka.svg`)).text();
  assert.match(card, /HEMU/);
  // Ochiq vizitkada telefon yo'q; egasining kaliti bilan — bor
  const ownerPhone = db.get('SELECT phone FROM users WHERE id = ?', s.user_id).phone;
  assert.ok(!card.includes(ownerPhone));
  const key = require('../src/lib/vizitka').ownerKey(v.body.slug);
  const own = await (await fetch(`${base}/u/${v.body.slug}/vizitka.svg?k=${key}`)).text();
  if (!/^\+0+/.test(ownerPhone)) assert.ok(own.includes(ownerPhone));
  assert.ok(!(await (await fetch(`${base}/u/${v.body.slug}/vizitka.svg?k=${'0'.repeat(20)}`)).text()).includes(ownerPhone));
  assert.equal(v.body.card_key, undefined, 'begonaga kalit berilmaydi');
  assert.match(card, new RegExp(`/u/${v.body.slug}`));
  assert.equal((await fetch(`${base}/u/${v.body.slug}/stiker.svg`)).status, 200);
  // PNG (sharp bor bo'lsa) — 200 yoki rasm yasovchi yo'q bo'lsa 404
  const png = await fetch(`${base}/u/${v.body.slug}/vizitka.png?download=1`);
  assert.ok([200, 404].includes(png.status));
  if (png.status === 200) {
    assert.equal(png.headers.get('content-type'), 'image/png');
    assert.match(png.headers.get('content-disposition'), /attachment/);
  }
  assert.equal((await fetch(`${base}/u/no-such/vizitka.svg`)).status, 404);
  // Sahifa: serverda sarlavha va og:image (Telegramda vizitka rasmi chiqadi)
  const html = await (await fetch(`${base}/u/${v.body.slug}`)).text();
  assert.match(html, new RegExp(`og:image" content="[^"]*/u/${v.body.slug}/vizitka\\.png`));
  assert.match(html, /<h1>/);
  const sm = await (await fetch(`${base}/sitemap-main.xml`)).text();
  assert.match(sm, new RegExp(`/u/${v.body.slug}`));
  // Yangi profil ham manzil oladi
  const mech = await login('+998935557711');
  const up = await api('PUT', '/api/v1/me/specialist?kind=mechanic', { token: mech.token, body: { kind: 'mechanic', headline: 'Gidravlika ustasi JCB', about: 'Gidravlika va dvigatel ta\'miri, obyektga chiqaman', experience_years: 5, skills: ['hydraulics'], region: 'tashkent', city: 'Chirchiq', rate: 100000, rate_unit: 'hour' } });
  assert.ok(up.status < 300, JSON.stringify(up.body));
  const mine = db.get('SELECT slug FROM specialists WHERE user_id = ?', mech.user.id);
  assert.match(mine.slug, /-mexanik/);
  const ownView = await api('GET', `/api/v1/specialists/${mine.slug}`, { token: mech.token });
  assert.equal(ownView.body.card_key, require('../src/lib/vizitka').ownerKey(mine.slug));
});

test("ijara shartlari: tariflar, yetkazish, hududlar; hudud bo'yicha qidiruv", async () => {
  const owner = await login('+998935554466');
  const body = {
    deal_type: 'rent', category: 'special', subcategory: 'excavators', title: 'JCB 3CX ijaraga — operator bilan', with_operator: true,
    brand: 'JCB', model: '3CX', country: 'UZ', region: 'tashkent', currency: 'UZS',
    rent_terms: {
      rates: { hour: '250 000', shift: '1800000', day: 0, month: 'abc' }, shift_hours: 8, min: 'shift', fuel: true,
      delivery: 'paid', delivery_price: '300000', areas: ['samarkand', 'jizzakh', 'no-such-region'], prepay: 30, payment: ['cash', 'transfer', 'bitcoin'],
      available_from: '2030-01-15', hacker: '<script>',
    },
  };
  const r = await api('POST', '/api/v1/listings', { token: owner.token, body });
  assert.equal(r.status, 201, JSON.stringify(r.body));
  const row = db.get('SELECT price, price_unit, rent_terms FROM listings WHERE id = ?', r.body.id);
  assert.equal(Number(row.price), 1800000);
  assert.equal(row.price_unit, 'shift');
  const rt = JSON.parse(row.rent_terms);
  assert.deepEqual(rt.rates, { hour: 250000, shift: 1800000 });
  assert.equal(rt.delivery_price, 300000);
  assert.ok(rt.areas.includes('samarkand') && !rt.areas.includes('no-such-region'));
  assert.deepEqual(rt.payment, ['cash', 'transfer']);
  assert.equal(rt.hacker, undefined);
  const d = await api('GET', `/api/v1/listings/${r.body.id}`, { token: owner.token, lang: 'uz' });
  assert.ok(d.body.rent_terms.rates_fmt.shift);
  assert.ok(d.body.rent_terms.area_names.length >= 1);
  assert.equal(d.body.edit.rent_terms.min, 'shift');
  db.run(`UPDATE listings SET status = 'active' WHERE id = ?`, r.body.id);
  const found = await api('GET', '/api/v1/listings?region=samarkand&deal_type=rent');
  assert.ok(found.body.items.some((x) => x.id === r.body.id));
  const notFound = await api('GET', '/api/v1/listings?region=khorezm&deal_type=rent');
  assert.ok(!notFound.body.items.some((x) => x.id === r.body.id));
  await api('PATCH', `/api/v1/listings/${r.body.id}`, { token: owner.token, body: { deal_type: 'sale' } });
  assert.equal(db.get('SELECT rent_terms FROM listings WHERE id = ?', r.body.id).rent_terms, null);
});

test("usta profili: markalar, shahar, demo belgisi olib tashlanadi, ro'yxatda /u/ manzil", async () => {
  const demo = db.get('SELECT s.*, u.phone FROM specialists s JOIN users u ON u.id = s.user_id WHERE s.demo = 1 LIMIT 1');
  if (demo) {
    const tok = (await login(demo.phone)).token;
    const r = await api('PUT', '/api/v1/me/specialist', { token: tok, body: { kind: demo.kind, headline: 'Gidravlika ustasi JCB va CAT', skills: ['hydraulics'], region: 'tashkent', city: 'Chirchiq', brands: ['JCB', 'CAT', 'Ivanovets'] } });
    assert.equal(r.status, 200, JSON.stringify(r.body));
    const row = db.get('SELECT demo, city, brands FROM specialists WHERE id = ?', demo.id);
    assert.equal(row.demo, 0);
    assert.equal(row.city, 'Chirchiq');
    assert.deepEqual(JSON.parse(row.brands), ['JCB', 'CAT', 'Ivanovets']);
    assert.equal(r.body.card_url, `/u/${r.body.slug}`);
  }
  const list = await api('GET', '/api/v1/specialists?kind=mechanic');
  assert.ok(list.body.items.every((x) => x.card_url && x.card_url.startsWith('/u/')));
});

test("sotuvchi tahlili: haftalik ko'rsatkichlar, bozor narxi, maslahatlar va haftalik hisobot", async () => {
  const l = db.get(`SELECT l.*, u.phone FROM listings l JOIN users u ON u.id = l.user_id WHERE l.status = 'active' AND l.kind = 'equipment' AND l.price_usd > 0 AND l.subcategory_id IS NOT NULL AND u.phone NOT LIKE '+000%' LIMIT 1`);
  assert.ok(l, "sinov uchun faol texnika e'loni yo'q");
  // Shu bo'limda 4 ta arzonroq o'xshash e'lon — narx "bozordan qimmat" chiqishi kerak
  const other = db.get('SELECT id FROM users WHERE id != ? LIMIT 1', l.user_id).id;
  for (const k of [0.6, 0.65, 0.7, 0.75]) {
    db.insert('listings', { user_id: other, deal_type: l.deal_type, kind: l.kind, category_id: l.category_id, subcategory_id: l.subcategory_id, title: `Sinov ${k}`, price: l.price * k, currency: l.currency, price_usd: l.price_usd * k, price_unit: l.price_unit || 'total', country: l.country, status: 'active', published_at: new Date().toISOString().slice(0, 19).replace('T', ' ') });
  }
  db.run(`INSERT INTO listing_stats (listing_id, day, views, phone_reveals) VALUES (?, date('now'), 20, 0) ON CONFLICT (listing_id, day) DO UPDATE SET views = 20, phone_reveals = 0`, l.id);
  db.run(`UPDATE listing_stats SET phone_reveals = 0 WHERE listing_id = ?`, l.id);
  const tok = (await login(l.phone)).token;
  const one = await api('GET', `/api/v1/seller/insights/${l.id}`, { token: tok, lang: 'uz' });
  assert.equal(one.status, 200, JSON.stringify(one.body));
  assert.ok(one.body.week.views >= 20);
  assert.ok(one.body.market && one.body.market.pct > 10, JSON.stringify(one.body.market));
  assert.ok(one.body.tips.some((x) => x.key === 'tip_price_high'));
  assert.ok(one.body.tips.some((x) => x.key === 'tip_no_calls') || one.body.tips.length === 4, JSON.stringify(one.body.tips));
  assert.equal(one.body.week.phones, 0);
  const all = await api('GET', '/api/v1/seller/insights', { token: tok });
  assert.equal(all.status, 200);
  assert.ok(all.body.active >= 1 && all.body.counts.pricey >= 1 && all.body.by_id[l.id]);
  // Begona e'lon tahlili ko'rinmaydi
  const stranger = (await login('+998901112299')).token;
  assert.equal((await api('GET', `/api/v1/seller/insights/${l.id}`, { token: stranger })).status, 404);
  // Haftalik hisobot: dushanba 10:00 (Toshkent) — bir marta yuboriladi
  const insights = require('../src/lib/insights');
  const monday = new Date('2026-11-30T05:00:00Z');
  const before = db.get(`SELECT COUNT(*) AS n FROM notifications WHERE type = 'weekly_report'`).n;
  assert.ok(insights.weeklyReports(monday) >= 1);
  assert.equal(insights.weeklyReports(monday), 0);
  assert.equal(insights.weeklyReports(new Date('2026-12-01T05:00:00Z')), 0); // seshanba
  assert.ok(db.get(`SELECT COUNT(*) AS n FROM notifications WHERE type = 'weekly_report'`).n > before);
  const n = await api('GET', '/api/v1/notifications', { token: tok, lang: 'uz' });
  const wr = (n.body.items || n.body).find((x) => x.type === 'weekly_report');
  assert.ok(wr && /Haftalik hisobot/.test(wr.text) && /qimmat/.test(wr.text), wr && wr.text);
});

test("ustalar uchun bugungi buyurtmalar: hudud, mos yo'nalish, taklif soni", async () => {
  const mech = (await login('+998901112233')).token;
  const put = await api('PUT', '/api/v1/me/specialist', { token: mech, body: { kind: 'mechanic', headline: 'Gidravlika ustasi', skills: ['hydraulics', 'engine'], region: 'tashkent', available: true } });
  assert.equal(put.status, 200, JSON.stringify(put.body));
  const client = (await login('+998901112244')).token;
  const rq = await api('POST', '/api/v1/requests', { token: client, body: { want: 'service', deal_type: 'service', category: 'special', subcategory: 'excavators', title: 'Ekskavator gidravlikasi buzildi', description: 'JCB JS220 gidravlika shlangi yorildi, Chirchiqda turibdi.', region: 'tashkent', currency: 'UZS' } });
  assert.equal(rq.status, 201, JSON.stringify(rq.body));
  const far = await api('POST', '/api/v1/requests', { token: client, body: { want: 'service', deal_type: 'service', category: 'special', subcategory: 'excavators', title: 'Buldozer elektrikasi', description: 'Starter ishlamayapti, Samarqandda.', region: 'samarkand', currency: 'UZS' } });
  assert.equal(far.status, 201);
  const w = await api('GET', '/api/v1/me/work', { token: mech, lang: 'uz' });
  assert.equal(w.status, 200, JSON.stringify(w.body));
  assert.equal(w.body.kind, 'mechanic');
  assert.equal(w.body.scope, 'near');
  assert.ok(w.body.stats.today >= 2 && w.body.stats.today_near >= 1);
  const it = w.body.items.find((x) => x.id === rq.body.id);
  assert.ok(it && it.near && it.is_new && it.match.includes('hydraulics'), JSON.stringify(it));
  assert.ok(!w.body.items.some((x) => x.id === far.body.id), "boshqa viloyat 'yaqin' ro'yxatda bo'lmasligi kerak");
  const allc = await api('GET', '/api/v1/me/work?scope=all&period=today', { token: mech });
  assert.ok(allc.body.items.some((x) => x.id === far.body.id));
  // Taklif yuborilgach — "Takliflarim" soni oshadi va e'londa my_offer bor
  assert.equal((await api('POST', `/api/v1/requests/${rq.body.id}/offers`, { token: mech, body: { message: 'Bugun kelaman, shlang bor', price: 300000 } })).status, 201);
  const w2 = await api('GET', '/api/v1/me/work', { token: mech });
  assert.equal(w2.body.stats.my_offers, 1);
  assert.ok(w2.body.items.find((x) => x.id === rq.body.id).my_offer);
  // Mijoz o'z so'rovini ustalar ro'yxatida ko'rmaydi
  const own = await api('GET', '/api/v1/me/work?scope=all', { token: client });
  assert.ok(!own.body.items.some((x) => x.id === rq.body.id));
});

test("e'lon nusxasi: barcha maydonlar va rasmlar bilan yangi qoralama, begona e'lonni nusxalab bo'lmaydi", async () => {
  const owner = await login('+998901117711');
  const cr = await api('POST', '/api/v1/listings', { token: owner.token, body: { category: 'special', subcategory: 'excavators', deal_type: 'sale', title: 'JCB 3CX 2019', brand: 'JCB', model: '3CX', year: 2019, condition: 'used', price: 450000000, currency: 'UZS', country: 'UZ', region: 'tashkent' } });
  assert.equal(cr.status, 201, JSON.stringify(cr.body));
  const fd = new FormData();
  fd.append('files[]', new Blob([PNG], { type: 'image/png' }), 'a.png');
  const ph = await api('POST', `/api/v1/listings/${cr.body.id}/photos`, { token: owner.token, form: fd });
  assert.equal(ph.status, 201, JSON.stringify(ph.body));
  const cp = await api('POST', `/api/v1/listings/${cr.body.id}/copy`, { token: owner.token });
  assert.equal(cp.status, 201, JSON.stringify(cp.body));
  assert.notEqual(cp.body.id, cr.body.id);
  const row = db.get('SELECT * FROM listings WHERE id = ?', cp.body.id);
  assert.equal(row.status, 'draft');
  assert.equal(row.brand, 'JCB');
  assert.equal(row.model, '3CX');
  assert.equal(row.price, 450000000);
  const p1 = db.all('SELECT path FROM listing_photos WHERE listing_id = ?', cr.body.id).map((x) => x.path);
  const p2 = db.all('SELECT path FROM listing_photos WHERE listing_id = ?', cp.body.id).map((x) => x.path);
  assert.equal(p2.length, p1.length);
  assert.ok(p2.every((x) => !p1.includes(x)), 'rasm fayllari alohida nusxalanishi kerak');
  assert.ok(p2.every((x) => fs.existsSync(path.join(process.env.UPLOAD_DIR, x))));
  const stranger = await login('+998901117722');
  assert.equal((await api('POST', `/api/v1/listings/${cr.body.id}/copy`, { token: stranger.token })).status, 403);
});

test("kompaniya qisqa manzili (bepul), servis xaritasi va texnika tarixi", async () => {
  // Kompaniya: tarifsiz ham qisqa manzil oladi; hemu.uz/nom -> kompaniya sahifasi
  const own = db.get(`SELECT c.id, u.phone FROM companies c JOIN users u ON u.id = c.owner_id WHERE c.blocked = 0 AND (c.store_until IS NULL OR c.store_until < datetime('now')) LIMIT 1`);
  assert.ok(own, 'tarifsiz kompaniya kerak');
  const tok = (await login(own.phone)).token;
  assert.equal((await api('PATCH', '/api/v1/my/store', { token: tok, body: { slug: 'catalog' } })).status, 422, 'sayt sahifasi nomi band');
  const ok = await api('PATCH', '/api/v1/my/store', { token: tok, body: { slug: 'sinov-diler' } });
  assert.equal(ok.status, 200, JSON.stringify(ok.body));
  assert.equal((await api('PATCH', '/api/v1/my/store', { token: tok, body: { tagline: 'x' } })).status, 402, 'bezaklar tarifda qoladi');
  const r1 = await fetch(`${base}/sinov-diler`, { redirect: 'manual' });
  assert.equal(r1.status, 302);
  assert.equal(r1.headers.get('location'), `/company/${own.id}`);
  assert.equal((await fetch(`${base}/catalog`, { redirect: 'manual' })).status, 200);
  const cv = await api('GET', `/api/v1/companies/${own.id}`);
  assert.equal(cv.body.short_url, '/sinov-diler');
  // Servis xaritasi: ta'mirlash faoliyatli kompaniya filiali bilan
  db.run(`UPDATE companies SET activities = '["repair","parts"]' WHERE id = ?`, own.id);
  db.run(`INSERT INTO company_branches (company_id, name, country, region, city, address, lat, lng) VALUES (?, 'Servis markazi', 'UZ', 'tashkent', 'Chirchiq', 'Amir Temur 1', 41.47, 69.58)`, own.id);
  const m = await api('GET', '/api/v1/service-map?type=repair');
  assert.equal(m.status, 200);
  assert.ok(m.body.companies.some((c) => c.id === own.id && c.on_map));
  assert.ok(m.body.points.some((p) => p.company_id === own.id && p.lat === 41.47));
  // Texnika tarixi: bir xil seriya raqamli ikki e'lon, narx o'zgarishi
  const l = db.get(`SELECT id FROM listings WHERE status = 'active' AND kind = 'equipment' LIMIT 1`);
  db.run(`UPDATE listings SET serial_number = 'JCB-3CX-123456' WHERE id = ?`, l.id);
  db.run(`INSERT INTO price_history (listing_id, price, currency, changed_at) VALUES (?, 500, 'USD', '2026-01-01'), (?, 450, 'USD', '2026-02-01')`, l.id, l.id);
  const h = await api('GET', '/api/v1/machine-history?serial=jcb 3cx 123456', { lang: 'uz' });
  assert.equal(h.status, 200, JSON.stringify(h.body));
  assert.equal(h.body.listings, 1);
  assert.ok(h.body.events.some((e) => e.type === 'price_down'));
  assert.ok(!JSON.stringify(h.body).includes('JCB3CX123456'), "to'liq raqam qaytarilmaydi");
  assert.equal((await api('GET', `/api/v1/machine-history?listing=${l.id}`)).body.listings, 1);
  assert.equal((await api('GET', '/api/v1/machine-history?serial=12')).status, 422);
});
