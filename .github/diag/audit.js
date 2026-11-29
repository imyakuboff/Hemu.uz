// Mexanik va haydovchi bo'limlari: har bir sahifa va amal — JS xatolar, 4xx/5xx, ekrandan chiqish, skrinshot
const { chromium, devices } = require('playwright');
const fs = require('fs');
const note = (s) => console.log(`::notice::${s}`);
const warn = (s) => console.log(`::warning::${s}`);
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const LOCAL = 'http://127.0.0.1:4799';
fs.mkdirSync('shots', { recursive: true });

async function check(p, name, errs) {
  await sleep(1800);
  const ov = await p.evaluate(() => {
    const W = document.documentElement.clientWidth;
    const bad = [...document.querySelectorAll('main *')].filter((el) => { const r = el.getBoundingClientRect(); return r.width > 0 && (r.right > W + 2 || r.left < -2); }).slice(0, 3).map((el) => `${el.tagName.toLowerCase()}.${String(el.className).split(' ')[0]}`);
    return { scroll: document.documentElement.scrollWidth > W + 2, bad, empty: !document.querySelector('main')?.innerText.trim() };
  });
  const msg = `${name}: ${ov.scroll ? 'GORIZONTAL SCROLL ' + ov.bad.join(',') : 'ok'}${ov.empty ? ' BO\'SH' : ''}${errs.length ? ' XATO: ' + errs.splice(0).join(' | ') : ''}`;
  (ov.scroll || ov.empty || msg.includes('XATO') ? warn : note)(msg);
  await p.screenshot({ path: `shots/${name}.png`, fullPage: true });
}
function watch(p) {
  const errs = [];
  p.on('pageerror', (e) => errs.push(`JS ${e.message}`));
  p.on('response', (r) => { const u = r.url(); if (r.status() >= 400 && !u.includes('/ws') && !u.includes('favicon')) errs.push(`${r.status()} ${u.replace(/^https?:\/\/[^/]+/, '')}`); });
  p.on('dialog', (d) => { errs.push(`DIALOG ${d.message()}`); d.dismiss(); });
  return errs;
}

(async () => {
  const b = await chromium.launch();
  // ---------- 1) Haqiqiy sayt, mehmon ----------
  {
    const ctx = await b.newContext({ ...devices['iPhone 13'], locale: 'uz' });
    await ctx.addInitScript(() => { try { localStorage.setItem('mx_lang', 'uz'); } catch {} });
    const p = await ctx.newPage(); const errs = watch(p);
    const B = 'https://hemu.uz';
    for (const [n, u] of [['p-mexanik', '/mechanic'], ['p-mexanik-vakansiya', '/mechanic?tab=jobs'], ['p-haydovchi', '/driver'], ['p-haydovchi-vakansiya', '/driver?tab=jobs'], ['p-repair', '/transport-repair'], ['p-resume-mehmon', '/resume?kind=mechanic'], ['p-mexanik-chaqirish', '/request/new?want=service'], ['p-urgent', '/urgent']]) {
      await p.goto(B + u, { waitUntil: 'load' }); await check(p, n, errs);
    }
    await p.goto(B + '/mechanic', { waitUntil: 'load' }); await sleep(1500);
    const chip = p.locator('.chips a.chip').first(); const chipTxt = await chip.innerText().catch(() => '');
    await chip.click().catch(() => {}); await check(p, 'p-mexanik-filtr', errs); note(`filtr "${chipTxt}" -> ${await p.locator('.results-head h2').innerText().catch(() => '?')} url=${p.url().replace(B, '')}`);
    await p.goto(B + '/mechanic', { waitUntil: 'load' }); await sleep(1200);
    await p.fill('[data-sq] input[name=q]', 'gidravlika'); await p.press('[data-sq] input[name=q]', 'Enter'); await check(p, 'p-mexanik-qidiruv', errs);
    note(`qidiruv gidravlika -> ${await p.locator('.results-head h2').innerText().catch(() => '?')}`);
    await p.goto(B + '/driver', { waitUntil: 'load' }); await sleep(1500);
    const first = p.locator('a.person').first(); const href = await first.getAttribute('href').catch(() => null); note(`haydovchi kartasi havolasi: ${href}`);
    if (href) { await first.click(); await check(p, 'p-haydovchi-profil', errs); }
    await p.locator('[data-phone]').click().catch(() => {}); await sleep(800); note(`mehmon telefon bosdi -> login oynasi: ${await p.locator('.modal, [data-login-modal], dialog').count()}`);
    await p.goto(B + '/mechanic', { waitUntil: 'load' }); await sleep(1200);
    await p.locator('[data-post-job]').click().catch(() => {}); await sleep(800); note(`mehmon vakansiya bosdi -> modal: ${await p.locator('.modal').count()}`);
    await ctx.close();
  }
  // ---------- 1b) Lokal nusxa, mehmon ----------
  {
    const ctx = await b.newContext({ ...devices['iPhone 13'], locale: 'uz' });
    await ctx.addInitScript(() => { try { localStorage.setItem('mx_lang', 'uz'); localStorage.setItem('mx_ios_hint', '1'); } catch {} });
    const p = await ctx.newPage(); const errs = watch(p);
    await p.goto(LOCAL + '/resume?kind=mechanic', { waitUntil: 'load' }); await check(p, 'g-resume-mehmon', errs);
    await p.goto(LOCAL + '/mechanic', { waitUntil: 'load' }); await check(p, 'g-mexanik', errs);
    const h = await p.locator('a.person').nth(1).getAttribute('href'); await p.goto(LOCAL + h, { waitUntil: 'load' }); await check(p, 'g-profil', errs);
    note(`mehmon profil: pastki panel=${await p.locator('.contact-bar').count()} stats=${await p.locator('.sp-stats > div').count()}`);
    await p.locator('[data-cb-phone]').click().catch(() => {}); await sleep(800); note(`pastki qo'ng'iroq -> login oynasi: ${await p.locator('.modal').count()}`);
    await ctx.close();
  }
  // ---------- 2) Lokal nusxa, kirgan foydalanuvchi ----------
  {
    const lr = await (await fetch(`${LOCAL}/api/v1/auth/login`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ login: '+998935551122', password: 'Pentest2026x' }) })).json();
    if (!lr.token) { warn('lokal login yo\'q: ' + JSON.stringify(lr).slice(0, 200)); return; }
    for (const [dev, opts] of [['tel', devices['iPhone 13']], ['pc', { viewport: { width: 1366, height: 900 } }]]) {
      const ctx = await b.newContext({ ...opts, locale: 'uz' });
      await ctx.addInitScript((tk) => { try { localStorage.setItem('mx_token', tk); localStorage.setItem('mx_lang', 'uz'); localStorage.setItem('mx_ios_hint', '1'); } catch {} }, lr.token);
      const p = await ctx.newPage(); const errs = watch(p);
      await p.goto(`${LOCAL}/resume?kind=mechanic`, { waitUntil: 'load' }); await check(p, `l-${dev}-resume-bosh`, errs);
      if (dev === 'tel') {
        // Mexanik profilini to'ldirish
        await p.locator('[data-skills] .res-chip').nth(0).click(); await p.locator('[data-skills] .res-chip').nth(2).click();
        await p.locator('.res-chip:has(input[name=exp])').nth(2).click().catch(() => {});
        await p.selectOption('select[name=region]', { index: 1 });
        await p.fill('input[name=rate]', '150000');
        await p.locator('.res-chip:has(input[name=brands][value=JCB])').click().catch((e) => warn('marka chip: ' + e.message));
        await p.locator('.res-chip:has(input[name=brands][value=Komatsu])').click().catch(() => {});
        await p.fill('input[name=brands_other]', 'Bobcat');
        await p.fill('form input[name=city]', 'Chirchiq');
        await p.click('.res-submit button'); await sleep(2500);
        note(`saqlangandan keyin manzil: ${p.url().replace(LOCAL, '')}`);
        await check(p, `l-${dev}-profil-ega`, errs);
        note(`profil matni: marka JCB=${await p.locator('main :text("JCB")').count()} Bobcat=${await p.locator('main :text("Bobcat")').count()} shahar=${await p.locator('main :text("Chirchiq")').count()}`);
        note(`vizitka bloki: ${await p.locator('.viz').count()} yuklab olish tugmalari: ${await p.locator('.viz a[download]').count()}`);
        const dl = await p.locator('.viz a[download]').first().getAttribute('href').catch(() => null);
        if (dl) { const r = await fetch(LOCAL + dl); note(`vizitka yuklab olish: ${r.status} ${r.headers.get('content-type')}`); }
        // Haydovchiga almashtirish
        await p.goto(`${LOCAL}/resume?kind=driver`, { waitUntil: 'load' }); await sleep(1500);
        await check(p, `l-${dev}-resume-haydovchi`, errs);
        note(`haydovchi: litsenziya bloki ko'rinadimi: ${await p.locator('[data-lic]').isVisible()}`);
        // Vakansiya joylash
        await p.goto(`${LOCAL}/driver`, { waitUntil: 'load' }); await sleep(1500);
        await p.locator('[data-post-job]').click(); await sleep(800);
        await check(p, `l-${dev}-vakansiya-modal`, errs);
        const m = p.locator('.modal');
        const inputs = await m.locator('input, textarea, select').evaluateAll((els) => els.map((e) => `${e.tagName.toLowerCase()}[${e.name}]`));
        note(`vakansiya formasi maydonlari: ${inputs.join(' ')}`);
        await m.locator('[name=title]').fill('Ekskavator operatori kerak').catch(() => {});
        await m.locator('[name=description]').fill('Toshkent viloyatida obyekt, JCB 3CX, tajriba 3 yildan').catch(() => {});
        await m.locator('[name=salary_min], [name=salary]').first().fill('8000000').catch(() => {});
        await m.locator('select[name=region]').selectOption({ index: 1 }).catch(() => {});
        await m.locator('button.btn-primary').last().click().catch(() => {}); await sleep(2000);
        await check(p, `l-${dev}-vakansiya-keyin`, errs);
        note(`vakansiyalar soni: ${await p.locator('.order').count()} url=${p.url().replace(LOCAL, '')}`);
        // Boshqa profilni ko'rish: telefon va yozish
        await p.goto(`${LOCAL}/mechanic`, { waitUntil: 'load' }); await sleep(1500);
        note(`lokal kartalar havolalari: ${(await p.locator('a.person').evaluateAll((a) => a.slice(0, 4).map((x) => x.getAttribute('href')))).join(' ')}`);
        const other = p.locator('a.person').first(); await other.click().catch(() => {}); await sleep(1500);
        await p.locator('[data-phone]').click().catch(() => {}); await sleep(1200);
        note(`telefon ochildi: ${await p.locator('a[href^="tel:"]').count()}`);
        await check(p, `l-${dev}-boshqa-profil`, errs);
        await p.locator('[data-write]').click().catch(() => {}); await sleep(800); await check(p, `l-${dev}-yozish-modal`, errs);
        // Mexanik chaqirish formasi
        await p.goto(`${LOCAL}/request/new?want=service`, { waitUntil: 'load' }); await check(p, `l-${dev}-mexanik-chaqirish`, errs);
      } else {
        for (const [n, u] of [['mexanik', '/mechanic'], ['haydovchi', '/driver']]) { await p.goto(LOCAL + u, { waitUntil: 'load' }); await check(p, `l-${dev}-${n}`, errs); }
        const href = await p.locator('a.person').first().getAttribute('href').catch(() => null);
        if (href) { await p.goto(LOCAL + href, { waitUntil: 'load' }); await check(p, `l-${dev}-profil`, errs); }
      }
      await ctx.close();
    }
  }
  await b.close();
})().catch((e) => { console.log(`::error::${e.stack}`); process.exit(1); });
