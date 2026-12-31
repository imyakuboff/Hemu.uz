// Servis va zapchast do'konlari xaritasi (/xarita) va texnika tarixi (/tarix)
import { state, t, esc, api, icon, num, qs, fmtDate, initials, $ } from '../core.js';
import { crumbs, regionsOf } from '../ui.js';
import { render } from '../app.js';
import { mapWidget } from '../features.js';

const ACT = { repair: 'sm_repair', parts: 'sm_parts' };
const nav = (q) => { history.pushState(null, '', `/xarita${qs(q)}`); render({ keepScroll: true }); };

// ---------- Xarita ----------
export async function serviceMap({ query }) {
  // "Butun mintaqa" tanlangan bo'lsa — barcha mamlakatlar
  const country = state.country || '';
  const q = { type: query.type, region: query.region, q: query.q };
  const [d, regs] = await Promise.all([api(`/service-map${qs({ ...q, country: country || undefined })}`), regionsOf(country || state.user?.country || 'UZ').catch(() => [])]);
  const chip = (v, k) => `<a class="chip ${(query.type || '') === v ? 'on' : ''}" href="/xarita${qs({ ...q, type: v || undefined })}">${esc(t(k))}</a>`;
  const card = (c) => `<a class="sm-card" href="${esc(c.url)}">
    <span class="avatar sm-logo">${c.logo ? `<img src="${esc(c.logo)}" alt="">` : esc(initials(c.name.replace(/^(ООО|ОOO|OOO|MChJ|МЧЖ|ТОО|TOO|YaTT|ЯТТ|ИП|IP)\s+/i, '').replace(/[«»"'“”]/g, '')))}</span>
    <span class="sm-body"><b>${esc(c.name)}${c.verified ? ` <span class="tick">${icon('shield')}</span>` : ''}</b>
      <small>${esc([c.city || c.region_name, c.address].filter(Boolean).join(', '))}</small>
      <span class="sm-tags">${c.activities.map((a) => `<span class="tag">${esc(t(ACT[a]))}</span>`).join('')}${c.reviews_count ? `<span class="tag grey">★ ${String(c.rating).replace('.', ',')}</span>` : ''}${c.active_listings ? `<span class="tag grey">${esc(t('n_listings', { n: num(c.active_listings) }))}</span>` : ''}${c.on_map ? '' : `<span class="tag grey">${esc(t('sm_no_pin'))}</span>`}</span></span>
    ${icon('chevron')}</a>`;
  const html = `
    ${crumbs([[t('home'), '/'], [t('sm_title')]])}
    <div class="page-head"><h1 class="page-title">${esc(t('sm_title'))}</h1><p class="page-sub">${esc(t('sm_sub'))}</p></div>
    <form class="ae-search sm-search" data-smq>${icon('search')}<input name="q" value="${esc(query.q || '')}" placeholder="${esc(t('sm_search_ph'))}"></form>
    <div class="ws-filters">
      <div class="seg-chips">${chip('', 'sm_all')}${chip('repair', 'sm_repair')}${chip('parts', 'sm_parts')}</div>
      <select class="input" data-smreg style="width:auto;min-width:170px;height:36px"><option value="">${esc(t('all_regions'))}</option>${regs.map((r) => `<option value="${esc(r.code)}" ${r.code === query.region ? 'selected' : ''}>${esc(r.name)}</option>`).join('')}</select>
    </div>
    <div class="map-box sm-map" data-smmap>${d.points.length ? '' : `<div class="sm-empty-map">${icon('map')}<span>${esc(t('sm_map_empty'))}</span></div>`}</div>
    <div class="results-head"><h2>${esc(t('sm_found', { n: num(d.companies.length) }))}</h2></div>
    ${d.companies.length ? `<div class="sm-list">${d.companies.map(card).join('')}</div>` : `<div class="box empty">${icon('wrench')}<h3>${esc(t('nothing_found'))}</h3></div>`}
    <a class="ins-strip" href="/business" style="margin-top:16px">${icon('pin')}<span><b>${esc(t('sm_join'))}</b><small>${esc(t('sm_join_sub'))}</small></span>${icon('chevron')}</a>`;
  return {
    title: t('sm_title'),
    html,
    mount(main) {
      $('[data-smq]', main).onsubmit = (e) => { e.preventDefault(); nav({ ...q, q: e.target.q.value.trim() || undefined }); };
      $('[data-smreg]', main).onchange = (e) => nav({ ...q, region: e.target.value || undefined });
      if (d.points.length) {
        const pop = (p) => `<b>${esc(p.name)}</b>${p.branch && p.branch !== p.name ? `<br>${esc(p.branch)}` : ''}<br><span style="color:#7d8793">${esc(p.address || '')}${p.work_hours ? ` · ${esc(p.work_hours)}` : ''}</span><br><a href="${esc(p.url)}">${esc(t('sm_open'))} →</a>`;
        mapWidget($('[data-smmap]', main), { markers: d.points.map((p) => ({ lat: p.lat, lng: p.lng, html: pop(p) })) }).catch(() => {});
      }
    },
  };
}

// ---------- Texnika tarixi ----------
const EV = { listed: ['list', ''], rent: ['calendar', ''] , price_down: ['chart', 'green'], price_up: ['chart', 'red'], sold: ['check', 'grey'] };
export async function machineHistory({ query }) {
  const serial = String(query.serial || '').trim();
  let d = null;
  let err = '';
  if (serial || query.listing) {
    try { d = await api(`/machine-history${qs({ serial: serial || undefined, listing: query.listing })}`, { silent: true }); } catch { err = t('mh_short'); }
  }
  const ev = (e) => `<div class="mh-ev">
    <span class="mh-dot ${EV[e.type]?.[1] || ''}">${icon(e.type === 'listed' ? 'list' : EV[e.type]?.[0] || 'dots')}</span>
    <div><b>${esc(t(`mh_${e.type}`, { from: e.from || '', price: e.price || '' }))}</b>
      <small>${esc([fmtDate(e.at), e.place, t(e.seller === 'company' ? 'mh_company' : 'mh_private'), e.year ? `${e.year}` : '', e.hours ? `${num(e.hours)} ${t('u_mh')}` : ''].filter(Boolean).join(' · '))}</small>
      ${e.price && (e.type === 'listed' || e.type === 'rent') ? `<span class="mh-price">${esc(e.price)}</span>` : ''}
      ${e.listing_id ? `<a href="/listing/${e.listing_id}">${esc(t('mh_open'))} →</a>` : ''}</div></div>`;
  const html = `
    ${crumbs([[t('home'), '/'], [t('mh_title')]])}
    <div class="page-head"><h1 class="page-title">${esc(t('mh_title'))}</h1><p class="page-sub">${esc(t('mh_sub'))}</p></div>
    <form class="ae-search sm-search" data-mh>${icon('search')}<input name="serial" value="${esc(serial)}" placeholder="${esc(t('mh_ph'))}" autocomplete="off" maxlength="40"><button class="btn btn-primary btn-sm">${esc(t('find'))}</button></form>
    <p class="tiny muted" style="margin:8px 2px 18px">${esc(t('mh_hint'))}</p>
    ${err ? `<div class="note warn-note"><div><b>${esc(err)}</b></div></div>` : ''}
    ${d ? `
      ${d.wanted ? `<div class="note" style="background:var(--red-soft);border-color:#f3c2c2;margin:0 0 14px">${icon('flag')}<div><b>${esc(t('mh_wanted'))}</b></div></div>` : ''}
      <div class="ws-tiles">
        <div class="ws-tile accent"><span>${esc(t('mh_serial'))}</span><b>${esc(d.serial_masked)}</b></div>
        <div class="ws-tile"><span>${esc(t('mh_times'))}</span><b>${num(d.listings)}</b><small>${esc(t('mh_sellers', { n: d.sellers }))}</small></div>
        <div class="ws-tile"><span>${esc(t('mh_first'))}</span><b style="font-size:17px">${d.first_seen ? esc(fmtDate(d.first_seen)) : '—'}</b></div>
        <div class="ws-tile ${d.active ? 'good' : ''}"><span>${esc(t('mh_now'))}</span><b style="font-size:17px">${esc(d.active ? t('mh_on_sale') : d.sold ? t('mh_sold_st') : '—')}</b></div>
      </div>
      ${d.events.length ? `<div class="box"><h3>${esc(t('mh_timeline'))}</h3><div class="mh-list">${d.events.map(ev).join('')}</div></div>` : `<div class="box empty">${icon('search')}<h3>${esc(t('mh_none'))}</h3><p class="muted small">${esc(t('mh_none_sub'))}</p></div>`}` : `
      <div class="box mh-how"><h3>${esc(t('mh_how'))}</h3><ul class="tips">
        <li>${icon('search')}<span>${esc(t('mh_how1'))}</span></li>
        <li>${icon('chart')}<span>${esc(t('mh_how2'))}</span></li>
        <li>${icon('shield')}<span>${esc(t('mh_how3'))}</span></li></ul></div>`}`;
  return {
    title: t('mh_title'),
    html,
    mount(main) {
      $('[data-mh]', main).onsubmit = (e) => {
        e.preventDefault();
        history.pushState(null, '', `/tarix${qs({ serial: e.target.serial.value.trim() || undefined })}`);
        render();
      };
    },
  };
}
