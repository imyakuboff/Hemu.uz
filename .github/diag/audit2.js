// Yangi sahifalar: /work (usta) va /my/insights (sotuvchi) — telefon va kompyuter, skrinshot va xatolar
const { chromium, devices } = require('playwright');
const fs = require('fs');
const note = (s) => console.log(`::notice::${s}`);
const warn = (s) => console.log(`::warning::${s}`);
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const L = 'http://127.0.0.1:4799';
fs.mkdirSync('shots', { recursive: true });
const post = async (url, token, body) => (await fetch(L + '/api/v1' + url, { method: 'POST', headers: { 'Content-Type': 'application/json', ...(token ? { Authorization: `Bearer ${token}` } : {}) }, body: JSON.stringify(body) })).json();
const get = async (url, token) => (await fetch(L + '/api/v1' + url, { headers: { Authorization: `Bearer ${token}`, 'X-Lang': 'uz' } })).json();
async function check(p, name, errs) {
  await sleep(1800);
  const ov = await p.evaluate(() => { const W = document.documentElement.clientWidth; return { scroll: document.documentElement.scrollWidth > W + 2, bad: [...document.querySelectorAll('main *')].filter((el) => { const r = el.getBoundingClientRect(); return r.width > 0 && r.right > W + 2; }).slice(0, 3).map((el) => `${el.tagName}.${String(el.className).split(' ')[0]}`) }; });
  const msg = `${name}: ${ov.scroll ? 'GORIZONTAL ' + ov.bad.join(',') : 'ok'}${errs.length ? ' XATO: ' + errs.splice(0).join(' | ') : ''}`;
  (ov.scroll || msg.includes('XATO') ? warn : note)(msg);
  await p.screenshot({ path: `shots/${name}.png`, fullPage: true });
}
(async () => {
  const mech = (await post('/auth/login', null, { login: '+998935551122', password: 'Pentest2026x' })).token;
  const seller = (await post('/auth/login', null, { login: '+998901234567', password: 'Pentest2026x' })).token;
  const client = (await post('/auth/login', null, { login: '+998977778899', password: 'Pentest2026x' })).token;
  note(`login: mech=${!!mech} seller=${!!seller} client=${!!client}`);
  const spec = await get('/me/specialist', mech);
  note(`mexanik hududi: ${spec?.location?.region}`);
  for (const [title, d, reg] of [['Ekskavator gidravlikasi oqyapti', "JCB 3CX gidravlika nasosi shovqin qilyapti, shlangdan moy oqyapti. Obyektda turibdi.", spec?.location?.region || 'tashkent-city'], ['Buldozer dvigateli o\'t olmayapti', 'Shantui SD16 dvigateli ertalab o\'t olmayapti, starter aylanyapti.', 'samarkand'], ['Kran konditsioneri ishlamayapti', 'XCMG avtokran kabinasida konditsioner sovutmayapti.', spec?.location?.region || 'tashkent-city']]) {
    const r = await post('/requests', client, { want: 'service', deal_type: 'service', category: 'special', subcategory: 'excavators', title, description: d, region: reg, currency: 'UZS', budget_max: 800000 });
    if (!r.id) warn('so\'rov: ' + JSON.stringify(r).slice(0, 200));
  }
  const w = await get('/me/work', mech);
  note(`/me/work: kind=${w.kind} scope=${w.scope} today=${w.stats?.today} near=${w.stats?.today_near} items=${w.items?.length} match=${JSON.stringify(w.items?.map((x) => x.match))}`);
  const ins = await get('/seller/insights', seller);
  note(`/seller/insights: active=${ins.active} counts=${JSON.stringify(ins.counts)} attention=${ins.attention?.length}`);
  const b = await chromium.launch();
  for (const [dev, opts] of [['tel', devices['iPhone 13']], ['pc', { viewport: { width: 1366, height: 900 } }]]) {
    for (const [who, tok, pages] of [['usta', mech, [['work', '/work'], ['mexanik', '/mechanic']]], ['sotuvchi', seller, [['tahlil', '/my/insights'], ['elonlarim', '/my/listings']]]]) {
      const ctx = await b.newContext({ ...opts, locale: 'uz' });
      await ctx.addInitScript((tk) => { try { localStorage.setItem('mx_token', tk); localStorage.setItem('mx_lang', 'uz'); localStorage.setItem('mx_ios_hint', '1'); } catch {} }, tok);
      const p = await ctx.newPage(); const errs = [];
      p.on('pageerror', (e) => errs.push(`JS ${e.message}`));
      p.on('response', (r) => { if (r.status() >= 400 && !r.url().includes('favicon')) errs.push(`${r.status()} ${r.url().replace(L, '')}`); });
      for (const [n, u] of pages) { await p.goto(L + u, { waitUntil: 'load' }); await check(p, `${dev}-${who}-${n}`, errs); }
      if (who === 'usta' && dev === 'tel') {
        await p.goto(L + '/work', { waitUntil: 'load' }); await sleep(1500);
        await p.locator('[data-offer]').first().click(); await sleep(900); await check(p, `${dev}-usta-taklif-modal`, errs);
        await p.fill('.modal textarea[name=message]', 'Bugun soat 15:00 da kelaman, ehtiyot qismlar bor'); await p.fill('.modal input[name=price]', '500000');
        await p.locator('.modal button.btn-primary').click(); await sleep(1800); await check(p, `${dev}-usta-taklifdan-keyin`, errs);
        note(`taklif yuborildi belgisi: ${await p.locator('.wk-item .tag.green').count()}`);
        await p.goto(L + '/work?scope=all', { waitUntil: 'load' }); await check(p, `${dev}-usta-work-all`, errs);
      }
      if (who === 'sotuvchi') {
        await p.goto(L + '/my/insights', { waitUntil: 'load' }); await sleep(1500);
        await p.locator('[data-ins]').first().click().catch((e) => warn('ins tugma: ' + e.message)); await sleep(1500); await check(p, `${dev}-sotuvchi-modal`, errs);
      }
      await ctx.close();
    }
  }
  await b.close();
})().catch((e) => { console.log(`::error::${e.stack}`); process.exit(1); });
