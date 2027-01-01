// Bosh ekrandagi jonli 3D shahar: turli sohalar belgilari va ular orasida yuradigan ma'lumot yo'llari.
// WebGL bo'lmasa yoki harakat cheklangan bo'lsa, img/city.webp surati qoladi.
{
const canvas = document.getElementById('city');
const still = matchMedia('(prefers-reduced-motion: reduce)').matches;
const P = 13, R = 4.2, N = 9;              // kvartal qadami, yo'l kengligi, kvartallar soni (har tomonga)
const FX = 10, FZ = -14;                   // shahar markazi
let seed = 7;
const rnd = () => (seed = (seed * 16807) % 2147483647) / 2147483647;
const pick = a => a[Math.floor(rnd() * a.length)];

// Qutilardan bitta geometriya yig'uvchi
const maker = () => {
  const pos = [], nor = [], col = [], uv = [];
  const c = new THREE.Color();
  const box = (w, h, d, x, y, z, color, win) => {
    const g = new THREE.BoxGeometry(w, h, d).toNonIndexed();
    const p = g.attributes.position, n = g.attributes.normal, u = g.attributes.uv;
    c.set(color);
    for (let i = 0; i < p.count; i++) {
      pos.push(p.getX(i) + x, p.getY(i) + y + h / 2, p.getZ(i) + z);
      nor.push(n.getX(i), n.getY(i), n.getZ(i));
      col.push(c.r, c.g, c.b);
      const side = Math.abs(n.getX(i)) > .5 ? d : w, wall = win && Math.abs(n.getY(i)) < .5;
      uv.push(wall ? u.getX(i) * Math.round(side / 1.1) : 0, wall ? u.getY(i) * Math.round(h / 1.3) : 0);
    }
  };
  const build = () => {
    const g = new THREE.BufferGeometry();
    g.setAttribute('position', new THREE.Float32BufferAttribute(pos, 3));
    g.setAttribute('normal', new THREE.Float32BufferAttribute(nor, 3));
    g.setAttribute('color', new THREE.Float32BufferAttribute(col, 3));
    g.setAttribute('uv', new THREE.Float32BufferAttribute(uv, 2));
    return g;
  };
  return { box, build };
};

const start = () => {
  const gl = new THREE.WebGLRenderer({ canvas, antialias: true });
  gl.setPixelRatio(Math.min(devicePixelRatio || 1, 1.75));
  gl.shadowMap.enabled = true;
  gl.shadowMap.type = THREE.PCFSoftShadowMap;
  const scene = new THREE.Scene();
  scene.background = new THREE.Color('#2c64bb');
  const cam = new THREE.OrthographicCamera(-1, 1, 1, -1, 1, 600);

  scene.add(new THREE.HemisphereLight('#ffffff', '#5b8fe0', .72));
  const sun = new THREE.DirectionalLight('#fff3d6', .62);
  sun.position.set(-50, 95, 40);
  sun.castShadow = true;
  sun.shadow.mapSize.set(2048, 2048);
  Object.assign(sun.shadow.camera, { left: -95, right: 95, top: 95, bottom: -95, near: 1, far: 260 });
  sun.shadow.bias = -.0012;
  scene.add(sun);

  const fill = new THREE.DirectionalLight('#ffe9b8', .22); fill.position.set(60, 30, 20); scene.add(fill);

  // Deraza naqshi
  const t = document.createElement('canvas'); t.width = t.height = 64;
  const x = t.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, 64, 64);
  x.fillStyle = '#a9c4ee'; x.fillRect(16, 14, 32, 34);
  const tex = new THREE.CanvasTexture(t); tex.wrapS = tex.wrapT = THREE.RepeatWrapping; tex.anisotropy = 4;
  const mat = new THREE.MeshLambertMaterial({ vertexColors: true, map: tex });
  const add = (m, parent = scene) => { const o = new THREE.Mesh(m.build(), mat); o.castShadow = o.receiveShadow = true; parent.add(o); return o; };

  // --- Shahar
  const city = maker(), W = P - R;
  const E = (N + .5) * P;
  city.box(E * 2, 1, E * 2, 0, -1.3, 0, '#2455a3');
  for (let i = -N; i <= N; i++) for (let j = -N; j <= N; j++) {
    const cx = (i + .5) * P, cz = (j + .5) * P;
    city.box(W, .3, W, cx, -.3, cz, '#4a86dc');
    if (rnd() < .1) {                      // bog'
      for (let n = 0; n < 7; n++) { const a = (rnd() - .5) * 6.5, b = (rnd() - .5) * 6.5, q = 1 + rnd() * .8; city.box(.25, .8, .25, cx + a, 0, cz + b, '#1d4a91'); city.box(q, q * 1.3, q, cx + a, .7, cz + b, '#7fb0f2'); }
      continue;
    }
    const near = Math.max(0, 1 - Math.hypot(cx - FX, cz - FZ) / 70);
    const tall = () => Math.max(1.6, (1.8 + rnd() * 3.4) * (1 + near * near * 2.6));
    const shade = () => pick(['#5b93e6', '#6ea2ec', '#4c86dd', '#86b2f1', '#5b93e6', '#e9f1fc']);
    const put = (w, d, a, b) => {
      const h = tall(), c = shade();
      city.box(w, h, d, cx + a, 0, cz + b, c, true);
      if (h > 7) city.box(w * .6, 1.2, d * .6, cx + a, h, cz + b, c);
      else if (rnd() < .5) city.box(.9, .5, .9, cx + a + w * .2, h, cz + b - d * .2, '#dbe6f6');
    };
    if (rnd() < .3) put(W - 1.6, W - 1.6, 0, 0);
    else if (rnd() < .5) { put(3.4, W - 1.4, -2, 0); put(3.2, W - 1.4, 2.1, 0); }
    else for (const a of [-2, 2]) for (const b of [-2, 2]) put(3.2, 3.2, a, b);
  }
  add(city);

  const Y = '#f6c849', D = '#162438';

  // --- Transport (oldi +x tomonda): furgon, yuk mashinasi, avtobus, taksi, yengil mashina
  const wheels = (m, xs) => { for (const a of xs) m.box(.95, .95, 2.15, a, 0, 0, '#101a29'); };
  const models = [
    () => { const m = maker(); wheels(m, [-1.6, 1.6]); m.box(5.6, 2, 1.9, 0, .5, 0, Y); m.box(5.3, .75, 1.94, .2, 1.35, 0, D); m.box(5.6, .25, 1.9, 0, 2.5, 0, '#fff'); return m; },
    () => { const m = maker(); wheels(m, [-1.9, 1.7]); m.box(5.2, .3, 1.7, 0, .7, 0, D); m.box(1.3, 1.8, 1.9, 1.95, .9, 0, '#fff'); m.box(.5, .8, 1.94, 2.4, 1.6, 0, D); m.box(3.6, 2.4, 2.05, -.7, 1, 0, '#fff'); m.box(3.62, .5, 2.08, -.7, 1.7, 0, '#316dc8'); return m; },
    () => { const m = maker(); wheels(m, [-.9, .9]); m.box(3, .7, 1.6, 0, .4, 0, Y); m.box(1.6, .6, 1.4, -.2, 1.1, 0, D); m.box(.5, .25, .8, -.2, 1.7, 0, '#fff'); return m; },
    () => { const m = maker(); wheels(m, [-.9, .9]); m.box(3, .7, 1.6, 0, .4, 0, '#fff'); m.box(1.6, .6, 1.4, -.2, 1.1, 0, D); return m; },
  ].map(f => f().build());
  const L = (N + .5) * P, cars = [];
  for (let r = -N + 1; r < N; r++) for (const alongX of [true, false]) for (const dir of [1, -1]) {
    for (let k = -N; k < N; k++) if (rnd() < .2) {
      const o = new THREE.Mesh(models[pick([0, 1, 1, 2, 3, 3, 3])], mat); o.castShadow = true;
      o.rotation.y = alongX ? (dir > 0 ? 0 : Math.PI) : (dir > 0 ? -Math.PI / 2 : Math.PI / 2);
      scene.add(o);
      // Hammasi bir tezlikda, kesishuvchi yo'nalishlar yarim qadamga surilgan: to'qnashuv bo'lmaydi
      cars.push({ o, alongX, dir, lane: r * P + (alongX ? dir : -dir) * 1.05, at: k * P + (alongX ? 0 : P / 2) });
    }
  }

  // --- Soha belgilari: savat, karta, tibbiyot, ta'lim, kafe, yetkazib berish, uy, hisobot
  const icons = [
    'M2 4h3l3 11h10l3-8H6M9 20h.01M17 20h.01', 'M2 6h20v13H2zM2 10.500h20M6 15h4', 'M12 4v16M4 12h16', 'M1 9l11-5 11 5-11 5zM6 11.500V17c3 3 9 3 12 0v-5.500',
    'M4 8h13v6a5 5 0 0 1-5 5H9a5 5 0 0 1-5-5zM17 9h2a2.500 2.500 0 0 1 0 5h-2M8 2v3M13 2v3', 'M1 6h13v11H1zM14 10h5l4 4v3h-9M6 19h.01M18 19h.01', 'M3 11l9-8 9 8M6 9v11h12V9M10 20v-6h4v6', 'M4 20V11M10 20V4M16 20v-7M22 20H2',
  ];
  const badge = d => {
    const c = document.createElement('canvas'); c.width = 192; c.height = 248;
    const g = c.getContext('2d');
    g.fillStyle = Y; g.beginPath(); g.arc(96, 96, 90, Math.PI * .8, Math.PI * .2); g.quadraticCurveTo(140, 190, 96, 244); g.quadraticCurveTo(52, 190, 23, 149); g.fill();
    g.fillStyle = D; g.beginPath(); g.arc(96, 96, 70, 0, 7); g.fill();
    g.translate(57, 57); g.scale(3.25, 3.25); g.strokeStyle = '#fff'; g.lineWidth = 2.4; g.lineCap = g.lineJoin = 'round'; g.stroke(new Path2D(d));
    const m = new THREE.Sprite(new THREE.SpriteMaterial({ map: new THREE.CanvasTexture(c), depthTest: false }));
    m.scale.set(6, 7.75, 1); m.center.set(.5, 0); m.renderOrder = 5; scene.add(m); return m;
  };
  const spots = [[1, -2], [-1, -1], [4, 1], [3, -1], [2, 1], [3, 3], [5, 0], [0, -4]];
  const pins = spots.map(([i, j], k) => {
    const v = new THREE.Vector3((i + .5) * P, 13 + (k % 3) * 2, (j + .5) * P);
    return { v, m: badge(icons[k]) };
  });
  // Belgilarni bog'lovchi yoylar va ular bo'ylab yuruvchi nuqtalar
  const wire = new THREE.MeshBasicMaterial({ color: '#ffffff', transparent: true, opacity: .8 }), dot = new THREE.MeshBasicMaterial({ color: Y });
  const arcs = [[0, 1], [0, 3], [0, 4], [0, 7], [1, 4], [4, 5], [4, 2], [3, 2], [3, 6], [1, 7]].map(([a, b], i) => {
    const A = pins[a].v, B = pins[b].v, mid = A.clone().add(B).multiplyScalar(.5); mid.y += 9;
    const q = new THREE.QuadraticBezierCurve3(A, mid, B);
    scene.add(new THREE.Mesh(new THREE.TubeGeometry(q, 40, .13, 6), wire));
    const balls = [0, .5].map(o => { const m = new THREE.Mesh(new THREE.SphereGeometry(.62, 14, 10), dot); scene.add(m); return { m, o }; });
    return { q, balls, s: i % 2 ? .1 : -.1 };
  });

  const size = () => {
    const w = canvas.clientWidth, h = canvas.clientHeight; if (!w || !h) return;
    gl.setSize(w, h, false);
    const wide = w > 820, S = wide ? 58 : 62, a = w / h;
    Object.assign(cam, { left: -S * a / 2, right: S * a / 2, top: S / 2, bottom: -S / 2 });
    // keng ekranda diqqat markazi o'ngda, telefonda pastda
    const sx = wide ? -S * a * .2 : 0, sy = wide ? -2 : S * .2, k = Math.SQRT1_2;
    const tx = FX + sx * k, tz = FZ - sx * k;
    cam.position.set(tx + 120, 105 + sy, tz + 120); cam.lookAt(tx, sy, tz);
    cam.updateProjectionMatrix();
  };
  const draw = s => {
    for (const c of cars) {
      const p = ((c.at + c.dir * s * 2.6 + L) % (2 * L) + 2 * L) % (2 * L) - L;
      c.o.position.set(c.alongX ? p : c.lane, 0, c.alongX ? c.lane : p);
    }
    pins.forEach((p, i) => p.m.position.set(p.v.x, p.v.y + Math.sin(s * 1.5 + i) * .4, p.v.z));
    for (const a of arcs) for (const b of a.balls) b.m.position.copy(a.q.getPoint((((s * a.s + b.o) % 1) + 1) % 1));
    gl.render(scene, cam);
  };
  let on = true, raf = 0, clock = 12, last = 0;
  const loop = n => { raf = 0; if (!on || document.hidden) return; clock += Math.min(.05, (n - last) / 1000); last = n; draw(clock); raf = requestAnimationFrame(loop); };
  const wake = () => { if (!raf && !still) raf = requestAnimationFrame(loop); };
  const ro = new ResizeObserver(() => { size(); draw(clock); }); ro.observe(canvas);
  const io = new IntersectionObserver(e => { on = e[0].isIntersecting; if (on) wake(); }); io.observe(canvas);
  document.addEventListener('visibilitychange', wake);
  size(); draw(clock); canvas.classList.add('ready'); wake();
};
try { if (window.THREE) start(); } catch (e) { console.warn('3D ishlamadi, surat ko\'rsatiladi', e.message); }
}
