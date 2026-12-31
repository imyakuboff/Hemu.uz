import { state, t, esc, api, icon, fmtTime, toast, debounce, markErrors, ApiErr, fitImage, openModal, closeModal, $, $$ } from '../core.js';
import { crumbs, accountLayout, requireLogin, regionsOf, shortCat } from '../ui.js';
import { go, onAuthChanged } from '../app.js';
import { mapWidget, packageOptions } from '../features.js';

const field = (label, inner, { req = false, full = false, hint = '' } = {}) => `<div class="${full ? 'full' : ''}"><label class="lbl">${esc(label)}${req ? ' *' : ''}</label>${inner}${hint ? `<div class="hint">${hint}</div>` : ''}</div>`;
const input = (name, v = '', attrs = '') => `<input class="input" name="${name}" value="${esc(v ?? '')}" ${attrs}>`;
const numIn = (name, v) => input(name, v ?? '', 'inputmode="numeric"');
const sel = (name, opts, v) => `<select class="input" name="${name}">${opts.map(([val, l]) => `<option value="${esc(val)}" ${String(val) === String(v ?? '') ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select>`;
// Ixtiyoriy maydonlar yig'ilgan holda turadi — forma qisqa va tushunarli bo'ladi
const more = (inner, open = false) => `<details class="more-box"${open ? ' open' : ''}><summary>${esc(t('more_opt'))}</summary><div class="form-grid">${inner}</div></details>`;
const filled = (...vals) => vals.some((v) => v !== undefined && v !== null && v !== '' && v !== 0 && !(Array.isArray(v) && !v.length));
// Narx birligi: sotuvda kerak emas (umumiy narx), ijarada soat/kun/smena, ehtiyot qismda umumiy/dona
const UNITS = { rent: ['hour', 'day', 'shift', 'total'], part: ['total', 'piece'] };
function unitField(kind, deal, v) {
  const list = kind === 'part' ? UNITS.part : deal === 'rent' ? UNITS.rent : null;
  if (!list) return '<input type="hidden" name="price_unit" value="total">';
  const val = list.includes(v) ? v : list[0];
  return field(t('price_unit'), sel('price_unit', list.map((u) => [u, state.meta.price_units.find((x) => x.value === u)?.label || t('unit_total')]), val));
}
const findRoot = (slug) => state.cats.find((c) => c.slug === slug || c.children.some((s) => s.slug === slug));

function needLogin() {
  return { title: t('login'), html: `<div class="box empty"><h3>${esc(t('login_required'))}</h3><button class="btn btn-primary" data-login style="margin-top:14px">${esc(t('login'))}</button></div>` };
}

async function regionOpts(country, v) {
  const regs = await regionsOf(country);
  return [['', t('choose')], ...regs.map((r) => [r.code, r.name])].map(([val, l]) => `<option value="${esc(val)}" ${val === (v || '') ? 'selected' : ''}>${esc(l)}</option>`).join('');
}

// ---------- Ijara shartlari ----------
let rentRegs = []; // ish hududlari ro'yxati (tanlangan mamlakat viloyatlari)
const RENT_MIN = ['1h', '2h', '4h', 'shift', 'day', 'week', 'month'];
const RENT_PAY = ['cash', 'card', 'transfer', 'vat'];
function rentHtml(e) {
  const rt = e.rent_terms || {};
  const r = rt.rates || {};
  const rate = (k, extra = '') => `<label class="rate"><span>${esc(t(`rate_${k}`))}</span><input class="input" name="r_${k}" inputmode="decimal" value="${esc(r[k] ?? '')}" placeholder="0">${extra}</label>`;
  const areas = new Set(rt.areas || []);
  return `<div class="form-grid">${field(t('brand'), input('brand', e.brand))}${field(t('model'), input('model', e.model))}
      ${field(t('year'), numIn('year', e.year))}${field(t('rent_min'), sel('r_min', [['', t('choose')], ...RENT_MIN.map((m) => [m, t(`min_${m}`)])], rt.min || ''))}</div>
    <h4 class="sub-h">${esc(t('rent_rates'))} *</h4>
    <div class="rates-grid">
      ${rate('hour')}
      ${rate('shift', `<small class="tiny muted">${esc(t('shift_hours'))} <input class="input mini" name="r_shift_hours" inputmode="numeric" value="${esc(rt.shift_hours ?? 8)}"></small>`)}
      ${rate('day')}${rate('month')}
    </div>
    <p class="tiny muted" style="margin:6px 0 0">${esc(t('rent_rates_hint'))}</p>
    <div class="form-grid" style="margin-top:14px">
      <label class="check full"><input type="checkbox" name="with_operator" ${e.with_operator ? 'checked' : ''}> ${esc(t('with_operator'))}</label>
      <label class="check full"><input type="checkbox" name="r_fuel" ${rt.fuel ? 'checked' : ''}> ${esc(t('rent_fuel'))}</label>
      ${field(t('rent_delivery'), sel('r_delivery', [['', t('choose')], ['none', t('deliv_none')], ['free', t('deliv_free')], ['paid', t('deliv_paid')]], rt.delivery || ''))}
      <div data-deliv-price ${rt.delivery === 'paid' ? '' : 'hidden'}>${field(t('deliv_price'), input('r_delivery_price', rt.delivery_price ?? '', 'inputmode="decimal"'))}</div>
      ${field(t('rent_from'), `<input class="input" type="date" name="r_from" value="${esc(rt.available_from || '')}">`)}
      ${field(t('rent_prepay'), input('r_prepay', rt.prepay ?? '', 'inputmode="numeric" placeholder="0"'))}
    </div>
    <label class="lbl" style="margin-top:14px">${esc(t('rent_payment'))}</label>
    <div class="chips" style="gap:6px">${RENT_PAY.map((p) => `<label class="chip-check"><input type="checkbox" name="r_pay" value="${p}" ${(rt.payment || []).includes(p) ? 'checked' : ''}><span>${esc(t(`pay_${p}`))}</span></label>`).join('')}</div>
    ${rentRegs.length ? `<label class="lbl" style="margin-top:14px">${esc(t('rent_areas'))}</label><p class="tiny muted" style="margin:0 0 8px">${esc(t('rent_areas_hint'))}</p>
    <div class="chips" style="gap:6px">${rentRegs.map((g) => `<label class="chip-check"><input type="checkbox" name="r_area" value="${esc(g.code)}" ${areas.has(g.code) ? 'checked' : ''}><span>${esc(g.name)}</span></label>`).join('')}</div>` : ''}
    ${more(`${field(t('sp_capacity'), numIn('capacity_t', e.capacity_t))}${field(t('sp_power'), numIn('power_hp', e.power_hp))}`, filled(e.capacity_t, e.power_hp))}`;
}

// Kategoriya turiga qarab xarakteristikalar
function specsHtml(kind, e, deal) {
  const conds = [['', t('choose')], ...state.meta.conditions.map((c) => [c.value, c.label])];
  if (kind === 'part') {
    return `<div class="form-grid">
      ${field(t('brand'), input('brand', e.brand), { req: true })}${field(t('article'), input('part_number', e.part_number))}
      ${field(t('condition'), sel('condition', conds, e.condition), { req: true })}${field(t('stock'), numIn('stock_qty', e.stock_qty))}
      ${field(t('compat_hint'), input('compatibility', (e.compatibility || []).join(', ')), { full: true })}
    </div>
    ${more(`${field(t('manufacturer'), input('manufacturer', e.manufacturer))}${field(`${t('warranty')}, ${t('months', { n: '' }).trim()}`, numIn('warranty_months', e.warranty_months))}
      ${field(t('analogs'), input('analogs', e.analogs), { full: true })}
      ${field(t('pickup'), input('d_pickup', e.delivery?.pickup))}${field(t('delivery_local'), input('d_local', e.delivery?.local))}
      ${field(t('delivery_national'), input('d_national', e.delivery?.national))}${field(t('payment'), input('d_payment', e.delivery?.payment))}`,
      filled(e.manufacturer, e.warranty_months, e.analogs, e.delivery?.pickup, e.delivery?.local, e.delivery?.national, e.delivery?.payment))}`;
  }
  if (kind === 'material') {
    return `<div class="form-grid">
      ${field(t('mat_maker'), input('brand', e.brand, 'placeholder="Qizilqum sement, Kronospan…"'))}${field(t('mat_grade'), input('grade', e.grade, 'list="mat-grades" placeholder="M-500, D500, 1-sort"'))}
      ${field(t('mat_size'), input('size_text', e.size_text, 'placeholder="250×120×65 mm"'))}${field(t('mat_pack'), input('pack', e.pack, 'placeholder="50 kg qop, poddon 400 dona"'))}
      ${field(t('stock'), numIn('stock_qty', e.stock_qty))}${field(t('min_order'), input('min_order', e.min_order, 'placeholder="10 qop, 1 poddon"'))}
      ${field(t('mat_delivery'), input('d_local', e.delivery?.local, `placeholder="${esc(t('mat_delivery_ph'))}"`))}${field(t('pickup'), input('d_pickup', e.delivery?.pickup))}
      ${field(t('payment'), input('d_payment', e.delivery?.payment, 'placeholder="Naqd, Click, Payme"'), { full: true })}
      <datalist id="mat-grades">${['M-400', 'M-500', 'M-100', 'M-150', 'D500', 'D600', 'B2.5', '1-sort', '2-sort', 'OSB-3', 'Fraksiya 5–20', 'Fraksiya 20–40'].map((g) => `<option value="${g}">`).join('')}</datalist>
    </div>`;
  }
  if (deal === 'rent' && kind !== 'service') return rentHtml(e);
  if (kind === 'service' || deal === 'rent') {
    return `<div class="form-grid">${field(t('brand'), input('brand', e.brand))}${field(t('model'), input('model', e.model))}
      ${field(t('year'), numIn('year', e.year))}${field(t('min_order'), input('min_order', e.min_order))}
      <label class="check full"><input type="checkbox" name="with_operator" ${e.with_operator ? 'checked' : ''}> ${esc(t('with_operator'))}</label></div>
    ${more(`${field(t('sp_capacity'), numIn('capacity_t', e.capacity_t))}${field(t('sp_power'), numIn('power_hp', e.power_hp))}`, filled(e.capacity_t, e.power_hp))}`;
  }
  return `<div class="form-grid">
    ${field(t('brand'), input('brand', e.brand), { req: true })}${field(t('model'), input('model', e.model), { req: true })}
    ${field(t('year'), numIn('year', e.year), { req: true })}${field(t('condition'), sel('condition', conds, e.condition), { req: true })}
    ${field(`${t('sp_hours')}, ${t('u_mh')}`, numIn('hours', e.hours))}${field(`${t('sp_mileage')}, ${t('u_km')}`, numIn('mileage_km', e.mileage_km))}
  </div>
  ${more(`${field(`${t('sp_power')}, ${t('u_hp')}`, numIn('power_hp', e.power_hp))}${field(`${t('sp_weight')}, kg`, numIn('weight_kg', e.weight_kg))}
    ${field(t('sp_drive'), input('drive', e.drive, 'list="drives"'))}${field(t('sp_docs'), input('docs', e.docs))}
    ${field(t('serial_number'), input('serial_number', e.serial_number, 'maxlength="40" autocomplete="off"'), { full: true })}
    <datalist id="drives"><option value="4×4"><option value="4×2"><option value="6×4"><option value="6×6"><option value="8×4"></datalist>`,
    filled(e.power_hp, e.weight_kg, e.drive, e.docs, e.serial_number))}`;
}

// ---------- Qadamli e'lon berish (avto e'lon saytlaridagi kabi) ----------
// Kategoriya va tur rasmlari — MoveXGo dizayn tizimidagi ko'k-oq texnika
const CAT_IMG = { special: 'mx/ekskavator', parts: 'sec/parts', trucks: 'mx/samosval', construction: 'mx/beton_mikser' };
const SUB_IMG = {
  excavators: 'mx/ekskavator', 'backhoe-loaders': 'mx/frontal', loaders: 'mx/frontal', 'truck-cranes': 'mx/avtokran', manipulators: 'mx/manipulyator',
  'special-dump-trucks': 'mx/samosval', bulldozers: 'mx/buldozer', rollers: 'mx/katok', 'aerial-platforms': 'mx/avtovishka',
  'dump-trucks': 'mx/samosval', 'flatbed-trucks': 'mx/manipulyator', vans: 'mx/tentli', 'concrete-mixers': 'mx/beton_mikser', 'road-machinery': 'mx/katok',
};
const POP_BRANDS = {
  equipment: ['JCB', 'CAT', 'Komatsu', 'Hyundai', 'Hitachi', 'Volvo', 'Doosan', 'XCMG', 'SANY', 'Shantui', 'LiuGong', 'SDLG', 'Liebherr', 'Case', 'KAMAZ', 'MAZ', 'Shacman', 'HOWO', 'FAW', 'Isuzu', 'MTZ'],
  part: ['JCB', 'CAT', 'Komatsu', 'Hyundai', 'Bosch', 'Donaldson', 'Fleetguard', 'Mann', 'KAMAZ', 'Cummins', 'Perkins', 'Deutz'],
};
const WZ_STEPS = 5;
const wzCats = (rootSlug) => `<div class="wz-cats">${state.cats.map((c) => `<button type="button" class="wz-cat ${c.slug === rootSlug ? 'on' : ''}" data-wz-cat="${esc(c.slug)}"><b>${esc(shortCat(c))}</b>${CAT_IMG[c.slug] ? `<img src="/img/${CAT_IMG[c.slug]}.webp" alt="">` : ''}</button>`).join('')}</div>`;
const wzSubs = (root, sub) => root.children.map((c) => `<button type="button" class="wz-sub ${c.slug === sub ? 'on' : ''}" data-wz-sub="${esc(c.slug)}">${SUB_IMG[c.slug] ? `<img src="/img/${SUB_IMG[c.slug]}.webp" alt="">` : `<span class="wz-sub-ic">${icon(root.kind === 'part' ? 'gear' : 'truck')}</span>`}<span>${esc(c.name)}</span></button>`).join('');
const brandSlug = (b) => String(b || '').toLowerCase().replace(/[^a-z0-9а-яё]+/gi, '-').replace(/^-+|-+$/g, '');

// ---------- E'lon yaratish / tahrirlash ----------
// Mehmon formani kirishsiz to'ldiradi; rasm qo'shish yoki joylashda raqam so'raladi, kiritilganlari saqlanib qoladi
const GUEST_KEY = 'mx_guest_listing';
export async function listing({ params }) {
  if (!state.user && params[0]) return needLogin();
  const guest = !state.user;
  const u = state.user || {};
  let id = params[0] ? Number(params[0]) : null;
  let e = {};
  let photos = [];
  let resume = false; // mehmon kirgandan keyin — rasm qadamidan davom etadi
  if (id) {
    const l = await api(`/listings/${id}`);
    if (!l.edit) return { redirect: `/listing/${id}` };
    e = l.edit;
    photos = l.photos;
  } else {
    const pre = new URLSearchParams(location.search);
    e = { category: pre.get('category') || undefined, subcategory: pre.get('subcategory') || undefined, deal_type: 'sale', country: state.country || u.country || state.meta.country, contact_name: u.name, contact_phone: u.phone, contact_email: u.email, accept_messages: 1, currency: state.meta.countries.find((c) => c.code === (state.country || u.country || state.meta.country))?.currency };
  }
  // Kirgandan keyin: mehmon sifatida to'ldirilgan maydonlar qaytariladi
  if (!id && !guest) {
    try {
      const g = JSON.parse(sessionStorage.getItem(GUEST_KEY) || 'null');
      if (g) { Object.assign(e, g); sessionStorage.removeItem(GUEST_KEY); resume = true; }
    } catch { /* saqlanmagan */ }
  }
  // Shahar: oxirgi e'londagi yoki profildagi (har safar qayta tanlamaslik uchun)
  if (!id && !e.region) {
    let last = null;
    try { last = JSON.parse(localStorage.getItem('mx_last_place') || 'null'); } catch { /* */ }
    if (last?.country === e.country) e.region = last.region;
    else if (u.region && (u.country || e.country) === e.country) e.region = u.region;
  }
  const root = findRoot(e.category) || state.cats[0];
  rentRegs = await regionsOf(e.country).catch(() => []);
  const company = u.company;
  const cur = state.meta.currencies.map((c) => [c.code, c.code]);
  const vats = [['', t('vat_none')], ...[12, 15, 18, 20].map((n) => [n, t('vat_incl', { n })])];
  const isActive = e.status === 'active';
  // Yangi e'lon — qadamma-qadam; tahrirlash — oldingidek bitta sahifada
  const wizard = false;
  const olx = !id; // yangi e'lon: OLX kabi bitta sahifa — nom, kategoriya, rasm, xususiyatlar, narx, aloqa
  const st = (n) => (wizard ? ` data-wstep="${n}" ${n > 1 ? 'hidden' : ''}` : '');

  const html = (guest ? (x) => x : (x) => accountLayout('', x))(`
  ${crumbs([[t('home'), '/'], ...(guest ? [] : [[t('dashboard'), '/dashboard']]), [id ? t('edit_title') : t('create_title')]])}
  <div data-wz-intro>
  <div class="page-head"><h1 class="page-title">${esc(id ? t('edit_title') : t('create_title'))}</h1>${wizard || olx ? '' : `<p class="page-sub">${esc(t('create_sub'))}</p>`}</div>
  ${id || olx ? '' : `<a class="imp-banner" href="/my/import">${icon('upload')}<span><b>${esc(t('imp_banner'))}</b><small>${esc(t('imp_banner_sub'))}</small></span>${icon('chevron')}</a>`}
  <p class="small" style="margin:-8px 0 16px" ${wizard || olx ? 'hidden' : ''}><span class="saved-badge" data-saved ${id ? '' : 'hidden'}>${esc(t('draft_saved', { t: fmtTime(e.updated_at) }))}</span><span class="muted tiny">${esc(t('autosave_note'))}</span>${e.status && e.status !== 'draft' ? ` <span class="tag ${e.status === 'active' ? 'green' : e.status === 'rejected' ? 'red' : 'orange'}">${esc(state.meta.listing_statuses.find((s) => s.value === e.status)?.label)}</span>` : ''}</p>
  ${e.reject_reason ? `<div class="note" style="margin:0 0 16px"><div><b>${esc(t('reject_reason', { r: e.reject_reason }))}</b></div></div>` : ''}
  ${id && !company && !wizard ? `<div class="note" style="margin:0 0 16px">${icon('user')}<div><b>${esc(t('seller_private'))}</b><p>${esc(t('private_sell_hint'))}</p></div></div>` : ''}
  </div>
  <form data-lf novalidate class="${wizard ? 'wz' : ''}">
    ${wizard ? `<div class="wz-head"><button type="button" class="wz-back" data-wz-back aria-label="${esc(t('wz_back'))}">${icon('arrow-left')}</button><div><small data-wz-n></small><b data-wz-t></b></div></div><div class="wz-bar"><i data-wz-bar></i></div>` : ''}
    <div class="box"${st(1)}><h3>${esc(t('what_post'))}</h3>
      ${wizard ? `${wzCats(root.slug)}<h4 class="wz-h">${esc(t('wz_type'))}</h4><div class="wz-subs" data-wz-subs>${wzSubs(root, e.subcategory || root.children[0]?.slug)}</div>` : ''}
      <div class="form-grid">
        ${olx ? `<div class="full" data-title-top></div><div class="full"><label class="lbl">${esc(t('category'))} *</label><button type="button" class="cat-card" data-cat-pick></button></div>` : ''}
        <div ${wizard || olx ? 'hidden' : 'style="display:contents"'}>
        ${field(t('category'), sel('category', state.cats.map((c) => [c.slug, shortCat(c)]), root.slug), { req: true })}
        ${field(t('subcategory'), `<select class="input" name="subcategory">${root.children.map((s) => `<option value="${s.slug}" ${s.slug === e.subcategory ? 'selected' : ''}>${esc(s.name)}</option>`).join('')}</select>`, { req: true })}
        </div>
        <div class="full" data-deal-wrap ${root.kind === 'part' ? 'hidden' : ''}><div class="seg" data-deal style="margin:0">${state.meta.deal_types.map((d) => `<button type="button" data-v="${d.value}" class="${(root.kind === 'part' ? 'sale' : e.deal_type) === d.value ? 'on' : ''}">${esc(d.label)}</button>`).join('')}</div></div>
        <div class="full" data-title-wrap>${field(t('listing_title'), input('title', e.title, `maxlength="80" placeholder="${esc(t('title_ph'))}"`), { req: true, full: true, hint: `${esc(t('title_hint'))} <span data-tcount>${(e.title || '').length}</span> / 80` })}</div>
      </div>
    </div>
    <div class="box" data-photos-box${st(3)}><h3>${esc(t('photos'))} *</h3><p class="tiny muted" style="margin:-6px 0 12px">${esc(t('photos_hint'))}</p>
      <div class="photos-grid" data-photos></div><input type="file" accept="image/jpeg,image/png,image/webp" multiple hidden data-file>
    </div>
    <div class="box"${st(2)}><h3>${esc(t('specs'))}</h3><div data-specs>${specsHtml(root.kind, e, e.deal_type)}</div></div>
    <!-- Tavsif kerak emas: e'lon xarakteristikalar bilan to'ldiriladi -->
    <div class="box"${st(4)}><h3>${esc(t('price_location'))}</h3>
      <div class="form-grid">
        <div class="row2i"><div data-main-price ${e.deal_type === 'rent' && root.kind !== 'service' ? 'hidden' : ''}>${field(t('price'), numIn('price', e.price), { req: true })}</div>${field(t('currency'), sel('currency', cur, e.currency))}</div>
        <div data-unit style="display:contents" ${e.deal_type === 'rent' && root.kind !== 'service' ? 'hidden' : ''}>${unitField(root.kind, e.deal_type, e.price_unit)}</div>
        ${field(t('country'), sel('country', state.meta.countries.map((c) => [c.code, c.name]), e.country), { req: true })}
        ${field(t('city'), `<select class="input" name="region">${await regionOpts(e.country, e.region)}</select>`, { req: true })}
      </div>
      <details class="more-box" data-more-price ${filled(e.vat_rate, e.address, e.lat, e.leasing, e.price_from) ? 'open' : ''}><summary>${esc(t('more_opt'))}</summary>
        <div class="form-grid">
          ${field(t('sp_vat'), sel('vat_rate', vats, e.vat_rate ?? ''))}
          ${field(t('site_address'), input('address', e.address))}
        </div>
        <label class="lbl" style="margin-top:14px">${esc(t('set_on_map'))}</label><div class="map-box" data-pick></div>
        <input type="hidden" name="lat" value="${esc(e.lat ?? '')}"><input type="hidden" name="lng" value="${esc(e.lng ?? '')}">
        <label class="check" style="margin-top:12px"><input type="checkbox" name="leasing" ${e.leasing ? 'checked' : ''}> ${esc(t('leasing'))}</label>
        <label class="check"><input type="checkbox" name="price_from" ${e.price_from ? 'checked' : ''}> ${esc(t('price_from_lbl'))}</label>
      </details>
    </div>
    <div class="box"${st(5)} data-wz-last><h3>${esc(t('seller_contacts'))}</h3>
      <div class="form-grid">
        ${company ? field(t('company'), `<input class="input" value="${esc(company.name)}" disabled>`, { full: true }) : ''}
        ${field(t('contact_person'), input('contact_name', e.contact_name), { req: true })}
        ${field(t('phone'), input('contact_phone', e.contact_phone, 'type="tel"'), { req: true })}
        ${olx ? '' : field(t('email'), input('contact_email', e.contact_email, 'type="email"'))}
      </div>
      <label class="check" style="margin-top:12px"><input type="checkbox" name="accept_messages" ${e.accept_messages ? 'checked' : ''}> ${esc(t('accept_msgs'))}</label>
    </div>
    <div class="box" data-tier-box${st(5)} ${olx ? 'hidden' : ''}><h3>${esc(t('promote_opt'))}</h3><p class="tiny muted" style="margin-top:-6px">${esc(t('promote_opt_sub'))}</p>
      <div data-tiers></div>
    </div>
    <div class="box"${st(5)}><h3>${esc(t('ready'))}</h3><p class="tiny muted" style="margin-top:-6px">${esc(t(state.meta.listing_moderation ? 'ready_sub' : 'ready_sub_now'))}</p>
      <label class="check"><input type="checkbox" name="accept_rules" ${id ? 'checked' : ''}> ${esc(t('accept_rules'))}</label>
      <div style="display:flex;gap:8px;margin-top:14px;flex-wrap:wrap">
        <button class="btn btn-primary ${olx ? 'btn-block btn-lg' : ''}" data-publish>${esc(isActive ? t('save_changes') : t('publish'))}</button>
        <button type="button" class="btn btn-soft" data-preview>${esc(t('preview'))}</button>
        ${isActive ? '' : `<button type="button" class="btn btn-soft" data-draft>${esc(t('save_draft'))}</button>`}
      </div>
    </div>
    ${wizard ? `<div class="wz-foot" data-wz-foot><button type="button" class="btn btn-primary btn-block" data-wz-next>${esc(t('wz_next'))}</button></div>` : ''}
  </form>`);

  return {
    title: id ? t('edit_title') : t('create_title'),
    html,
    mount(main) {
      // VIP / GOLD / PREMIUM narxlari (admin/moderator belgilaydi)
      api('/promo/packages', { silent: true }).then((pk) => {
        const box = $('[data-tiers]', main);
        if (box) box.innerHTML = packageOptions(pk, 'd_tier', '', { withFree: true });
      }).catch(() => { $('[data-tier-box]', main)?.remove(); });
      const chosenTier = () => main.querySelector('input[name=d_tier]:checked')?.value || '';
      const form = $('[data-lf]', main);
      let kind = root.kind;
      let deal = kind === 'part' ? 'sale' : e.deal_type || 'sale';
      let busy = false;

      const drawPhotos = () => {
        $('[data-photos]', main).innerHTML = photos.map((p, i) => `<div><div class="ph"><img src="${esc(p.url)}" alt=""><button type="button" class="x" data-del-photo="${p.id}">${icon('x')}</button></div>${i === 0 ? `<span class="ph-cover">${esc(t('cover'))}</span>` : ''}</div>`).join('')
          + (photos.length < 15 ? `<label class="ph-add" data-add>${icon('image')}${esc(t('add_photo'))}</label>` : '');
      };
      drawPhotos();

      const redraw = () => {
        const v = collect();
        $('[data-specs]', main).innerHTML = specsHtml(kind, v, deal);
        // Yashirin "umumiy" qiymat ijaraga o'tganda soatbay narxga almashadi
        const prevUnit = form.price_unit?.tagName === 'SELECT' ? v.price_unit : undefined;
        $('[data-unit]', main).innerHTML = unitField(kind, deal, prevUnit);
        const rentMode = deal === 'rent' && kind !== 'service';
        $('[data-main-price]', main).hidden = rentMode;
        $('[data-unit]', main).hidden = rentMode;
      };
      const collect = () => {
        const v = {};
        for (const el of form.elements) {
          if (!el.name || el.disabled || el.name.startsWith('d_') || el.name.startsWith('r_') || el.name === 'accept_rules') continue;
          v[el.name] = el.type === 'checkbox' ? el.checked : el.value.trim();
        }
        v.deal_type = deal;
        for (const k of ['price', 'year', 'hours', 'mileage_km', 'power_hp', 'weight_kg', 'stock_qty', 'warranty_months', 'capacity_t']) if (k in v) v[k] = v[k].replace(/[\s ]/g, '').replace(',', '.');
        if ('compatibility' in v) v.compatibility = v.compatibility ? v.compatibility.split(',').map((s) => s.trim()).filter(Boolean) : [];
        if (deal === 'rent' && kind !== 'service' && form.r_hour) {
          const clean = (x) => String(x || '').replace(/[\s ]/g, '').replace(',', '.');
          const rates = Object.fromEntries(['hour', 'shift', 'day', 'month'].map((k) => [k, clean(form[`r_${k}`].value)]).filter(([, x]) => Number(x) > 0));
          const checked = (n) => [...form.querySelectorAll(`input[name=${n}]:checked`)].map((x) => x.value);
          v.rent_terms = {
            rates, shift_hours: form.r_shift_hours?.value, min: form.r_min.value || undefined, fuel: form.r_fuel.checked,
            delivery: form.r_delivery.value || undefined, delivery_price: clean(form.r_delivery_price?.value) || undefined,
            available_from: form.r_from.value || undefined, prepay: clean(form.r_prepay.value) || undefined,
            payment: checked('r_pay'), areas: checked('r_area'),
          };
          // Asosiy narx (qidiruv, saralash, kartochka) — smena > kun > soat > oy
          const main = ['shift', 'day', 'hour', 'month'].find((k) => rates[k]);
          if (main) { v.price = rates[main]; v.price_unit = main === 'month' ? 'total' : main; } else v.price = '';
        }
        if (form.d_pickup || form.d_local) {
          const d = { pickup: form.d_pickup?.value.trim(), local: form.d_local?.value.trim(), national: form.d_national?.value.trim(), payment: form.d_payment?.value.trim() };
          v.delivery = Object.values(d).some(Boolean) ? d : null;
        }
        return v;
      };

      // Saqlashlar navbat bilan: rasm qo'shish, avtosaqlash va "Davom etish" bir vaqtda bo'lsa ham e'lon ikki marta yaratilmaydi
      let saving = Promise.resolve();
      const save = (opts) => { saving = saving.catch(() => {}).then(() => saveNow(opts)); return saving; };
      const saveNow = async ({ silent = false } = {}) => {
        const body = collect();
        if (!id) {
          const r = await api('/listings', { method: 'POST', body, silent });
          id = r.id;
          history.replaceState(null, '', `/create/${id}`);
        } else {
          await api(`/listings/${id}`, { method: 'PATCH', body, silent });
        }
        const b = $('[data-saved]', main);
        b.hidden = false;
        b.textContent = t('draft_saved', { t: new Intl.DateTimeFormat(undefined, { hour: '2-digit', minute: '2-digit' }).format(new Date()) });
      };
      // Mehmon: kiritilganlarni saqlab, kirish oynasini ochish (kirgach sahifa shu ma'lumotlar bilan qayta chiziladi)
      const needAuth = () => {
        if (state.user) return false;
        try {
          const v = Object.fromEntries(Object.entries(collect()).filter(([k, x]) => x !== '' && x !== false && x != null && !/^contact_/.test(k)));
          sessionStorage.setItem(GUEST_KEY, JSON.stringify(v));
        } catch { /* */ }
        requireLogin(onAuthChanged);
        return true;
      };
      const guard = async (fn) => {
        if (needAuth()) return;
        if (busy) return;
        busy = true;
        try { await fn(); } catch (err) { if (err instanceof ApiErr) markErrors(form, err.details); } finally { busy = false; }
      };

      // Avtomatik saqlash (qoralama mavjud bo'lsa)
      const autosave = debounce(() => { if (id && !isActive) save({ silent: true }).catch(() => {}); }, 1500);
      // Ijara: pullik yetkazishda narx maydoni; nom bo'sh bo'lsa marka+modeldan taklif
      let titleTouched = Boolean(e.title);
      form.addEventListener('change', (ev) => {
        if (ev.target.name === 'r_delivery') $('[data-deliv-price]', main).hidden = ev.target.value !== 'paid';
        if (deal === 'rent' && !titleTouched && ['brand', 'model', 'with_operator'].includes(ev.target.name)) {
          const name = [form.brand?.value.trim(), form.model?.value.trim()].filter(Boolean).join(' ');
          if (name) {
            form.title.value = `${t('rent_title_tpl', { name })}${form.with_operator?.checked ? t('rent_title_op') : ''}`.slice(0, 80);
            $('[data-tcount]', main).textContent = form.title.value.length;
          }
        }
      });
      form.addEventListener('input', (ev) => {
        if (ev.target.name === 'title') { titleTouched = true; $('[data-tcount]', main).textContent = ev.target.value.length; }
        if (ev.target.name === 'description') $('[data-dcount]', main).textContent = t('desc_hint', { n: ev.target.value.length });
        ev.target.classList.remove('err');
        autosave();
      });

      $('[data-deal]', main).addEventListener('click', (ev) => {
        const b = ev.target.closest('[data-v]');
        if (!b) return;
        deal = b.dataset.v;
        $$('[data-deal] [data-v]', main).forEach((x) => x.classList.toggle('on', x === b));
        redraw();
        autosave();
      });
      form.category.addEventListener('change', () => {
        const r = findRoot(form.category.value);
        kind = r.kind;
        form.subcategory.innerHTML = r.children.map((s) => `<option value="${s.slug}">${esc(s.name)}</option>`).join('');
        // Ehtiyot qism ijaraga berilmaydi — faqat sotuv
        $('[data-deal-wrap]', main).hidden = kind === 'part';
        if (kind === 'part' && deal !== 'sale') {
          deal = 'sale';
          $$('[data-deal] [data-v]', main).forEach((x) => x.classList.toggle('on', x.dataset.v === 'sale'));
        }
        redraw();
      });
      form.country.addEventListener('change', async () => {
        form.region.innerHTML = await regionOpts(form.country.value, '');
        const c = state.meta.countries.find((x) => x.code === form.country.value);
        if (c) form.currency.value = c.currency;
        rentRegs = await regionsOf(form.country.value).catch(() => []);
        if (deal === 'rent') redraw();
      });

      // Xaritada joy belgilash
      const CITY = { tashkent: [41.31, 69.28], 'tashkent-city': [41.31, 69.28], 'almaty-city': [43.24, 76.95], bishkek: [42.87, 74.57], dushanbe: [38.56, 68.79], ashgabat: [37.96, 58.33], baku: [40.41, 49.87], moscow: [55.76, 37.62], kabul: [34.55, 69.21] };
      const pickEl = $('[data-pick]', main);
      const c0 = e.lat ? null : CITY[e.region] || { UZ: [41.31, 69.28], KZ: [43.24, 76.95], KG: [42.87, 74.57], TJ: [38.56, 68.79], TM: [37.96, 58.33], AZ: [40.41, 49.87], RU: [55.76, 37.62], AF: [34.55, 69.21] }[e.country];
      // Xarita yopiq blok ichida — faqat ochilganda chiziladi (aks holda o'lchami 0 bo'lib qoladi)
      let mapReady = false;
      const initMap = () => {
        if (mapReady) return;
        mapReady = true;
        mapWidget(pickEl, { picked: e.lat ? { lat: e.lat, lng: e.lng } : null, center: c0, zoom: 10, onClick: (p) => { form.lat.value = p.lat; form.lng.value = p.lng; autosave(); } }).catch(() => pickEl.remove());
      };
      const morePrice = $('[data-more-price]', main);
      if (morePrice.open) initMap();
      morePrice.addEventListener('toggle', () => { if (morePrice.open) initMap(); });

      // Rasmlar
      const fileIn = $('[data-file]', main);
      main.addEventListener('click', async (ev) => {
        if (ev.target.closest('[data-add]')) { ev.preventDefault(); if (!needAuth()) fileIn.click(); }
        const del = ev.target.closest('[data-del-photo]');
        if (del) {
          await api(`/listings/${id}/photos/${del.dataset.delPhoto}`, { method: 'DELETE' });
          photos = photos.filter((p) => String(p.id) !== del.dataset.delPhoto);
          drawPhotos();
        }
      });
      fileIn.addEventListener('change', () => guard(async () => {
        if (!fileIn.files.length) return;
        if (!id) await save();
        const fd = new FormData();
        // Katta rasmlar avtomatik kichraytiriladi (tezroq yuklanadi; kartochka va karuselda kesib ko'rsatiladi)
        for (const f of [...fileIn.files].slice(0, 15 - photos.length)) fd.append('files[]', await fitImage(f, { max: 1600 }));
        photos = await api(`/listings/${id}/photos`, { method: 'POST', form: fd });
        fileIn.value = '';
        drawPhotos();
      }));

      $('[data-draft]', main)?.addEventListener('click', () => guard(async () => { await save(); toast(t('saved'), 'ok'); }));
      $('[data-preview]', main).addEventListener('click', () => guard(async () => { await save(); go(`/listing/${id}`); }));
      form.addEventListener('submit', (ev) => {
        ev.preventDefault();
        guard(async () => {
          if (!form.accept_rules.checked) { form.accept_rules.parentElement.style.color = 'var(--red)'; return; }
          if (deal === 'rent' && kind !== 'service' && form.r_hour && !['hour', 'shift', 'day', 'month'].some((k) => Number(String(form[`r_${k}`].value).replace(/[\s ]/g, '')) > 0)) {
            toast(t('rent_need_rate'));
            form.r_shift.classList.add('err');
            form.r_shift.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
          }
          await save();
          try { localStorage.setItem('mx_last_place', JSON.stringify({ country: form.country.value, region: form.region.value })); } catch { /* */ }
          const tier = chosenTier();
          if (isActive) { toast(t('saved'), 'ok'); go(tier ? `/my/listings?promote=${id}&tier=${tier}` : `/listing/${id}`); return; }
          try {
            const r = await api(`/listings/${id}/publish`, { method: 'POST', body: { accept_rules: true } });
            toast(r.status === 'active' ? t('published') : t('sent_moderation'), 'ok');
            // Daraja tanlangan bo'lsa — e'lonlar sahifasida to'lov oynasi ochiladi
            go(tier ? `/my/listings?promote=${id}&tier=${tier}` : '/my/listings');
          } catch (err) {
            if (err.details?.photos) { if (wizard) showStep(3); $('[data-photos-box]', main).scrollIntoView({ behavior: 'smooth' }); }
            throw err;
          }
        });
      });

      // ---------- Markalar va modellar: bosib tanlash ----------
      const chipRow = (cls, items) => `<div class="wz-chips ${cls}">${items.map((x) => `<button type="button" class="chip" data-pick="${esc(x)}">${esc(x)}</button>`).join('')}</div>`;
      const setVal = (el, v) => { el.value = v; el.classList.remove('err'); el.dispatchEvent(new Event('input', { bubbles: true })); el.dispatchEvent(new Event('change', { bubbles: true })); };
      const loadModels = debounce(async () => {
        const box = $('[data-model-chips]', main);
        if (!box || !form.brand?.value.trim()) { if (box) box.innerHTML = ''; return; }
        const d = await api(`/models/${encodeURIComponent(brandSlug(form.brand.value))}`, { silent: true }).catch(() => null);
        box.innerHTML = d?.models?.length ? `<small class="muted tiny">${esc(t('wz_models'))}</small>${chipRow('', d.models.slice(0, 12).map((m) => m.name))}` : '';
      }, 300);
      // Tanlangan chip ko'k bo'lib turadi
      const markChips = () => {
        $$('.wz-chips [data-pick]', main).forEach((c) => {
          const target = c.closest('[data-model-chips]') ? form.model : c.closest('[data-year-chips]') ? form.year : form.brand;
          c.classList.toggle('on', Boolean(target) && target.value.trim().toLowerCase() === c.dataset.pick.toLowerCase());
        });
        $$('[data-cond-v]', main).forEach((c) => c.classList.toggle('on', form.condition?.value === c.dataset.condV));
      };
      // Holat — select o'rniga bosiladigan tugmalar; yil — oxirgi yillar
      const enhanceExtra = () => {
        if (form.condition && !form.condition.dataset.wz) {
          form.condition.dataset.wz = '1';
          form.condition.hidden = true;
          form.condition.insertAdjacentHTML('afterend', `<div class="wz-chips">${[...form.condition.options].filter((o) => o.value).map((o) => `<button type="button" class="chip" data-cond-v="${esc(o.value)}">${esc(o.textContent)}</button>`).join('')}</div>`);
        }
        if (form.year && !form.year.dataset.wz) {
          form.year.dataset.wz = '1';
          const y = new Date().getFullYear();
          form.year.insertAdjacentHTML('afterend', `<div class="wz-chips" data-year-chips>${Array.from({ length: 8 }, (_, i) => `<button type="button" class="chip" data-pick="${y - i}">${y - i}</button>`).join('')}</div>`);
        }
        markChips();
      };
      const enhanceSpecs = () => {
        enhanceExtra();
        if (!form.brand || form.brand.dataset.wz) return;
        form.brand.dataset.wz = '1';
        const list = POP_BRANDS[kind] || (deal === 'rent' ? POP_BRANDS.equipment : null);
        if (list) form.brand.insertAdjacentHTML('afterend', `<small class="muted tiny wz-sub-l">${esc(t('wz_popular'))}</small>${chipRow('', list.slice(0, 10))}`);
        if (form.model) { form.model.insertAdjacentHTML('afterend', '<div data-model-chips></div>'); loadModels(); }
      };
      enhanceSpecs();
      new MutationObserver(enhanceSpecs).observe($('[data-specs]', main), { childList: true });
      $('[data-specs]', main).addEventListener('click', (ev) => {
        const c = ev.target.closest('[data-pick]');
        if (!c) return;
        const target = c.closest('[data-model-chips]') ? form.model : c.closest('[data-year-chips]') ? form.year : form.brand;
        setVal(target, c.dataset.pick);
        if (target === form.brand) loadModels();
        markChips();
      });
      $('[data-specs]', main).addEventListener('click', (ev) => {
        const c = ev.target.closest('[data-cond-v]');
        if (!c) return;
        setVal(form.condition, c.dataset.condV);
        c.parentElement.classList.remove('err');
        markChips();
      });
      // Narxlar 1 000 000 ko'rinishida (saqlashda bo'shliqlar olib tashlanadi)
      const MONEY = new Set(['price', 'r_hour', 'r_shift', 'r_day', 'r_month', 'r_delivery_price']);
      const fmtMoney = (el) => {
        const raw = el.value.replace(/[^\d.,]/g, '');
        const [int, dec] = raw.split(/[.,]/);
        const pretty = (int || '').replace(/^0+(?=\d)/, '').replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
        const next = dec !== undefined ? `${pretty},${dec.slice(0, 2)}` : pretty;
        if (next !== el.value) el.value = next;
      };
      form.addEventListener('input', (ev) => {
        if (ev.target.name === 'brand') loadModels();
        if (MONEY.has(ev.target.name)) fmtMoney(ev.target);
        if (['brand', 'model', 'year'].includes(ev.target.name)) markChips();
      });
      for (const nm of MONEY) if (form[nm]?.value) fmtMoney(form[nm]);

      // ---------- OLX kabi: nom tepada, kategoriya kartasi va tanlash oynasi ----------
      if (olx) {
        $('[data-title-top]', main).append($('[data-title-wrap]', main));
        const card = $('[data-cat-pick]', main);
        const subName = () => findRoot(form.category.value)?.children.find((c) => c.slug === form.subcategory.value)?.name;
        let chosen = Boolean(e.subcategory);
        const drawCard = () => {
          const r = findRoot(form.category.value);
          const img = SUB_IMG[form.subcategory.value] || CAT_IMG[r?.slug];
          card.classList.toggle('empty', !chosen);
          card.innerHTML = chosen
            ? `${img ? `<img src="/img/${img}.webp" alt="">` : `<span class="cat-card-ic">${icon(r?.kind === 'part' ? 'gear' : 'truck')}</span>`}<span class="cat-card-t"><b>${esc(subName() || '')}</b><small>${esc(r ? shortCat(r) : '')}</small></span><u>${esc(t('change'))}</u>`
            : `<span class="cat-card-ic">${icon('grid')}</span><span class="cat-card-t"><b>${esc(t('choose_category'))}</b></span><u>${esc(t('choose'))}</u>`;
        };
        const pick = () => {
          const el = openModal(`<div class="cat-pick"><h3>${esc(t('category'))}</h3><div class="cat-pick-body" data-cp></div></div>`);
          const body = $('[data-cp]', el);
          const roots = () => {
            body.innerHTML = `<div class="wz-cats">${state.cats.map((c) => `<button type="button" class="wz-cat" data-cp-root="${esc(c.slug)}"><b>${esc(shortCat(c))}</b>${CAT_IMG[c.slug] ? `<img src="/img/${CAT_IMG[c.slug]}.webp" alt="">` : ''}</button>`).join('')}</div>`;
          };
          const subs = (slug) => {
            const r = findRoot(slug);
            body.innerHTML = `<button type="button" class="cat-pick-back" data-cp-back>${icon('arrow-left')} ${esc(shortCat(r))}</button><div class="wz-subs">${r.children.map((c) => `<button type="button" class="wz-sub" data-cp-sub="${esc(c.slug)}" data-cp-r="${esc(r.slug)}">${SUB_IMG[c.slug] ? `<img src="/img/${SUB_IMG[c.slug]}.webp" alt="">` : `<span class="wz-sub-ic">${icon(r.kind === 'part' ? 'gear' : 'truck')}</span>`}<span>${esc(c.name)}</span></button>`).join('')}</div>`;
          };
          roots();
          body.addEventListener('click', (ev) => {
            const rb = ev.target.closest('[data-cp-root]');
            if (rb) return subs(rb.dataset.cpRoot);
            if (ev.target.closest('[data-cp-back]')) return roots();
            const sb = ev.target.closest('[data-cp-sub]');
            if (!sb) return;
            if (form.category.value !== sb.dataset.cpR) setVal(form.category, sb.dataset.cpR);
            form.subcategory.value = sb.dataset.cpSub;
            form.subcategory.dispatchEvent(new Event('change', { bubbles: true }));
            chosen = true;
            drawCard();
            closeModal();
            card.classList.remove('err');
          });
        };
        card.addEventListener('click', pick);
        // Nomdan kategoriyani taxmin qilish (tanlanmagan bo'lsa): "JCB 3CX ekskavator" -> Ekskavator-yuklagichlar
        const words = (x) => String(x || '').toLowerCase().split(/[^a-zа-яёўқғҳ0-9']+/i).filter((w) => w.length > 3).map((w) => w.slice(0, Math.max(4, w.length - 3)));
        const guess = debounce(() => {
          if (chosen) return;
          const tw = words(form.title.value);
          if (!tw.length) return;
          let best = null; let score = 0;
          for (const r of state.cats) for (const c of r.children) {
            const cw = words(c.name);
            const hit = cw.filter((w) => tw.some((x) => x.startsWith(w) || w.startsWith(x))).length;
            const sc = hit ? hit * 10 - (cw.length - hit) : 0;
            if (sc > score) { score = sc; best = [r, c]; }
          }
          if (!best) return;
          if (form.category.value !== best[0].slug) setVal(form.category, best[0].slug);
          form.subcategory.value = best[1].slug;
          form.subcategory.dispatchEvent(new Event('change', { bubbles: true }));
          chosen = true;
          drawCard();
        }, 600);
        form.title.addEventListener('input', guess);
        drawCard();
        // Joylashdan oldin: kategoriya tanlanmagan bo'lsa — oyna ochiladi
        form.addEventListener('submit', (ev) => { if (!chosen) { ev.stopImmediatePropagation(); ev.preventDefault(); card.classList.add('err'); card.scrollIntoView({ behavior: 'smooth', block: 'center' }); pick(); } }, true);
      }

      // ---------- Qadamlar ----------
      if (!wizard) return;
      const STEP_T = ['what_post', 'specs', 'photos', 'price_location', 'wz_finish'];
      let step = 1;
      // Nom 5-qadamda (oxirida) ko'rsatiladi — marka/modeldan avtomatik to'ldiriladi
      $('[data-wz-last]', main).prepend($('[data-title-wrap]', main));
      // Sotuv / Ijara — birinchi savol (toifadan oldin)
      $('[data-wstep="1"] h3', main).after($('[data-deal-wrap]', main));
      // Tugallanmagan qoralama bo'lsa — davom ettirish taklifi
      if (state.user) {
        api('/my/listings?status=draft&per_page=1', { silent: true }).then((r) => {
          const d = r?.items?.[0];
          if (d) $('[data-wz-intro]', main).insertAdjacentHTML('afterbegin', `<a class="wz-draft" href="/create/${d.id}">${icon('file')}<span><b>${esc(t('wz_draft'))}</b><small>${esc(d.title || t('no_title'))}</small></span>${icon('chevron')}</a>`);
        }).catch(() => {});
      }
      const showStep = (n) => {
        step = n;
        $$('[data-wstep]', main).forEach((b) => { b.hidden = Number(b.dataset.wstep) !== n; });
        $('[data-wz-n]', main).textContent = t('wz_step', { n, m: WZ_STEPS });
        $('[data-wz-t]', main).textContent = t(STEP_T[n - 1]);
        $('[data-wz-bar]', main).style.width = `${(n / WZ_STEPS) * 100}%`;
        $('[data-wz-foot]', main).hidden = n === WZ_STEPS;
        $('[data-wz-intro]', main).hidden = n > 1;
        window.scrollTo({ top: 0 });
      };
      showStep(resume ? 3 : 1);
      const need = (names) => {
        const bad = names.map((nm) => form[nm]).filter((el) => el && !String(el.value).trim());
        bad.forEach((el) => (el.hidden ? el.nextElementSibling : el)?.classList.add('err'));
        if (bad.length) { toast(t('wz_fill')); (bad[0].hidden ? bad[0].nextElementSibling : bad[0])?.scrollIntoView({ behavior: 'smooth', block: 'center' }); if (!bad[0].hidden) bad[0].focus(); }
        return !bad.length;
      };
      const autoTitle = () => {
        if (titleTouched && form.title.value.trim()) return;
        const sub = findRoot(form.category.value)?.children.find((c) => c.slug === form.subcategory.value)?.name || '';
        const b = form.brand?.value.trim() || '';
        const m = form.model?.value.trim() || '';
        const y = form.year?.value.trim() || '';
        let tt;
        if (kind === 'part') tt = [sub, b, form.part_number?.value.trim()].filter(Boolean).join(' ');
        else if (deal === 'rent' && (b || m)) tt = `${t('rent_title_tpl', { name: [b, m].filter(Boolean).join(' ') })}${form.with_operator?.checked ? t('rent_title_op') : ''}`;
        else tt = [[sub && !b ? sub : '', b, m].filter(Boolean).join(' '), y].filter(Boolean).join(', ');
        if (tt) { form.title.value = tt.slice(0, 80); $('[data-tcount]', main).textContent = form.title.value.length; }
      };
      const valid = (n) => {
        if (n === 2) {
          if (deal === 'rent' && kind !== 'service' && form.r_hour) {
            if (!['hour', 'shift', 'day', 'month'].some((k) => Number(String(form[`r_${k}`].value).replace(/[\s ]/g, '')) > 0)) { toast(t('rent_need_rate')); form.r_shift.classList.add('err'); return false; }
            return true;
          }
          if (kind === 'part') return need(['brand', 'condition']);
          if (kind === 'equipment' && deal === 'sale') return need(['brand', 'model', 'year', 'condition']);
          return true;
        }
        if (n === 3 && !photos.length) {
          toast(t('wz_need_photo'));
          $('[data-add]', main)?.classList.add('err');
          return false;
        }
        if (n === 4) return need([...(deal === 'rent' && kind !== 'service' ? [] : ['price']), 'region']);
        return true;
      };
      $('[data-wz-next]', main).addEventListener('click', () => {
        if (!valid(step)) return;
        if (step === 2) autoTitle();
        showStep(step + 1);
        if (state.user && step >= 3) save({ silent: true }).catch(() => {});
      });
      $('[data-wz-back]', main).addEventListener('click', () => (step > 1 ? showStep(step - 1) : history.back()));
      // 1-qadam: kategoriya va tur plitkalari (yashirin select'larga yoziladi)
      main.addEventListener('click', (ev) => {
        const c = ev.target.closest('[data-wz-cat]');
        if (c) {
          setVal(form.category, c.dataset.wzCat);
          $$('[data-wz-cat]', main).forEach((x) => x.classList.toggle('on', x === c));
          const r = findRoot(c.dataset.wzCat);
          $('[data-wz-subs]', main).innerHTML = wzSubs(r, form.subcategory.value);
          return;
        }
        const sb = ev.target.closest('[data-wz-sub]');
        if (sb) {
          form.subcategory.value = sb.dataset.wzSub;
          $$('[data-wz-sub]', main).forEach((x) => x.classList.toggle('on', x === sb));
          autosave();
        }
      });
    },
  };
}

// ---------- So'rov (zayavka) yaratish ----------
export async function request() {
  if (!state.user) return needLogin();
  const u = state.user;
  const country = state.country || u.country;
  const cur = state.meta.countries.find((c) => c.code === country)?.currency || 'USD';
  const wantRoot = { equipment: 'special', part: 'parts', service: 'special' };
  const pre = new URLSearchParams(location.search);
  const root = state.cats.find((c) => c.slug === pre.get('category')) || state.cats.find((c) => c.slug === 'special');
  const preSub = pre.get('subcategory');
  const preWant = pre.get('want') === 'service' ? 'service' : root.slug === 'parts' ? 'part' : 'equipment';
  const conds = [['any', t('any_cond')], ...state.meta.conditions.map((c) => [c.value, c.label])];
  const html = `
  ${crumbs([[t('home'), '/'], [t('create_request')]])}
  <div class="page-head"><h1 class="page-title">${esc(t('create_request'))}</h1><p class="page-sub">${esc(t('request_sub'))}</p></div>
  <div class="detail side-340">
    <form data-rf novalidate>
      <div class="box"><h3>${esc(t('what_looking'))}</h3>
        <div class="seg seg-want" data-want>${[['equipment', t('want_equipment')], ['part', t('want_part')], ['service', t('want_repair')]].map(([v, l]) => `<button type="button" data-v="${v}" class="${v === preWant ? 'on' : ''}">${esc(l)}</button>`).join('')}</div>
        <p class="tiny muted" data-want-hint style="margin:-4px 0 12px" ${preWant === 'service' ? '' : 'hidden'}>${icon('bell')} ${esc(t('want_repair_hint'))}</p>
        <div class="form-grid">
          ${field(t('category'), sel('category', state.cats.map((c) => [c.slug, shortCat(c)]), root.slug), { req: true })}
          ${field(t('subcategory'), `<select class="input" name="subcategory">${root.children.map((s) => `<option value="${s.slug}" ${s.slug === preSub ? 'selected' : ''}>${esc(s.name)}</option>`).join('')}</select>`, { req: true })}
          ${field(t('request_title'), input('title', '', 'maxlength="120"'), { req: true, full: true })}
        </div>
      </div>
      <div class="box"><h3>${esc(t('requirements'))}</h3>
        <div class="form-grid">
          ${field(t('describe_task'), '<textarea class="input" name="description" maxlength="3000" rows="4"></textarea>', { req: true, full: true })}
          ${field(t('condition'), sel('condition', conds, 'any'))}${field(t('quantity'), input('quantity', ''))}
        </div>
        <label class="btn btn-soft btn-sm" style="margin-top:14px;cursor:pointer">${icon('clip')} <span data-att>${esc(t('attach_file'))}</span><input type="file" name="file" accept="image/jpeg,image/png,application/pdf" hidden></label>
        <p class="tiny muted" style="margin:6px 0 0">${esc(t('attach_hint'))}</p>
      </div>
      <div class="box"><h3>${esc(t('budget_time'))}</h3>
        <div class="form-grid">
          ${field(`${t('budget_from')}, ${cur}`, numIn('budget_min', ''))}${field(`${t('budget_to')}, ${cur}`, numIn('budget_max', ''))}
          ${field(t('city'), `<select class="input" name="region">${await regionOpts(country, state.region)}</select>`, { req: true })}
          ${field(t('when_needed'), input('needed_by', ''), { req: true })}
        </div>
        <label class="check" style="margin-top:12px"><input type="checkbox" name="needs_delivery"> ${esc(t('needs_delivery'))}</label>
      </div>
      <div class="box"><h3>${esc(t('contact_info'))}</h3>
        <div class="form-grid">
          ${field(t('your_name'), input('contact_name', u.name), { req: true })}${field(t('company'), input('company_name', u.company?.name || ''))}
          ${field(t('phone'), input('contact_phone', u.phone, 'type="tel"'), { req: true })}${field(t('email'), input('contact_email', u.email || '', 'type="email"'))}
        </div>
        <label class="check" style="margin-top:12px"><input type="checkbox" name="accept_messages" checked> ${esc(t('receive_offers'))}</label>
      </div>
      <div class="box">
        <label class="check"><input type="checkbox" name="agree"> ${esc(t('agree_personal'))}</label>
        <div style="display:flex;gap:8px;margin-top:14px;flex-wrap:wrap"><button class="btn btn-primary">${esc(t('publish_request'))}</button><button type="button" class="btn btn-soft" data-draft>${esc(t('save_draft'))}</button></div>
        <p class="tiny muted" style="margin:10px 0 0">${esc(t('request_note'))}</p>
      </div>
    </form>
    <aside class="steps-card" style="position:sticky;top:12px">
      <span style="color:var(--kicker)">${icon('clipboard')}</span>
      <h3>${esc(t('suppliers_come'))}</h3>
      <b>01 · ${esc(t('step1'))}</b><p>${esc(t('step1s'))}</p>
      <b>02 · ${esc(t('step2'))}</b><p>${esc(t('step2s'))}</p>
      <b>03 · ${esc(t('step3'))}</b><p style="margin-bottom:0">${esc(t('step3s'))}</p>
    </aside>
  </div>`;
  return {
    title: t('create_request'),
    html,
    mount(main) {
      const form = $('[data-rf]', main);
      let want = preWant;
      $('[data-want]', main).addEventListener('click', (ev) => {
        const b = ev.target.closest('[data-v]');
        if (!b) return;
        want = b.dataset.v;
        $$('[data-want] [data-v]', main).forEach((x) => x.classList.toggle('on', x === b));
        $('[data-want-hint]', main).hidden = want !== 'service';
        form.category.value = wantRoot[want];
        form.category.dispatchEvent(new Event('change'));
      });
      form.category.addEventListener('change', () => {
        const r = findRoot(form.category.value);
        form.subcategory.innerHTML = r.children.map((s) => `<option value="${s.slug}">${esc(s.name)}</option>`).join('');
      });
      form.file.addEventListener('change', () => { $('[data-att]', main).textContent = form.file.files[0]?.name || t('attach_file'); });
      form.addEventListener('input', (ev) => ev.target.classList.remove('err'));
      const send = async (draft) => {
        if (!draft && !form.agree.checked) { form.agree.parentElement.style.color = 'var(--red)'; return; }
        const v = {};
        for (const el of form.elements) if (el.name && el.type !== 'file' && el.name !== 'agree') v[el.name] = el.type === 'checkbox' ? el.checked : el.value.trim();
        v.budget_min = v.budget_min.replace(/\s/g, '');
        v.budget_max = v.budget_max.replace(/\s/g, '');
        if (v.condition === 'any') v.condition = '';
        Object.assign(v, { want, deal_type: want === 'service' ? 'service' : 'sale', country, currency: cur, draft });
        if (!v.needed_by && !draft) { markErrors(form, { needed_by: 'required' }); return; }
        try {
          const r = await api('/requests', { method: 'POST', body: v });
          if (form.file.files[0]) {
            const fd = new FormData();
            fd.append('file', form.file.files[0]);
            await api(`/requests/${r.id}/attachment`, { method: 'POST', form: fd });
          }
          toast(draft ? t('saved') : t('request_sent', { n: r.notified_sellers }), 'ok');
          go('/my/orders?tab=requests');
        } catch (err) { if (err instanceof ApiErr) markErrors(form, err.details); }
      };
      form.addEventListener('submit', (ev) => { ev.preventDefault(); send(false); });
      $('[data-draft]', main).addEventListener('click', () => send(true));
    },
  };
}

export { requireLogin, onAuthChanged };
