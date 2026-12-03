// "Bugungi buyurtmalar" (ustalar va haydovchilar uchun) va "E'lonlar tahlili" (sotuvchilar uchun)
import { state, t, esc, api, icon, num, qs, fmtRel, toast, $ } from '../core.js';
import { crumbs, accountLayout, imgOf, priceText, pager, requireLogin } from '../ui.js';
import { render, onAuthChanged } from '../app.js';
import { pushCard } from '../features.js';
import { offerModal } from './account.js';
import { writeModal } from './sections.js';

const needLogin = (title) => ({ title, html: `<div class="box empty"><h3>${esc(t('login_required'))}</h3><button class="btn btn-primary" data-login style="margin-top:14px">${esc(t('login'))}</button></div>` });
const tile = (label, value, sub = '', tone = '') => `<div class="ws-tile ${tone}"><span>${esc(label)}</span><b>${value}</b>${sub ? `<small>${sub}</small>` : ''}</div>`;
const trendHtml = (p) => (p === null || p === undefined ? '' : `<em class="${p >= 0 ? 'up' : 'down'}">${p >= 0 ? '▲' : '▼'} ${Math.abs(p)}%</em>`);

// ---------- Ustalar va haydovchilar: bugungi buyurtmalar ----------
export async function work({ query }) {
  if (!state.user) return needLogin(t('work_title'));
  const q = { scope: query.scope, period: query.period, page: query.page };
  const d = await api(`/me/work${qs(q)}`);
  const driver = d.kind === 'driver';
  const path = '/work';
  const nav = (patch) => `${path}${qs({ ...q, page: undefined, ...patch })}`;
  const skillName = (k) => t(`sk_${k}`);
  const s = d.stats;

  const itemHtml = (x) => {
    const place = [x.location.city, x.location.region_name].filter(Boolean).filter((v, i, a) => a.indexOf(v) === i).join(', ');
    const badges = [
      x.is_new ? `<span class="tag orange">${esc(t('work_new'))}</span>` : '',
      x.near ? `<span class="tag green">${icon('pin')} ${esc(t('work_near'))}</span>` : '',
      x.match?.length ? `<span class="tag">${icon('check')} ${esc(t('work_match', { s: x.match.map(skillName).join(', ') }))}</span>` : '',
    ].join('');
    if (driver) {
      return `<div class="wk-item">
        <div class="wk-top">${badges}<span class="tiny muted" style="margin-inline-start:auto">${esc(fmtRel(x.created_at))}</span></div>
        <h3>${esc(x.title)}</h3>
        <div class="wk-meta">${place ? `${icon('pin')} ${esc(place)}` : ''}${x.schedule ? ` · ${esc(x.schedule)}` : ''} · ${esc(x.employer.name || '')}</div>
        <p>${esc(x.description)}</p>
        <div class="wk-foot">${x.salary.formatted ? `<b class="wk-money">${esc(x.salary.formatted)} ${esc(t(`ru_${x.salary.unit || 'month'}`))}</b>` : '<span></span>'}
          <div class="wk-btns"><button class="btn btn-primary btn-sm" data-job-phone="${x.id}">${icon('phone')} ${esc(t('show_phone'))}</button><button class="btn btn-soft btn-sm" data-job-write="${x.user_id}" data-ctx="${esc(x.title)}">${icon('chat')} ${esc(t('write_seller'))}</button></div></div>
      </div>`;
    }
    return `<div class="wk-item">
      <div class="wk-top">${badges}<span class="tiny muted" style="margin-inline-start:auto">${esc(fmtRel(x.created_at))}</span></div>
      <h3><a href="/requests/${x.id}">${esc(x.title)}</a></h3>
      <div class="wk-meta">${place ? `${icon('pin')} ${esc(place)}` : ''}${x.subcategory?.name ? ` · ${esc(x.subcategory.name)}` : ''}${x.needed_by ? ` · ${icon('calendar')} ${esc(x.needed_by)}` : ''}</div>
      <p>${esc(x.description)}</p>
      <div class="wk-foot">
        <span class="wk-info">${x.budget.formatted ? `<b class="wk-money">${esc(x.budget.formatted)}</b>` : `<span class="muted small">${esc(t('work_no_budget'))}</span>`}<span class="tiny muted">${esc(x.offers_count ? t('work_offers_n', { n: x.offers_count }) : t('work_be_first'))}</span></span>
        <div class="wk-btns">${x.my_offer ? `<span class="tag green">${icon('check')} ${esc(t('work_sent'))}</span>` : `<button class="btn btn-primary btn-sm" data-offer="${x.id}">${icon('send')} ${esc(t('make_offer'))}</button>`}</div>
      </div>
    </div>`;
  };

  const html = `
    ${crumbs([[t('home'), '/'], [t(driver ? 'sec_driver' : 'sec_mechanic'), driver ? '/driver' : '/mechanic'], [t(driver ? 'work_title_drv' : 'work_title')]])}
    <div class="ws-hero ${driver ? 'drv' : ''}">
      <div><span class="ws-kicker">${icon(driver ? 'truck' : 'wrench')} ${esc(t(driver ? 'type_driver' : 'type_mechanic'))}${d.region_name ? ` · ${esc(d.region_name)}` : ''}</span>
        <h1>${esc(t(driver ? 'work_title_drv' : 'work_title'))}</h1>
        <p>${esc(t(driver ? 'work_sub_drv' : 'work_sub'))}</p></div>
      <div class="ws-big"><b>${num(d.region_name ? s.today_near : s.today)}</b><span>${esc(t(d.region_name ? 'work_today_near' : 'work_today'))}</span></div>
    </div>
    ${!d.has_profile ? `<div class="note warn-note"><div><b>${esc(t('work_no_profile'))}</b><p class="small">${esc(t('work_no_profile_sub'))}</p><a class="btn btn-primary btn-sm" style="margin-top:8px" href="/resume?kind=${d.kind}">${icon('user')} ${esc(t('post_resume'))}</a></div></div>`
    : d.available === false ? `<div class="note warn-note"><div><b>${esc(t('work_busy'))}</b><p class="small">${esc(t('work_busy_sub'))}</p><a class="btn btn-soft btn-sm" style="margin-top:8px" href="/resume?kind=${d.kind}">${esc(t('edit'))}</a></div></div>` : ''}
    <div class="ws-tiles">
      ${tile(t('work_t_today'), num(s.today), s.today_near !== null ? esc(t('work_of_near', { n: num(s.today_near) })) : '', 'accent')}
      ${tile(t('work_t_week'), num(s.week))}
      ${tile(t('work_t_open'), num(s.open), s.open_near !== null ? esc(t('work_of_near', { n: num(s.open_near) })) : '')}
      ${driver ? '' : tile(t('work_t_offers'), num(s.my_offers), s.accepted ? esc(t('work_accepted', { n: s.accepted })) : '', s.accepted ? 'good' : '')}
    </div>
    ${pushCard('push_card_mech')}
    <div class="ws-filters">
      ${d.region_name ? `<div class="seg-chips"><a class="chip ${d.scope === 'near' ? 'on' : ''}" href="${nav({ scope: undefined })}">${icon('pin')} ${esc(d.region_name)}</a><a class="chip ${d.scope === 'all' ? 'on' : ''}" href="${nav({ scope: 'all' })}">${esc(t('work_all_country'))}</a></div>` : ''}
      <div class="seg-chips">${[['', 'work_p_all'], ['today', 'work_p_today'], ['week', 'work_p_week']].map(([v, k]) => `<a class="chip ${(d.period === 'all' ? '' : d.period) === v ? 'on' : ''}" href="${nav({ period: v || undefined })}">${esc(t(k))}</a>`).join('')}</div>
    </div>
    <div class="results-head"><h2>${esc(t('work_found', { n: num(d.total) }))}</h2></div>
    ${d.items.length ? d.items.map(itemHtml).join('') : `<div class="box empty">${icon(driver ? 'truck' : 'wrench')}<h3>${esc(t('work_empty'))}</h3><p class="muted small">${esc(t(d.scope === 'near' ? 'work_empty_near' : 'work_empty_sub'))}</p>${d.scope === 'near' ? `<a class="btn btn-soft btn-sm" style="margin-top:10px" href="${nav({ scope: 'all' })}">${esc(t('work_all_country'))}</a>` : ''}</div>`}
    ${pager(d.page, d.pages, (pg) => `${path}${qs({ ...q, page: pg })}`)}`;
  return {
    title: t(driver ? 'work_title_drv' : 'work_title'),
    html,
    mount(main) {
      main.addEventListener('click', async (e) => {
        const of = e.target.closest('[data-offer]');
        if (of) { offerModal(of.dataset.offer, () => render({ keepScroll: true })); return; }
        const ph = e.target.closest('[data-job-phone]');
        if (ph) {
          if (!requireLogin(onAuthChanged)) return;
          const r = await api(`/contact/job/${ph.dataset.jobPhone}/phone`, { method: 'POST' });
          ph.outerHTML = `<a class="btn btn-primary btn-sm" href="tel:${esc(r.phone)}">${icon('phone')} ${esc(r.phone)}</a>`;
          return;
        }
        const w = e.target.closest('[data-job-write]');
        if (w) writeModal(Number(w.dataset.jobWrite), w.dataset.ctx);
      });
    },
  };
}

// ---------- Sotuvchi: e'lonlar tahlili ----------
const tipText = (tp) => t(tp.key, tp.params || {});
export function tipsHtml(tips) {
  return `<ul class="tips">${tips.map((tp) => `<li class="${tp.level || ''}">${icon(tp.level === 'good' ? 'check' : tp.level === 'warn' ? 'bolt' : 'target')}<span>${esc(tipText(tp))}</span></li>`).join('')}</ul>`;
}
// Bozor narxi shkalasi: min — median — max, sizning narxingiz belgisi
export function marketHtml(m, myPrice) {
  if (!m) return `<p class="small muted">${esc(t('mk_none'))}</p>`;
  const pos = Math.max(4, Math.min(96, 100 - m.cheaper_than_pct));
  const verdict = m.pct >= 10 ? ['bad', t('mk_high', { pct: m.pct })] : m.pct <= -10 ? ['good', t('mk_low', { pct: -m.pct })] : ['ok', t('mk_fair')];
  return `<div class="mk">
    <div class="mk-verdict ${verdict[0]}">${esc(verdict[1])}</div>
    <div class="mk-bar"><i style="left:${pos}%"><span>${esc(myPrice || t('mk_you'))}</span></i></div>
    <div class="mk-legend"><span>${esc(m.min)}</span><span>${esc(t('mk_median'))}: <b>${esc(m.median)}</b></span><span>${esc(m.max)}</span></div>
    <p class="tiny muted" style="margin:8px 0 0">${esc(t(`mk_basis_${m.level}`, { n: m.n }))}</p>
  </div>`;
}

export async function insights() {
  if (!state.user) return needLogin(t('ins_title'));
  const [s, my] = await Promise.all([api('/seller/insights'), api('/my/listings?status=active&per_page=60')]);
  const w = s.week;
  const rows = my.items.map((l) => ({ l, x: s.by_id[l.id] || { views: 0, phones: 0, pct: null, warn: 0 } }))
    .sort((a, b) => b.x.warn - a.x.warn || b.x.views - a.x.views);
  const pctTag = (p) => (p === null ? '<span class="tiny muted">—</span>' : p >= 10 ? `<span class="tag red">+${p}%</span>` : p <= -10 ? `<span class="tag green">${p}%</span>` : `<span class="tag grey">≈</span>`);
  const content = `
    <div class="page-head"><h1 class="page-title">${esc(t('ins_title'))}</h1><p class="page-sub">${esc(t('ins_sub'))}</p></div>
    ${s.active ? `
    <div class="ws-tiles">
      ${tile(t('ins_views7'), `${num(w.views)} ${trendHtml(s.trend)}`, esc(t('ins_prev', { n: num(w.prev_views) })), 'accent')}
      ${tile(t('f_phone_reveals'), num(w.phones), esc(t('ins_prev', { n: num(w.prev_phones) })))}
      ${tile(t('in_favorites'), num(w.favs))}
      ${tile(t('ins_conv'), w.views ? `${Math.round((w.phones / w.views) * 1000) / 10}%` : '—', esc(t('ins_conv_sub')))}
    </div>
    ${s.counts.pricey || s.counts.few_photos || s.counts.no_calls ? `<div class="ins-alerts">
      ${s.counts.pricey ? `<div class="ins-alert bad">${icon('chart')}<b>${num(s.counts.pricey)}</b><span>${esc(t('ins_a_pricey'))}</span></div>` : ''}
      ${s.counts.few_photos ? `<div class="ins-alert">${icon('image')}<b>${num(s.counts.few_photos)}</b><span>${esc(t('ins_a_photos'))}</span></div>` : ''}
      ${s.counts.no_calls ? `<div class="ins-alert">${icon('phone')}<b>${num(s.counts.no_calls)}</b><span>${esc(t('ins_a_calls'))}</span></div>` : ''}
    </div>` : `<div class="note"><div><b>${esc(t('tip_all_good'))}</b></div></div>`}
    ${s.attention.length ? `<div class="box"><h3>${icon('bolt')} ${esc(t('ins_attention'))}</h3>
      ${s.attention.map((a) => `<div class="ins-att"><div><b>${esc(a.title)}</b><span>${esc(tipText(a.tip))}</span></div><button class="btn btn-soft btn-sm" data-ins="${a.listing_id}">${esc(t('ins_open'))}</button></div>`).join('')}</div>` : ''}
    <div class="box"><h3>${esc(t('ins_all'))}</h3>
      <div class="ins-table">
        <div class="ins-row hd"><span>${esc(t('ins_col_listing'))}</span><span>${esc(t('ins_col_views'))}</span><span>${esc(t('ins_col_phones'))}</span><span>${esc(t('ins_col_market'))}</span><span></span></div>
        ${rows.map(({ l, x }) => `<div class="ins-row">
          <a class="ins-l" href="/listing/${l.id}"><img src="${esc(imgOf(l))}" alt=""><span><b>${esc(l.title)}</b><small>${esc(priceText(l.price))}</small></span></a>
          <span data-lbl="${esc(t('ins_col_views'))}">${num(x.views)}</span><span data-lbl="${esc(t('ins_col_phones'))}">${num(x.phones)}</span><span data-lbl="${esc(t('ins_col_market'))}">${pctTag(x.pct)}</span>
          <span><button class="btn ${x.warn ? 'btn-primary' : 'btn-soft'} btn-sm" data-ins="${l.id}">${x.warn ? `${icon('bolt')} ${esc(t('ins_tips_n', { n: x.warn }))}` : esc(t('ins_open'))}</button></span>
        </div>`).join('')}
      </div></div>` : `<div class="box empty"><h3>${esc(t('ins_empty'))}</h3><a class="btn btn-primary" style="margin-top:12px" href="/create">${icon('plus')} ${esc(t('post_listing'))}</a></div>`}`;
  return {
    title: t('ins_title'),
    html: `${crumbs([[t('home'), '/'], [t('dashboard'), '/dashboard'], [t('ins_title')]])}${accountLayout('/my/insights', content)}`,
    mount(main) {
      main.addEventListener('click', (e) => {
        const b = e.target.closest('[data-ins]');
        if (b) insightModal(Number(b.dataset.ins));
      });
    },
  };
}

// Bitta e'lon: haftalik ko'rsatkichlar, bozor narxi va maslahatlar
export async function insightModal(id) {
  const { openModal, closeModal } = await import('../core.js');
  const x = await api(`/seller/insights/${id}`);
  const l = await api(`/listings/${id}`, { silent: true }).catch(() => null);
  const m = openModal(`<h3>${icon('chart')} ${esc(t('ins_one_title'))}</h3><p class="small muted" style="margin:-4px 0 14px">${esc(x.title)}</p>
    <div class="ws-tiles three">
      ${tile(t('ins_views7'), `${num(x.week.views)} ${trendHtml(x.trend)}`, x.avg_views !== null ? esc(t('ins_avg', { n: num(x.avg_views) })) : '')}
      ${tile(t('f_phone_reveals'), num(x.week.phones))}
      ${tile(t('in_favorites'), num(x.week.favs))}
    </div>
    <h4 class="mk-h">${esc(t('ins_market'))}</h4>
    ${marketHtml(x.market, l ? priceText(l.price) : '')}
    <h4 class="mk-h">${esc(t('ins_tips'))}</h4>
    ${tipsHtml(x.tips)}
    <div class="row2i" style="margin-top:16px"><a class="btn btn-primary" href="/create/${id}" data-close-link>${icon('file')} ${esc(t('edit'))}</a><button class="btn btn-soft" data-bump>${icon('rocket')} ${esc(t('bump'))}</button></div>`, { wide: true });
  m.querySelector('[data-close-link]').addEventListener('click', closeModal);
  m.querySelector('[data-bump]').addEventListener('click', async () => {
    try { await api(`/listings/${id}/bump`, { method: 'POST' }); toast(t('saved'), 'ok'); closeModal(); } catch { /* api xatoni ko'rsatadi */ }
  });
}
