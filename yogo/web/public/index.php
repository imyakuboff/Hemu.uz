<?php
declare(strict_types=1);
$path = rawurldecode((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if (PHP_SAPI === 'cli-server' && $path !== '/' && is_file(__DIR__ . $path) && !str_ends_with($path, '.php')) return false;
require dirname(__DIR__) . '/app/boot.php';
header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: strict-origin-when-cross-origin');
try {
    if (str_starts_with($path, '/api/')) {
        header('X-Frame-Options: DENY');
        require dirname(__DIR__) . '/app/routes_api.php'; require dirname(__DIR__) . '/app/routes_admin.php'; require dirname(__DIR__) . '/app/routes_hooks.php';
        // Android HttpURLConnection PATCH ni bilmaydi: POST + sarlavha
        $m = $_SERVER['REQUEST_METHOD']; if ($m === 'POST' && ($_SERVER['HTTP_X_HTTP_METHOD'] ?? '') === 'PATCH') $m = 'PATCH';
        if (!Http::run($m, $path)) fail('not_found', 404);
        exit;
    }
    // Sahifalar: hammasi bitta qobiq, mazmunini JS chizadi
    $app = match (true) { str_starts_with($path, '/admin') => 'admin', $path === '/widget' => 'widget', default => 'site' };
    if ($path === '/widget') {
        // Vidjet faqat ro'yxatdagi saytlarda ochiladi
        Settings::need('widget'); $s = Db::val('SELECT sites FROM points WHERE code=? AND active=1', [(string)($_GET['p'] ?? '')]);
        $h = array_filter(preg_split('/[\s,]+/', (string)$s), fn($x) => preg_match('/^[a-z0-9.-]+$/i', $x));
        header("Content-Security-Policy: frame-ancestors 'self'" . ($h ? ' https://' . implode(' https://', $h) : ''));
    } else header("Content-Security-Policy: frame-ancestors 'self'");
    $c = Settings::publicConfig(); $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES); $v = is_dev() ? time() : filemtime(__DIR__ . '/assets/app.css');
    $color = preg_match('/^#[0-9a-f]{6}$/i', $c['color']) ? $c['color'] : '#406fe5';
    ?><!doctype html>
<html lang="uz"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><title><?= $e($c['name']) ?><?= $app === 'admin' ? ' — boshqaruv' : ' — taksi va yetkazib berish' ?></title>
<meta name="description" content="<?= $e($c['name']) ?>: taksi, yetkazib berish, shaharlararo va haydovchi bilan ijara."><meta name="theme-color" content="<?= $color ?>"><link rel="icon" href="/assets/logo.svg" type="image/svg+xml"><link rel="manifest" href="/assets/manifest.json">
<script>document.documentElement.dataset.theme=localStorage.yogoTheme||'light'</script>
<link rel="stylesheet" href="/assets/app.css?v=<?= $v ?>"><style>:root{--blue:<?= $color ?>}</style></head>
<body class="is-<?= $app ?>"><div id="app"></div><script>window.CFG=<?= json_encode($c, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script type="module" src="/assets/<?= $app === 'admin' ? "admin.js?v=$v" : 'site.js' ?>"></script></body></html><?php
} catch (Fail $x) {
    if (str_starts_with($path, '/api/')) Http::json(['ok' => false, 'error' => $x->err, 'message' => Lang::err($x->err, Lang::current(), $x->vars)], $x->status); else { http_response_code($x->status); echo htmlspecialchars(Lang::err($x->err, 'uz', $x->vars)); }
} catch (Throwable $x) {
    // Postgres: raqam o'rniga matn yoki juda katta raqam kelgan manzil
    if (str_starts_with($path, '/api/') && $x instanceof PDOException && in_array($x->errorInfo[0] ?? '', ['22P02', '22003'], true)) { Http::json(['ok' => false, 'error' => 'not_found', 'message' => Lang::err('not_found', Lang::current())], 404); exit; }
    error_log((string)$x); if (str_starts_with($path, '/api/')) Http::json(['ok' => false, 'error' => 'server', 'message' => Lang::err('server', Lang::current())], 500); else { http_response_code(500); echo 'Serverda xato'; }
}
