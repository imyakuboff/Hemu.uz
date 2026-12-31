// Texnika turlari uchun bir xil uslubdagi belgilar (MoveXGo dizayn tizimi: to'q ko'k + kulrang, yassi, yumaloq burchaklar)
// viewBox 64×48, yer chizig'i y=42. Har bir kategoriya va tur uchun alohida rasm.
const N = '#162438'; // asosiy (to'q ko'k)
const G = '#8e97a2'; // ikkinchi darajali (kulrang)
const L = '#d3d9e0'; // och (oyna, disk)
const B = '#316dc8'; // aksent (ko'k)

const wheel = (cx, cy, r = 6) => `<circle cx="${cx}" cy="${cy}" r="${r}" fill="${N}"/><circle cx="${cx}" cy="${cy}" r="${r * 0.42}" fill="${L}"/>`;
const track = (x, y, w, h = 8) => `<rect x="${x}" y="${y}" width="${w}" height="${h}" rx="${h / 2}" fill="${N}"/>${[0.25, 0.5, 0.75].map((k) => `<circle cx="${x + w * k}" cy="${y + h / 2}" r="${h * 0.22}" fill="${L}"/>`).join('')}`;
const cab = (x, y, w, h, c = N) => `<rect x="${x}" y="${y}" width="${w}" height="${h}" rx="2.5" fill="${c}"/><rect x="${x + 2}" y="${y + 2}" width="${w - 4}" height="${h * 0.42}" rx="1.5" fill="${L}"/>`;
// Yuk mashinasi asosi: o'ngda kabina, pastda shassi va g'ildiraklar
const truckBase = (wheels = [14, 26, 50]) => `<rect x="6" y="31" width="52" height="5" rx="2" fill="${G}"/>${cab(44, 17, 14, 16)}${wheels.map((x) => wheel(x, 38, 5)).join('')}`;

const S = {
  excavator: `${track(6, 33, 30)}<rect x="8" y="24" width="26" height="9" rx="2.5" fill="${G}"/>${cab(24, 13, 10, 12)}<path d="M18 25 L38 9 L50 16" fill="none" stroke="${N}" stroke-width="4.5" stroke-linecap="round" stroke-linejoin="round"/><path d="M48 15 L58 21 L54 31 L46 27 Z" fill="${G}"/>`,
  backhoe: `<path d="M4 30 L10 24 L14 30 Z" fill="${G}"/><rect x="12" y="24" width="34" height="10" rx="3" fill="${G}"/>${cab(20, 12, 12, 13)}<path d="M44 26 L54 12 L60 18" fill="none" stroke="${N}" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/><path d="M58 17 L62 25 L57 28 Z" fill="${N}"/>${wheel(17, 36, 7)}${wheel(41, 37, 5.5)}`,
  loader: `<path d="M3 26 L13 26 L15 37 L6 37 Z" fill="${G}"/><path d="M14 28 L24 18" stroke="${N}" stroke-width="4" stroke-linecap="round"/><rect x="20" y="24" width="34" height="11" rx="3" fill="${G}"/>${cab(34, 10, 13, 15)}${wheel(25, 36, 7)}${wheel(48, 36, 7)}`,
  crane: `${truckBase([12, 22, 50])}<rect x="10" y="26" width="30" height="5" rx="2" fill="${N}"/><path d="M14 26 L50 6" stroke="${N}" stroke-width="4" stroke-linecap="round"/><path d="M50 6 L50 14" stroke="${G}" stroke-width="1.5"/><path d="M47 14 h6 l-3 4 z" fill="${B}"/>`,
  manipulator: `${truckBase()}<rect x="6" y="27" width="34" height="4" rx="1.5" fill="${G}"/><path d="M40 27 L40 14 L30 8 L20 13" fill="none" stroke="${N}" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/><path d="M20 13 L20 19" stroke="${G}" stroke-width="1.5"/>`,
  dump: `${truckBase()}<path d="M6 30 L8 15 L42 15 L42 30 Z" fill="${G}"/><path d="M10 19 H38 M10 23 H38" stroke="${L}" stroke-width="1.5"/>`,
  bulldozer: `${track(10, 33, 34)}<rect x="12" y="23" width="30" height="10" rx="2.5" fill="${G}"/>${cab(28, 12, 12, 12)}<path d="M8 20 L4 22 L4 40 L8 42" fill="none" stroke="${N}" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/><path d="M8 32 L14 30" stroke="${N}" stroke-width="3"/><path d="M42 36 L52 40" stroke="${N}" stroke-width="3" stroke-linecap="round"/>`,
  roller: `<rect x="4" y="26" width="18" height="16" rx="8" fill="${N}"/><rect x="8" y="30" width="10" height="8" rx="4" fill="${L}"/><rect x="18" y="24" width="30" height="10" rx="3" fill="${G}"/>${cab(30, 10, 13, 15)}${wheel(46, 36, 6.5)}`,
  aerial: `${truckBase()}<path d="M36 30 L14 12" stroke="${N}" stroke-width="3.5" stroke-linecap="round"/><path d="M14 12 L24 6" stroke="${N}" stroke-width="3" stroke-linecap="round"/><rect x="22" y="2" width="10" height="7" rx="1.5" fill="${B}"/>`,
  tractorUnit: `<rect x="10" y="30" width="48" height="5" rx="2" fill="${G}"/><rect x="12" y="26" width="12" height="4" rx="2" fill="${N}"/>${cab(36, 9, 22, 22)}${wheel(16, 38, 5)}${wheel(27, 38, 5)}${wheel(50, 38, 5)}`,
  tractor: `<rect x="22" y="22" width="28" height="10" rx="3" fill="${G}"/><path d="M14 10 h14 v16 h-14 z" fill="${N}"/><rect x="16" y="12" width="10" height="7" rx="1.5" fill="${L}"/><path d="M44 22 v-6" stroke="${N}" stroke-width="2.5" stroke-linecap="round"/>${wheel(19, 33, 9)}${wheel(48, 37, 5.5)}`,
  other: `<rect x="14" y="8" width="15" height="15" rx="4" fill="${N}"/><rect x="35" y="8" width="15" height="15" rx="4" fill="${G}"/><rect x="14" y="27" width="15" height="15" rx="4" fill="${G}"/><path d="M42.5 28 v13 M36 34.5 h13" stroke="${N}" stroke-width="3.5" stroke-linecap="round"/>`,
  flatbed: `${truckBase()}<rect x="4" y="26" width="38" height="5" rx="1.5" fill="${G}"/><path d="M4 26 v-5 M42 26 v-5" stroke="${G}" stroke-width="2" stroke-linecap="round"/>`,
  van: `${truckBase()}<rect x="4" y="11" width="38" height="20" rx="2.5" fill="${G}"/><path d="M10 11 v20 M18 11 v20" stroke="${L}" stroke-width="1" opacity=".6"/>`,
  bus: `<rect x="4" y="12" width="56" height="23" rx="5" fill="${G}"/><rect x="8" y="16" width="38" height="8" rx="2" fill="${L}"/><rect x="50" y="16" width="7" height="14" rx="2" fill="${N}"/><path d="M18 16 v8 M28 16 v8 M38 16 v8" stroke="${G}" stroke-width="2"/>${wheel(15, 37, 5.5)}${wheel(47, 37, 5.5)}`,
  trailer: `<rect x="6" y="12" width="44" height="20" rx="2.5" fill="${G}"/><path d="M50 30 L60 30" stroke="${N}" stroke-width="3" stroke-linecap="round"/><rect x="4" y="31" width="40" height="3" fill="${N}"/>${wheel(30, 38, 5)}${wheel(41, 38, 5)}`,
  mixer: `${truckBase()}<g transform="rotate(-12 24 22)"><ellipse cx="24" cy="22" rx="18" ry="9" fill="${G}"/><path d="M14 15 Q18 22 14 29 M24 13 Q28 22 24 31 M34 14 Q38 22 34 30" fill="none" stroke="${B}" stroke-width="2.5"/></g>`,
  pump: `${truckBase()}<path d="M40 28 L12 22 L40 16 L14 10" fill="none" stroke="${N}" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/><rect x="34" y="24" width="8" height="7" rx="1.5" fill="${G}"/>`,
  compressor: `<rect x="10" y="12" width="34" height="22" rx="4" fill="${G}"/><path d="M16 18 h22 M16 23 h22 M16 28 h22" stroke="${L}" stroke-width="2" stroke-linecap="round"/><path d="M44 30 L58 34" stroke="${N}" stroke-width="3" stroke-linecap="round"/><circle cx="58" cy="34" r="2.5" fill="${N}"/>${wheel(27, 37, 6)}`,
  generator: `<rect x="8" y="12" width="48" height="26" rx="4" fill="${G}"/><rect x="12" y="16" width="16" height="18" rx="2" fill="${N}"/><path d="M14 21 h12 M14 25 h12 M14 29 h12" stroke="${G}" stroke-width="1.5"/><path d="M42 15 L35 26 h6 l-3 9 l9 -12 h-6 l3 -8 z" fill="${B}"/><rect x="10" y="38" width="8" height="4" rx="1" fill="${N}"/><rect x="46" y="38" width="8" height="4" rx="1" fill="${N}"/>`,
  paver: `<path d="M4 22 L14 22 L16 34 L4 34 Z" fill="${G}"/><rect x="14" y="20" width="34" height="14" rx="3" fill="${G}"/>${cab(30, 8, 12, 13)}${track(16, 34, 26, 7)}<rect x="46" y="32" width="14" height="6" rx="1.5" fill="${N}"/>`,
  // Ehtiyot qismlar
  gear: `<g transform="translate(32 24)"><path d="${gearPath(15, 11, 8)}" fill="${N}"/><circle r="5.5" fill="${L}"/></g>`,
  tooth: `<path d="M14 10 H38 L52 34 L46 38 L20 38 L14 30 Z" fill="${G}"/><path d="M20 38 L16 44 M30 38 L28 44 M40 38 L40 44" stroke="${N}" stroke-width="4" stroke-linecap="round"/><rect x="14" y="10" width="24" height="6" rx="2" fill="${N}"/>`,
  disc: `<circle cx="28" cy="24" r="17" fill="${N}"/><circle cx="28" cy="24" r="12" fill="${G}"/><circle cx="28" cy="24" r="4" fill="${L}"/>${[0, 72, 144, 216, 288].map((a) => `<circle cx="${28 + 8 * Math.cos((a * Math.PI) / 180)}" cy="${24 + 8 * Math.sin((a * Math.PI) / 180)}" r="1.6" fill="${N}"/>`).join('')}<path d="M40 10 h10 a3 3 0 0 1 3 3 v10 h-13 z" fill="${B}"/>`,
  engine: `<rect x="12" y="16" width="36" height="20" rx="3" fill="${N}"/><rect x="16" y="10" width="28" height="7" rx="2" fill="${G}"/><path d="M22 10 v-3 M30 10 v-3 M38 10 v-3" stroke="${G}" stroke-width="3" stroke-linecap="round"/><rect x="4" y="22" width="8" height="8" rx="2" fill="${G}"/><rect x="48" y="20" width="10" height="12" rx="2" fill="${G}"/><path d="M18 24 h24 M18 29 h24" stroke="${G}" stroke-width="2" stroke-linecap="round"/><rect x="16" y="36" width="6" height="5" rx="1" fill="${N}"/><rect x="38" y="36" width="6" height="5" rx="1" fill="${N}"/>`,
  gearbox: `<g transform="translate(22 26)"><path d="${gearPath(12, 9, 8)}" fill="${N}"/><circle r="4" fill="${L}"/></g><g transform="translate(43 18)"><path d="${gearPath(9, 6.5, 7)}" fill="${G}"/><circle r="3" fill="${L}"/></g>`,
  hydraulic: `<rect x="6" y="18" width="30" height="12" rx="3" fill="${N}"/><rect x="36" y="21" width="20" height="6" rx="2" fill="${G}"/><circle cx="58" cy="24" r="4" fill="none" stroke="${N}" stroke-width="3"/><circle cx="6" cy="24" r="4" fill="none" stroke="${N}" stroke-width="3"/><path d="M14 18 v-6 h8" fill="none" stroke="${B}" stroke-width="2.5" stroke-linecap="round"/>`,
  filter: `<rect x="20" y="8" width="24" height="34" rx="5" fill="${G}"/><rect x="20" y="8" width="24" height="7" rx="3" fill="${N}"/><path d="M24 20 v18 M28 20 v18 M32 20 v18 M36 20 v18 M40 20 v18" stroke="${L}" stroke-width="1.6"/>`,
  tire: `<circle cx="32" cy="24" r="18" fill="${N}"/><circle cx="32" cy="24" r="10" fill="${G}"/><circle cx="32" cy="24" r="4" fill="${L}"/>${[0, 30, 60, 90, 120, 150, 180, 210, 240, 270, 300, 330].map((a) => `<rect x="31" y="5" width="2" height="5" rx="1" fill="${G}" transform="rotate(${a} 32 24)"/>`).join('')}`,
  battery: `<rect x="10" y="14" width="44" height="26" rx="4" fill="${N}"/><rect x="16" y="9" width="8" height="5" rx="1.5" fill="${G}"/><rect x="40" y="9" width="8" height="5" rx="1.5" fill="${G}"/><path d="M17 26 h8 M21 22 v8 M39 26 h8" stroke="${L}" stroke-width="2.5" stroke-linecap="round"/><path d="M34 18 L28 28 h5 l-2 7 l7 -10 h-5 l2 -7 z" fill="${B}"/>`,
  body: `<path d="M10 40 V16 Q10 10 16 10 H40 L52 22 V40 Z" fill="${G}"/><path d="M15 15 H38 L46 23 H15 Z" fill="${L}"/><rect x="36" y="28" width="9" height="3" rx="1.5" fill="${N}"/><path d="M52 22 L58 20 L58 28 L52 28" fill="${N}"/>`,
  oil: `<path d="M14 18 H40 L44 22 V40 H14 Z" fill="${N}"/><rect x="18" y="12" width="12" height="6" rx="1.5" fill="${G}"/><path d="M44 24 L54 18 L56 21 L46 28" fill="${G}"/><path d="M20 28 h16 v6 h-16 z" fill="${L}"/><path d="M56 26 q2 4 0 6 q-2 -2 0 -6" fill="${B}"/>`,
};

function gearPath(r1, r2, teeth) {
  const pts = [];
  for (let i = 0; i < teeth * 2; i += 1) {
    const a = (Math.PI * i) / teeth;
    const r = i % 2 ? r2 : r1;
    pts.push(`${(r * Math.cos(a)).toFixed(2)} ${(r * Math.sin(a)).toFixed(2)}`);
  }
  return `M${pts.join(' L')} Z`;
}

// Kategoriya / tur slugi -> belgi
const MAP = {
  special: 'excavator', parts: 'gear', trucks: 'dump', construction: 'mixer',
  excavators: 'excavator', 'backhoe-loaders': 'backhoe', loaders: 'loader', 'truck-cranes': 'crane', manipulators: 'manipulator',
  'special-dump-trucks': 'dump', bulldozers: 'bulldozer', rollers: 'roller', 'aerial-platforms': 'aerial',
  'special-tractor-units': 'tractorUnit', 'special-tractors': 'tractor', 'special-other': 'other',
  'parts-special': 'tooth', 'parts-trucks': 'disc', 'parts-tractors': 'gear', engines: 'engine', gearboxes: 'gearbox',
  hydraulics: 'hydraulic', filters: 'filter', tires: 'tire', electrics: 'battery', 'body-parts': 'body', consumables: 'oil',
  'dump-trucks': 'dump', 'tractor-units': 'tractorUnit', 'flatbed-trucks': 'flatbed', vans: 'van', buses: 'bus', trailers: 'trailer',
  'concrete-mixers': 'mixer', 'concrete-pumps': 'pump', compressors: 'compressor', generators: 'generator', 'road-machinery': 'paver',
};

export const machineIcon = (slug, cls = '') => {
  const k = MAP[slug] || (S[slug] ? slug : 'other');
  return `<svg class="mi ${cls}" viewBox="0 0 64 48" aria-hidden="true">${S[k]}</svg>`;
};
export const hasMachineIcon = (slug) => Boolean(MAP[slug] || S[slug]);
