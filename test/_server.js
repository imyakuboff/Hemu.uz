// Test serveri: standart — Node (src/server.js). HEMU_PHP=1 bo'lsa — o'sha bazaga ulangan Laravel (laravel/).
// Ikkala backend bir xil testlardan o'tishi kerak.
const { spawn } = require('node:child_process');
const path = require('node:path');
const net = require('node:net');

const freePort = () => new Promise((res) => { const s = net.createServer(); s.listen(0, '127.0.0.1', () => { const p = s.address().port; s.close(() => res(p)); }); });

const cfgFile = path.join(require('node:os').tmpdir(), `hemu-test-cfg-${process.pid}.json`);
const overrides = {};
// Sozlamani testda o'zgartirish: Node config'iga va (HEMU_PHP=1 da) Laravel o'qiydigan faylga
function setConfig(patch) {
  const config = require('../src/config');
  for (const [k, v] of Object.entries(patch)) {
    const parts = k.split('.');
    let o = config;
    for (const p of parts.slice(0, -1)) o = o[p];
    o[parts.at(-1)] = v;
    overrides[k] = v;
  }
  if (process.env.HEMU_PHP === '1') require('node:fs').writeFileSync(cfgFile, JSON.stringify(overrides));
}

// Rate limitlarni tozalash: Node'da xotira, Laravel'da kalit avlodi (_rl) almashadi
function resetRateLimits() {
  require('../src/lib/auth').resetRateLimits();
  overrides._rl = (overrides._rl || 0) + 1;
  if (process.env.HEMU_PHP === '1') require('node:fs').writeFileSync(cfgFile, JSON.stringify(overrides));
}

async function start(dbFile) {
  const { boot } = require('../src/server');
  const app = boot(dbFile);
  if (process.env.HEMU_PHP !== '1') {
    const server = await new Promise((r) => { const s = app.listen(0, () => r(s)); });
    return { base: `http://127.0.0.1:${server.address().port}`, close: () => server.close() };
  }
  const port = await freePort();
  const root = path.join(__dirname, '..', 'laravel');
  const env = {
    ...process.env,
    APP_ENV: 'testing', APP_DEBUG: 'false', DB_CONNECTION: 'sqlite', DB_DATABASE: dbFile,
    CACHE_STORE: 'file', CACHE_PATH: path.join(require("node:os").tmpdir(), `hemu-cache-${Date.now()}-${port}`), LOG_CHANNEL: 'stderr', HEMU_TEST_CFG: cfgFile, PHP_CLI_SERVER_WORKERS: '4',
  };
  // Hujjat ildizi bo'sh papka: hamma so'rov Laravel'ga boradi (laravel/public dagi fayllar SPA yo'llarini buzmaydi)
  const docroot = require('node:fs').mkdtempSync(path.join(require('node:os').tmpdir(), 'hemu-root-'));
  const child = spawn('php', ['-d', 'variables_order=EGPCS', '-d', 'opcache.jit=disable', '-S', `127.0.0.1:${port}`, '-t', docroot, path.join(root, 'public', 'index.php')], { env, stdio: ['ignore', 'ignore', 'pipe'] });
  child.stderr.on('data', (d) => { const s = String(d); if (!/Accepted|Closing|\[200\]|\[20\d\]|\[30\d\]|\[4\d\d\]|Development Server|started/.test(s)) process.stderr.write(`[php] ${s}`); });
  const base = `http://127.0.0.1:${port}`;
  for (let i = 0; i < 100; i++) {
    try { await fetch(`${base}/up`); break; } catch { await new Promise((r) => setTimeout(r, 100)); }
  }
  return { base, close: () => child.kill() };
}

module.exports = { start, setConfig, resetRateLimits };
