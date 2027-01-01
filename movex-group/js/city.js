// Bosh ekrandagi jonli 3D shahar: ko'k kvartallar, sariq minora kranlar, yo'ldagi texnika.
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
  const city = maker(), W = P - R, sites = [[1, -1], [-1, -3], [3, -4], [3, 1], [-3, 1], [0, 2], [5, -2]];
  const E = (N + .5) * P;
  city.box(E * 2, 1, E * 2, 0, -1.3, 0, '#2455a3');
  for (let i = -N; i <= N; i++) for (let j = -N; j <= N; j++) {
    const cx = (i + .5) * P, cz = (j + .5) * P;
    city.box(W, .3, W, cx, -.3, cz, '#4a86dc');
    const k = sites.findIndex(s => s[0] === i && s[1] === j);
    if (k >= 0) {                          // qurilayotgan bino
      const f = 3 + k % 3;
      city.box(W - .6, .12, W - .6, cx, 0, cz, '#dbe6f6');
      for (let n = 0; n < f; n++) {
        for (const a of [-2, 0, 2]) for (const b of [-2, 0, 2]) city.box(.3, 1.7, .3, cx + a - .9, n * 2, cz + b + .9, '#c4d6f0');
        city.box(5, .3, 5, cx - .9, n * 2 + 1.7, cz + .9, '#f4f8fe');
      }
      continue;
    }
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

  // --- Kranlar
  const Y = '#f6c849', D = '#162438';
  const cranes = sites.map(([i, j], k) => {
    const g = new THREE.Group(), H = 15 + (k * 5) % 9;
    g.position.set((i + .5) * P + 2.9, 0, (j + .5) * P - 2.9);
    const mast = maker(); mast.box(1.9, .6, 1.9, 0, 0, 0, '#dbe6f6'); mast.box(.8, H, .8, 0, 0, 0, Y); add(mast, g);
    const top = new THREE.Group(); top.position.y = H;
    const jib = maker();
    jib.box(13, .55, .55, 5.5, .6, 0, Y); jib.box(4, .55, .55, -3, .6, 0, Y); jib.box(1.6, 1.6, 1.1, -4.3, -.3, 0, D);
    jib.box(.5, 3, .5, 0, .6, 0, Y); jib.box(1.1, 1.2, 1.1, .7, -.6, 0, '#fff');
    jib.box(.1, 6, .1, 9, -5.4, 0, D); jib.box(2.6, .5, 1.2, 9, -5.9, 0, '#fff');
    add(jib, top); g.add(top); scene.add(g);
    return { top, a: k * 1.7, s: .1 + (k % 3) * .04 };
  });

  // --- Texnika (oldi +x tomonda)
  const wheels = (m, xs) => { for (const a of xs) m.box(.95, .95, 2.15, a, 0, 0, '#101a29'); };
  const models = [
    () => { const m = maker(); wheels(m, [-1.9, -.8, 1.7]); m.box(5.2, .3, 1.7, 0, .7, 0, D); m.box(1.3, 1.9, 1.9, 1.95, .9, 0, '#fff'); m.box(.5, .8, 1.94, 2.4, 1.7, 0, D); m.box(3.4, 1.5, 2, -.75, 1, 0, Y); return m; },
    () => { const m = maker(); wheels(m, [-1.9, 1.7]); m.box(5.2, .3, 1.7, 0, .7, 0, D); m.box(1.3, 1.8, 1.9, 1.95, .9, 0, '#fff'); m.box(.5, .8, 1.94, 2.4, 1.6, 0, D); m.box(3.6, 2.4, 2.05, -.7, 1, 0, '#fff'); m.box(3.62, .5, 2.08, -.7, 1.7, 0, '#316dc8'); return m; },
    () => { const m = maker(); wheels(m, [-2, -.9, 1.7]); m.box(5.4, .5, 1.8, 0, .7, 0, Y); m.box(1.2, 1.6, 1.8, 2, 1.1, 0, '#fff'); m.box(.45, .7, 1.84, 2.4, 1.7, 0, D); m.box(1.5, 1.2, 1.5, -1.4, 1.2, 0, Y); m.box(6, .6, .6, .4, 2.9, 0, Y); return m; },
    () => { const m = maker(); wheels(m, [-.9, .9]); m.box(3, .7, 1.6, 0, .4, 0, '#fff'); m.box(1.6, .6, 1.4, -.2, 1.1, 0, D); return m; },
  ].map(f => f().build());
  const L = (N + .5) * P, cars = [];
  for (let r = -N + 1; r < N; r++) for (const alongX of [true, false]) for (const dir of [1, -1]) {
    for (let k = -N; k < N; k++) if (rnd() < .2) {
      const o = new THREE.Mesh(models[pick([0, 1, 1, 2, 3, 3])], mat); o.castShadow = true;
      o.rotation.y = alongX ? (dir > 0 ? 0 : Math.PI) : (dir > 0 ? -Math.PI / 2 : Math.PI / 2);
      scene.add(o);
      // Hammasi bir tezlikda, kesishuvchi yo'nalishlar yarim qadamga surilgan: to'qnashuv bo'lmaydi
      cars.push({ o, alongX, dir, lane: r * P + (alongX ? dir : -dir) * 1.05, at: k * P + (alongX ? 0 : P / 2) });
    }
  }

  // --- Joylashuv belgilari
  const pin = () => {
    const g = new THREE.Group(), m = c => new THREE.MeshLambertMaterial({ color: c, emissive: c, emissiveIntensity: .25 });
    const ball = new THREE.Mesh(new THREE.SphereGeometry(1.7, 28, 20), m(Y)); ball.position.y = 4;
    const tip = new THREE.Mesh(new THREE.ConeGeometry(1.5, 3.3, 28), m(Y)); tip.rotation.x = Math.PI; tip.position.y = 1.65;
    const eye = new THREE.Mesh(new THREE.SphereGeometry(1, 20, 14), m(D)); eye.position.set(.62, 4.5, .62);
    g.add(ball, tip, eye); g.traverse(o => o.castShadow = true); scene.add(g); return g;
  };
  const vis = cars.filter(c => Math.abs(c.lane) < 4 * P && Math.abs(c.at) < 5 * P);
  const pins = [0, 1, 2, 3, 4, 5, 6].map(i => ({ g: pin(), c: vis[Math.floor(i * vis.length / 7)] })).filter(p => p.c);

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
    for (const c of cranes) c.top.rotation.y = c.a + Math.sin(s * c.s) * 1.5;
    for (const c of cars) {
      const p = ((c.at + c.dir * s * 2.6 + L) % (2 * L) + 2 * L) % (2 * L) - L;
      c.o.position.set(c.alongX ? p : c.lane, 0, c.alongX ? c.lane : p);
    }
    pins.forEach((p, i) => p.g.position.set(p.c.o.position.x, 4.2 + Math.sin(s * 1.6 + i) * .35, p.c.o.position.z));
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
