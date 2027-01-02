// Ratsiya: tugmani bosib turib gapirish, kelgan ovozlarni navbat bilan eshittirish
import { C, $, $$, h, icon, api, toast, hm, S, raw } from './core.js';
const queue = []; let au, busy;
const next = () => { if (busy || !queue.length) return; busy = true; au ??= new Audio(); au.src = queue.shift(); const end = () => { busy = false; next(); }; au.onended = au.onerror = end; au.play().catch(() => { busy = false; queue.length = 0; toast('Eshitish uchun ▶ tugmasini bosing', true); }); };
export const play = src => { queue.push(src); next(); };
export const radioAuto = v => { if (v != null) localStorage.yogoRadio = v ? '1' : '0'; return localStorage.yogoRadio !== '0'; };

/** Bosib turganda yozadi, qo'yib yuborganda send(FormData) chaqiriladi */
export function talk(b, send) {
  let rec, t0, stop, tm, held = false; const max = C.radio_secs || 30, lab = $('span', b), text = lab.textContent;
  const start = async e => {
    if (held || b.disabled) return; e.preventDefault(); held = true; if (e.pointerId != null) b.setPointerCapture?.(e.pointerId);
    let st; try { st = await navigator.mediaDevices.getUserMedia({ audio: true }); } catch { held = false; return toast('Mikrofonga ruxsat bering', true); }
    if (!held) { st.getTracks().forEach(x => x.stop()); return toast('Gapirish uchun bosib turing'); }
    const mime = ['audio/webm;codecs=opus', 'audio/mp4', 'audio/ogg;codecs=opus'].find(x => window.MediaRecorder?.isTypeSupported(x)), part = []; rec = new MediaRecorder(st, mime ? { mimeType: mime, audioBitsPerSecond: 24000 } : {});
    rec.ondataavailable = x => x.data.size && part.push(x.data);
    rec.onstop = async () => { st.getTracks().forEach(x => x.stop()); clearInterval(tm); const s = (Date.now() - t0) / 1000; b.classList.remove('rec'); lab.textContent = text; if (s < .7) return toast('Gapirish uchun bosib turing'); const f = new FormData(); f.append('file', new Blob(part, { type: rec.mimeType }), 'ovoz'); f.append('secs', Math.max(1, Math.min(max, Math.round(s)))); b.disabled = true; try { await send(f); } catch (x) { toast(x.message, true); } finally { b.disabled = false; } };
    t0 = Date.now(); rec.start(); b.classList.add('rec'); tm = setInterval(() => { const s = Math.floor((Date.now() - t0) / 1000); lab.textContent = `Gapiring… ${s} / ${max} s`; if (s >= max) stop(); }, 250);
  };
  stop = () => { held = false; if (rec?.state === 'recording') rec.stop(); };
  b.onpointerdown = start; b.onpointerup = b.onpointercancel = stop; b.oncontextmenu = e => e.preventDefault(); b.onkeydown = e => { if (e.key === ' ' && !e.repeat) start(e); }; b.onkeyup = e => { if (e.key === ' ') stop(); }; b.onblur = stop;
}
/** Xabarlar ro'yxati va gapirish tugmasi. src(id) — ovoz manzili */
export const radioList = (l, src) => h`<div class="rdl">${l.map(x => h`<button class="rdm ${x.user_id === S.me.id ? 'me' : ''}" data-pl="${src(x.id)}"><i>${icon('play')}</i><span><b>${x.user_id === S.me.id ? 'Siz' : +x.staff ? x.name || 'Dispetcher' : x.name}</b><small>${x.secs} s · ${hm(x.at)}${x.driver_id ? ' · shaxsiy' : ' · umumiy'}</small></span></button>`)}${!l.length && h`<p class="muted">Hali gap yo‘q</p>`}</div>`;
export const radioBtn = (t = 'Bosib turib gapiring') => h`<button type="button" class="btn p big rdb">${icon('mic')}<span>${t}</span></button>`;
export const radioBind = root => { $$('[data-pl]', root).forEach(b => b.onclick = () => play(b.dataset.pl)); const l = $('.rdl', root); if (l) l.scrollTop = 1e6; };
export const radioSwitch = () => h`<label class="row between">O‘zi eshittirsin<input type="checkbox" class="sw" id="rda" ${raw(radioAuto() ? 'checked' : '')}></label>`;
