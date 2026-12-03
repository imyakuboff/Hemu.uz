// Sotuvchi uchun e'lon tahlili: haftalik ko'rish va qo'ng'iroqlar, bozor narxi bilan solishtirish, aniq maslahatlar
// va har dushanba keladigan haftalik hisobot.
const db = require('../db');
const money = require('./money');
const { notify } = require('./notify');

const DAY = (n) => `-${n} days`;

// Haftalik ko'rsatkichlar (oxirgi 7 kun va undan oldingi 7 kun)
function weekStats(ids) {
  if (!ids.length) return { views: 0, phones: 0, favs: 0, prev_views: 0, prev_phones: 0 };
  const inList = ids.map(() => '?').join(',');
  const q = (from, to) => db.get(
    `SELECT COALESCE(SUM(views), 0) AS v, COALESCE(SUM(phone_reveals), 0) AS p, COALESCE(SUM(favorites), 0) AS f
     FROM listing_stats WHERE listing_id IN (${inList}) AND day > date('now', ?) AND day <= date('now', ?)`,
    ...ids, DAY(from), DAY(to),
  );
  const a = q(7, 0);
  const b = q(14, 7);
  return { views: a.v, phones: a.p, favs: a.f, prev_views: b.v, prev_phones: b.p };
}

// O'xshash e'lonlar: bir xil bo'lim va bitim turi; marka/model bo'lsa — shular bo'yicha (kamida 3 ta bo'lsa)
function similarPrices(l) {
  const base = `SELECT price_usd FROM listings WHERE status = 'active' AND id != ? AND deal_type = ? AND kind = ? AND price_usd > 0 AND COALESCE(price_unit, 'total') = ?`;
  const unit = l.price_unit || 'total';
  const tries = [];
  if (l.brand && l.model) tries.push([`${base} AND subcategory_id IS ? AND LOWER(brand) = LOWER(?) AND LOWER(model) = LOWER(?)`, [l.subcategory_id, l.brand, l.model], 'model']);
  if (l.brand) tries.push([`${base} AND subcategory_id IS ? AND LOWER(brand) = LOWER(?)`, [l.subcategory_id, l.brand], 'brand']);
  tries.push([`${base} AND subcategory_id IS ?`, [l.subcategory_id], 'category']);
  for (const [sql, extra, level] of tries) {
    const rows = db.all(`${sql} LIMIT 400`, l.id, l.deal_type, l.kind, unit, ...extra).map((r) => r.price_usd).sort((a, b) => a - b);
    if (rows.length >= 3) return { prices: rows, level };
  }
  return null;
}

// O'rtacha ko'rish: shu bo'limdagi faol e'lonlar 7 kunda o'rtacha necha marta ko'rilgan
function categoryAvgViews(l) {
  const r = db.get(
    `SELECT COUNT(DISTINCT l.id) AS n, COALESCE(SUM(s.views), 0) AS v FROM listings l
     LEFT JOIN listing_stats s ON s.listing_id = l.id AND s.day > date('now', '-7 days')
     WHERE l.status = 'active' AND l.subcategory_id IS ? AND l.deal_type = ?`,
    l.subcategory_id, l.deal_type,
  );
  return r.n >= 3 ? r.v / r.n : null;
}

function listingInsight(l, lang = 'uz', currency = 'USD') {
  const week = weekStats([l.id]);
  const photos = db.get('SELECT COUNT(*) AS n FROM listing_photos WHERE listing_id = ?', l.id).n;
  const fmt = (usd) => {
    const v = money.fromUsd(usd, currency);
    return v === null ? null : money.formatAmount(money.roundNice(v, currency), currency, lang);
  };
  let market = null;
  if (l.price_usd > 0) {
    const sim = similarPrices(l);
    if (sim) {
      const p = sim.prices;
      const median = p[Math.floor(p.length / 2)];
      const cheaper = p.filter((x) => x < l.price_usd).length; // nechta e'lon sizdan arzon
      market = {
        n: p.length,
        level: sim.level,
        median: fmt(median),
        min: fmt(p[0]),
        max: fmt(p[p.length - 1]),
        pct: Math.round(((l.price_usd - median) / median) * 100), // +12 = bozordan 12% qimmat
        cheaper_than_pct: Math.round(((p.length - cheaper) / p.length) * 100), // e'lonlarning necha foizidan arzon
      };
    }
  }
  const avg = categoryAvgViews(l);
  const ageDays = l.published_at ? Math.floor((Date.now() - Date.parse(`${l.published_at.replace(' ', 'T')}Z`)) / 864e5) : 0;
  const bumpedDays = l.bumped_at ? Math.floor((Date.now() - Date.parse(`${l.bumped_at.replace(' ', 'T')}Z`)) / 864e5) : ageDays;

  // Maslahatlar — eng muhimi birinchi
  const tips = [];
  if (market && market.pct >= 10) tips.push({ key: 'tip_price_high', params: { pct: market.pct, median: market.median }, level: 'warn' });
  if (!l.price && l.deal_type !== 'service') tips.push({ key: 'tip_no_price', level: 'warn' });
  if (l.kind === 'part' ? photos < 2 : photos < 3) tips.push({ key: l.kind === 'part' ? 'tip_photos_part' : 'tip_photos', params: { n: photos }, level: 'warn' });
  else if (photos < 6 && l.kind === 'equipment') tips.push({ key: 'tip_more_photos', params: { n: photos } });
  if (week.views >= 15 && week.phones === 0) tips.push({ key: 'tip_no_calls', params: { n: week.views } });
  if (avg !== null && week.views < avg * 0.5 && bumpedDays >= 3) tips.push({ key: 'tip_bump', params: { avg: Math.round(avg) } });
  if (String(l.description || '').trim().length < 80) tips.push({ key: 'tip_desc' });
  if (l.kind === 'equipment' && (!l.year || !l.brand)) tips.push({ key: 'tip_specs' });
  if (market && market.pct <= -15) tips.push({ key: 'tip_price_low', params: { pct: -market.pct }, level: 'good' });
  if (!tips.length) tips.push({ key: 'tip_all_good', level: 'good' });

  return {
    listing_id: l.id,
    week,
    trend: week.prev_views ? Math.round(((week.views - week.prev_views) / week.prev_views) * 100) : null,
    avg_views: avg === null ? null : Math.round(avg),
    photos,
    age_days: ageDays,
    market,
    tips: tips.slice(0, 4),
  };
}

// Sotuvchining barcha faol e'lonlari bo'yicha qisqa xulosa
function sellerSummary(userId, lang, currency) {
  const rows = db.all(`SELECT * FROM listings WHERE user_id = ? AND status = 'active' ORDER BY bumped_at DESC LIMIT 60`, userId);
  const week = weekStats(rows.map((l) => l.id));
  const items = rows.map((l) => ({ ...listingInsight(l, lang, currency), title: l.title }));
  const pricey = items.filter((x) => x.market && x.market.pct >= 10).length;
  const fewPhotos = items.filter((x) => x.tips.some((tp) => tp.key.startsWith('tip_photos'))).length;
  const noCalls = items.filter((x) => x.week.views >= 15 && x.week.phones === 0).length;
  // Eng ko'p e'tibor kerak bo'lganlar: ogohlantirish soni, keyin ko'rish
  const attention = items
    .filter((x) => x.tips.some((tp) => tp.level === 'warn'))
    .sort((a, b) => b.tips.filter((tp) => tp.level === 'warn').length - a.tips.filter((tp) => tp.level === 'warn').length || b.week.views - a.week.views)
    .slice(0, 5)
    .map((x) => ({ listing_id: x.listing_id, title: x.title, tip: x.tips[0] }));
  return {
    active: rows.length,
    week,
    trend: week.prev_views ? Math.round(((week.views - week.prev_views) / week.prev_views) * 100) : null,
    counts: { pricey, few_photos: fewPhotos, no_calls: noCalls },
    attention,
    by_id: Object.fromEntries(items.map((x) => [x.listing_id, { views: x.week.views, phones: x.week.phones, pct: x.market?.pct ?? null, warn: x.tips.filter((tp) => tp.level === 'warn').length }])),
  };
}

// ---------- Haftalik hisobot (dushanba, Toshkent vaqti bilan 9:00 dan keyin, har kimga haftada bir marta) ----------
function isoWeek(d = new Date()) {
  const x = new Date(Date.UTC(d.getUTCFullYear(), d.getUTCMonth(), d.getUTCDate()));
  const day = x.getUTCDay() || 7;
  x.setUTCDate(x.getUTCDate() + 4 - day);
  const y = new Date(Date.UTC(x.getUTCFullYear(), 0, 1));
  return `${x.getUTCFullYear()}-W${String(Math.ceil(((x - y) / 864e5 + 1) / 7)).padStart(2, '0')}`;
}

function weeklyReports(now = new Date(), { force = false } = {}) {
  const tash = new Date(now.getTime() + 5 * 3600e3); // UTC+5
  if (!force && (tash.getUTCDay() !== 1 || tash.getUTCHours() < 9)) return 0;
  const week = isoWeek(tash);
  const sellers = db.all(`SELECT DISTINCT user_id FROM listings WHERE status = 'active' AND demo = 0`);
  let n = 0;
  for (const { user_id: uid } of sellers) {
    if (!db.run('INSERT OR IGNORE INTO reminders_sent (kind, ref_id, until) VALUES (?, ?, ?)', 'weekly_report', uid, week).changes) continue;
    const u = db.get('SELECT lang, currency FROM users WHERE id = ? AND blocked = 0', uid);
    if (!u) continue;
    const s = sellerSummary(uid, u.lang || 'uz', u.currency || 'UZS');
    if (!s.active) continue;
    const tipKey = s.counts.pricey ? 'wr_tip_pricey' : s.counts.few_photos ? 'wr_tip_photos' : s.counts.no_calls ? 'wr_tip_calls' : 'wr_tip_ok';
    const tipN = s.counts.pricey || s.counts.few_photos || s.counts.no_calls || 0;
    notify(uid, 'weekly_report', { views: s.week.views, phones: s.week.phones, favs: s.week.favs, tip_key: tipKey, tip_n: tipN }, '/my/insights');
    n += 1;
  }
  return n;
}

module.exports = { listingInsight, sellerSummary, weeklyReports, weekStats, isoWeek };
