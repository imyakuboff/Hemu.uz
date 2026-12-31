<?php

// Sayt (API'dan tashqari): fayllar, SEO (robots, sitemap), IndexNow, vizitka, qisqa manzillar, SPA sahifalari.
// Productionda nginx statik fayllarni (public/, uploads/) o'zi beradi — PHP faqat sahifa HTML'i va dinamik qismlar uchun.
use App\Hemu\{Cfg, Db, Misc, People, Seo, Store, Util, Vizitka};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

$csp = "default-src 'self'; img-src 'self' data: blob: https://*.tile.openstreetmap.org https://api-maps.yandex.ru https://*.maps.yandex.net https://yastatic.net https://yandex.ru https://*.yandex.ru; style-src 'self' 'unsafe-inline'; font-src 'self' https://api-maps.yandex.ru https://*.maps.yandex.net https://yastatic.net https://yandex.ru https://*.yandex.ru; script-src 'self' https://api-maps.yandex.ru https://*.maps.yandex.net https://yastatic.net https://yandex.ru https://*.yandex.ru; connect-src 'self' https://api-maps.yandex.ru https://*.maps.yandex.net https://yastatic.net https://yandex.ru https://*.yandex.ru; worker-src 'self' blob:; frame-src https://api-maps.yandex.ru https://*.maps.yandex.net https://yastatic.net https://yandex.ru https://*.yandex.ru; manifest-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'";

Route::get('/health', fn () => response()->json(['ok' => true, 'time' => Util::iso()]));

Route::get('/uploads/{dir}/{name}', function (string $dir, string $name) {
    if (!in_array($dir, ['listings', 'avatars', 'banners'], true) || !preg_match('/^[A-Za-z0-9._-]+$/', $name)) abort(404);
    $f = rtrim(Cfg::get('uploadDir'), '/') . "/$dir/$name";
    if (!is_file($f)) abort(404);
    return response()->file($f, ['Cache-Control' => 'public, max-age=31536000, immutable']);
});

Route::get('/robots.txt', fn () => response(Seo::robots(), 200, ['Content-Type' => 'text/plain; charset=utf-8']));
Route::get('/sitemap.xml', fn () => response(Seo::sitemapIndex(), 200, ['Content-Type' => 'application/xml']));
Route::get('/sitemap-{lang}.xml', function (string $lang) {
    $xml = Seo::sitemap($lang === 'main' ? '' : $lang);
    if ($xml === null) abort(404);
    return response($xml, 200, ['Content-Type' => 'application/xml']);
})->where('lang', '[a-z]{2,4}');

// IndexNow kalit fayli
Route::get('/{key}.txt', function (string $key) {
    if ($key !== Misc::indexNowKey()) return response('not found', 404);
    return response($key, 200, ['Content-Type' => 'text/plain']);
})->where('key', '[a-f0-9]{32}');

// Elektron vizitka: /u/:slug/(vizitka|stiker|qr).(png|svg)
Route::get('/u/{slug}/{what}.{format}', function (Request $r, string $slug, string $what, string $format) {
    $k = (string) $r->query('k', '');
    $withPhone = strlen($k) === 20 && hash_equals(People::ownerKey($slug), $k);
    $out = Vizitka::render($slug, $what, $format, $withPhone);
    if (!$out) return response('not found', 404, ['Content-Type' => 'text/plain']);
    $h = ['Content-Type' => $out['type'], 'Cache-Control' => $withPhone ? 'private, no-store' : 'public, max-age=3600', 'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'"];
    if ($r->query('download')) $h['Content-Disposition'] = "attachment; filename=\"hemu-$slug-$what.$format\"";
    return response($out['body'], 200, $h);
})->where(['slug' => '[a-z0-9-]+', 'what' => 'vizitka|stiker|qr', 'format' => 'png|svg']);

// Boshqa saytlarga o'rganganlar yozadigan manzillar
foreach (['/listings', '/search', '/ads', '/elonlar'] as $p) {
    Route::get($p, function (Request $r) { $qs = $r->getQueryString(); return response('', 301, ['Location' => '/catalog' . ($qs ? "?$qs" : '')]); });
}

// Barcha qolgan manzillar: statik fayl (lokal), kompaniya qisqa manzili yoki SPA sahifasi
Route::get('/{path?}', function (Request $r, ?string $path = null) use ($csp) {
    $pub = Seo::publicDir();
    $rel = '/' . ltrim((string) $path, '/');
    // Statik fayl (productionda bu yerga yetib kelmaydi — nginx beradi)
    if ($rel !== '/' && pathinfo($rel, PATHINFO_EXTENSION)) {
        $f = realpath($pub . $rel);
        if (!$f || !str_starts_with($f, $pub . '/') || !is_file($f) || preg_match('#/\.#', $rel)) abort(404);
        $immutable = $r->query('v') || preg_match('/\.(jpg|jpeg|png|svg|webp|ico|woff2?)$/', $f);
        $mime = ['js' => 'text/javascript', 'css' => 'text/css', 'json' => 'application/json', 'webmanifest' => 'application/manifest+json', 'svg' => 'image/svg+xml', 'html' => 'text/html', 'mp3' => 'audio/mpeg', 'ogg' => 'audio/ogg', 'woff2' => 'font/woff2'][strtolower(pathinfo($f, PATHINFO_EXTENSION))] ?? null;
        return response()->file($f, array_filter(['Cache-Control' => $immutable ? 'public, max-age=31536000, immutable' : 'no-cache', 'Content-Type' => $mime, 'Content-Security-Policy' => $csp]));
    }
    // Kompaniya qisqa manzili: /nom va /s/nom
    if (preg_match('#^/s/([A-Za-z0-9-]{3,30})/?$#', $rel, $m) || (preg_match('#^/([A-Za-z0-9][A-Za-z0-9-]{1,28}[A-Za-z0-9])/?$#', $rel, $m) && !in_array(strtolower($m[1]), Store::RESERVED, true))) {
        $c = Db::get('SELECT id FROM companies WHERE LOWER(store_slug) = ? AND blocked = 0', strtolower($m[1]));
        if ($c) return response('', 302, ['Location' => "/company/{$c['id']}"]);
    }
    $p = strlen($rel) > 1 ? rtrim($rel, '/') : $rel;
    $routes = Seo::spaRoutes();
    $status = 200;
    $h = ['Cache-Control' => 'no-cache', 'Content-Security-Policy' => $csp, 'Content-Type' => 'text/html; charset=utf-8'];
    $ok = !$routes;
    foreach ($routes as $re) if (@preg_match($re, $p)) { $ok = true; break; }
    if (!$ok) { $status = 404; $h['X-Robots-Tag'] = 'noindex'; }
    return response(Seo::renderIndex($p, $r->query->all(), $r->header('accept-language')), $status, $h);
})->where('path', '^(?!api/|uploads/).*');
