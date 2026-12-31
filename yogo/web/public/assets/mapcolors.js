// OpenStreetMap ranglari -> bizning och xarita. Android ham shu ro'yxatni oladi
export const D = `F2EFE9 FCFBF7
E0DFDF F8F8F6
D9D0C9 EEF0F5
C4B6AB DDE1EC
FFFFFF FFFFFF
BBBBBB D5DAE8
FCD6A4 C9D0E3
A06B00 B3BBD2
F7FABF D9DFEE
707D05 BCC4D8
E892A2 B4BDD6
DC2A67 9FA9C6
F9B29C BEC7DD
C84E2F A9B3CE
AAD3DF B5DCF8
C8FACC DDF2D8
CDEBB0 E4F2DB
ADD19E D3EACB
DEF6C0 E9F5E0
AAE0CB D9F0E2
EBDBE8 F5F5F9
FFD6D1 FAF6F4
F2DAD9 F9F6F3
FFFFE5 FDFCF4
F5E9C6 FAF6E8
EEF0D5 F8F8EC
707070 C3C8D5
000000 4A4F5B
333333 5A606C
777777 8D93A0
C77400 B9BFCB
734A08 A4AAB8
AC39AC BCC1CE
0092DA 9DB6DA
8D618B A5ABB9
CFAACF E6E6F0
0D8517 9CC79A
D40000 C2A6AE`;
const N = 32; let lut;
const build = () => { const h = s => [0, 2, 4].map(i => parseInt(s.slice(i, i + 2), 16)), p = D.split('\n').map(l => [h(l), h(l.slice(7))]); lut = new Uint8Array(N * N * N * 3);
  for (let i = 0; i < N * N * N; i++) { const c = [i >> 10, i >> 5 & 31, i & 31].map(v => v * 255 / (N - 1)), o = [0, 0, 0]; let s = 0; for (const [a, b] of p) { const d = (c[0] - a[0]) ** 2 + (c[1] - a[1]) ** 2 + (c[2] - a[2]) ** 2 + 30, w = 1 / (d * d); s += w; for (let k = 0; k < 3; k++) o[k] += w * b[k]; } for (let k = 0; k < 3; k++) lut[i * 3 + k] = Math.round(o[k] / s); } };
const q = v => (v * (N - 1) + 127) / 255 | 0;
export function recolor(px) { if (!lut) build(); for (let i = 0; i < px.length; i += 4) { const k = (q(px[i]) << 10 | q(px[i + 1]) << 5 | q(px[i + 2])) * 3; px[i] = lut[k]; px[i + 1] = lut[k + 1]; px[i + 2] = lut[k + 2]; } }
