<?php

// src/routes/tools.js — Telegram, chat shablonlari, ommaviy yuklash (Excel/Word/CSV), diler fidi, kengaytirilgan statistika
use App\Hemu\{ApiError, Auth, Categories, Ctx, Db, Feeds, Geo, Http, Import, Office, Telegram, Util};
use Illuminate\Support\Facades\Route;

final class HemuTools
{
    const TPL_TEXT = [
        'uz' => ['sheet' => "E'lonlar", 'cats' => 'Kategoriyalar', 'vals' => 'Qiymatlar', 'sample' => 'Namuna', 'field' => 'Ustun', 'value' => 'Qiymat', 'meaning' => "Ma'nosi", 'cat' => 'Kategoriya', 'sub' => 'Rubrika'],
        'ru' => ['sheet' => 'Объявления', 'cats' => 'Категории', 'vals' => 'Значения', 'sample' => 'Пример', 'field' => 'Столбец', 'value' => 'Значение', 'meaning' => 'Значение (описание)', 'cat' => 'Категория', 'sub' => 'Рубрика'],
        'en' => ['sheet' => 'Listings', 'cats' => 'Categories', 'vals' => 'Values', 'sample' => 'Example', 'field' => 'Column', 'value' => 'Value', 'meaning' => 'Meaning', 'cat' => 'Category', 'sub' => 'Subcategory'],
    ];
    const DOCX_TPL = [
        'uz' => ['title' => "HEMU.UZ — e'lonlar ro'yxati", 'new' => 'yangi', 'used' => 'b/u', 's1' => "JCB yoqilg'i filtri 32/925869", 's2' => 'JCB JS220 ekskavator', 'd1' => "Original, zavod qadog'ida", 'd2' => "Yaxshi holatda, hujjatlari bor",
            'notes' => ["Har bir qator — bitta e'lon. Ehtiyot qism ham, texnika ham bitta jadvalda bo'lishi mumkin.", "«Rasm» katakchasiga rasmni qo'ying (Qo'yish → Rasm) — e'longa o'zi qo'shiladi.", "Kerak bo'lsa qator qo'shing. Namuna qatorlari yuklanmaydi. Kategoriya nomdan avtomatik aniqlanadi."],
            'cols' => ['title' => 'Nomi', 'price' => 'Narx', 'currency' => 'Valyuta', 'part_number' => 'Artikul', 'stock_qty' => 'Soni', 'brand' => 'Marka', 'model' => 'Model', 'year' => 'Yil', 'condition' => 'Holati', 'compatibility' => 'Mos texnika', 'description' => 'Tavsif', 'photos' => 'Rasm']],
        'ru' => ['title' => 'HEMU.UZ — список объявлений', 'new' => 'новое', 'used' => 'б/у', 's1' => 'Фильтр топливный JCB 32/925869', 's2' => 'Экскаватор JCB JS220', 'd1' => 'Оригинал, заводская упаковка', 'd2' => 'Хорошее состояние, документы есть',
            'notes' => ['Каждая строка — одно объявление. Запчасти и техника могут быть в одной таблице.', 'Вставьте фото в ячейку «Фото» (Вставка → Рисунок) — оно добавится к объявлению.', 'Добавляйте строки по необходимости. Строки-примеры не загружаются. Категория определяется по названию.'],
            'cols' => ['title' => 'Название', 'price' => 'Цена', 'currency' => 'Валюта', 'part_number' => 'Артикул', 'stock_qty' => 'Количество', 'brand' => 'Марка', 'model' => 'Модель', 'year' => 'Год', 'condition' => 'Состояние', 'compatibility' => 'Совместимость', 'description' => 'Описание', 'photos' => 'Фото']],
        'en' => ['title' => 'HEMU.UZ — listings', 'new' => 'new', 'used' => 'used', 's1' => 'JCB fuel filter 32/925869', 's2' => 'JCB JS220 excavator', 'd1' => 'Genuine, factory packed', 'd2' => 'Good condition, documents available',
            'notes' => ['Each row is one listing. Parts and machines can share one table.', 'Paste a photo into the «Photo» cell (Insert → Picture) — it is added to the listing.', 'Add rows as needed. Example rows are skipped. The category is detected from the title.'],
            'cols' => ['title' => 'Title', 'price' => 'Price', 'currency' => 'Currency', 'part_number' => 'Part number', 'stock_qty' => 'Quantity', 'brand' => 'Brand', 'model' => 'Model', 'year' => 'Year', 'condition' => 'Condition', 'compatibility' => 'Compatible with', 'description' => 'Description', 'photos' => 'Photo']],
    ];

    public static function tplLang(string $l): string
    {
        return in_array($l, ['uz', 'ru', 'en'], true) ? $l : (in_array($l, ['prs', 'ps'], true) ? 'en' : 'ru');
    }

    public static function feedView(?array $f): ?array
    {
        return $f ? [
            'url' => $f['url'], 'active' => (bool) $f['active'], 'last_run_at' => $f['last_run_at'], 'last_status' => $f['last_status'], 'last_error' => $f['last_error'],
            'stats' => $f['stats'] ? json_decode($f['stats'], true) : null,
            'listings' => (int) Db::val("SELECT COUNT(*) FROM listings WHERE feed_id = ? AND status = 'active'", $f['id']),
        ] : null;
    }

    public static function download(string $body, string $type, string $name)
    {
        return response($body, 200, ['Content-Type' => $type, 'Content-Disposition' => "attachment; filename=\"$name\""]);
    }
}

// ---------- Telegram ----------
Route::get('/me/telegram', fn () => Telegram::info((int) Auth::requireAuth()['id']));
Route::post('/me/telegram/link', function () {
    $u = Auth::requireAuth();
    if (!Telegram::info((int) $u['id'])['enabled']) ApiError::fail(503, 'err.not_configured', ['service' => 'telegram']);
    return Telegram::newLinkCode((int) $u['id']);
});
Route::delete('/me/telegram', function () {
    Db::run('DELETE FROM telegram_links WHERE user_id = ?', Auth::requireAuth()['id']);
    return ['ok' => true];
});
Route::patch('/me/telegram', function () {
    $u = Auth::requireAuth();
    Db::run('UPDATE users SET notify_telegram = ? WHERE id = ?', !empty(Ctx::body()['notify']) ? 1 : 0, $u['id']);
    return Telegram::info((int) $u['id']);
});

// ---------- Chat shablonlari ----------
Route::get('/me/templates', fn () => array_map(fn ($r) => ['id' => (int) $r['id'], 'text' => $r['text']], Db::all('SELECT id, text FROM message_templates WHERE user_id = ? ORDER BY id', Auth::requireAuth()['id'])));
Route::post('/me/templates', function () {
    $u = Auth::requireAuth();
    $v = Http::validate(Ctx::body(), ['text' => ['type' => 'string', 'min' => 2, 'max' => 1000, 'required' => true]]);
    if ((int) Db::val('SELECT COUNT(*) FROM message_templates WHERE user_id = ?', $u['id']) >= 30) ApiError::fail(429, 'err.too_many');
    $id = Db::insert('message_templates', ['user_id' => $u['id'], 'text' => $v['text']]);
    return response()->json(['id' => $id, 'text' => $v['text']], 201);
});
Route::delete('/me/templates/{id}', function ($id) {
    Db::run('DELETE FROM message_templates WHERE id = ? AND user_id = ?', (int) $id, Auth::requireAuth()['id']);
    return ['ok' => true];
});

// ---------- Ommaviy yuklash: shablonlar ----------
Route::get('/my/listings/import/template', function () {
    Auth::requireAuth();
    $q = Ctx::query();
    if (($q['format'] ?? '') === 'csv') {
        $sample = ['sale', 'parts', 'filters', 'Фильтр топливный JCB 32/925869', 'Оригинальный топливный фильтр JCB. Заводская упаковка, отгрузка в день оплаты.', '350000', 'UZS', 'total', 'new', 'JCB', '', '', '', '', '32/925869', 'JCB', '15', '12', 'JCB 3CX;JCB 4CX', 'tashkent', 'Ташкент', '', ''];
        $esc = fn ($s) => preg_match('/[",;\n]/', $s) ? '"' . str_replace('"', '""', $s) . '"' : $s;
        return HemuTools::download("\u{FEFF}" . implode(',', Import::COLS) . "\n" . implode(',', array_map($esc, $sample)) . "\n", 'text/csv; charset=utf-8', 'hemu-import.csv');
    }
    $lang = HemuTools::tplLang(Ctx::$lang);
    $T = HemuTools::TPL_TEXT[$lang];
    if (($q['format'] ?? '') === 'docx') {
        $W = HemuTools::DOCX_TPL[$lang];
        $cols = ['title', 'price', 'currency', 'part_number', 'stock_qty', 'brand', 'model', 'year', 'condition', 'compatibility', 'description', 'photos'];
        $rows = [
            ["{$T['sample']}: {$W['s1']}", '350 000', 'UZS', '32/925869', '15', 'JCB', '', '', $W['new'], 'JCB 3CX; JCB 4CX', $W['d1'], ''],
            ["{$T['sample']}: {$W['s2']}", '950 000 000', 'UZS', '', '', 'JCB', 'JS220', '2019', $W['used'], '', $W['d2'], ''],
        ];
        for ($i = 0; $i < 8; $i++) $rows[] = array_fill(0, count($cols), '');
        return HemuTools::download(Office::writeDocx(['title' => $W['title'], 'notes' => $W['notes'], 'header' => array_map(fn ($k) => $W['cols'][$k], $cols), 'rows' => $rows, 'sampleRows' => [0, 1]]), 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'hemu-import.docx');
    }
    $nm = fn ($names) => $names[$lang] ?? $names['ru'] ?? $names['en'] ?? (array_values($names)[0] ?? '');
    $IC = Import::importCols();
    $row = fn ($o) => array_map(fn ($k) => $o[$k] ?? '', $IC);
    $samples = [
        $row(['deal_type' => 'sale', 'category' => 'special', 'subcategory' => 'excavators', 'title' => "{$T['sample']}: JCB JS220 ekskavator, 2019", 'price' => 950000000, 'currency' => 'UZS', 'condition' => 'used', 'brand' => 'JCB', 'model' => 'JS220', 'year' => 2019, 'hours' => 7800, 'power_hp' => 173, 'negotiable' => 'ha', 'leasing' => "yo'q", 'country' => 'UZ', 'region' => 'tashkent-city', 'city' => 'Toshkent']),
        $row(['deal_type' => 'sale', 'category' => 'parts', 'subcategory' => 'filters', 'title' => "{$T['sample']}: JCB 32/925869 yoqilg'i filtri", 'price' => 350000, 'currency' => 'UZS', 'price_unit' => 'piece', 'condition' => 'new', 'brand' => 'JCB', 'part_number' => '32/925869', 'manufacturer' => 'JCB', 'stock_qty' => 15, 'warranty_months' => 12, 'compatibility' => 'JCB 3CX; JCB 4CX', 'country' => 'UZ', 'region' => 'tashkent-city', 'city' => 'Toshkent']),
    ];
    $pick = fn ($uz, $ru, $en) => $lang === 'uz' ? $uz : ($lang === 'ru' ? $ru : $en);
    $enum = [['deal_type', 'sale', $pick('Sotish', 'Продажа', 'Sale')], ['deal_type', 'rent', $pick('Ijara', 'Аренда', 'Rent')], ['condition', 'new', $pick('Yangi', 'Новое', 'New')], ['condition', 'used', $pick('Ishlatilgan', 'Б/у', 'Used')]];
    foreach (Geo::currencyCodes() as $c) $enum[] = ['currency', $c, ''];
    foreach (['total', 'hour', 'day', 'shift', 'ton', 'm3', 'piece', 'bag', 'load'] as $u) $enum[] = ['price_unit', $u, ''];
    foreach (Geo::regions()['UZ'] ?? [] as $g) $enum[] = ['region (UZ)', $g['code'], $nm($g['names'])];
    $catRows = [['category', $T['cat'], 'subcategory', $T['sub']]];
    foreach (Categories::load()['roots'] as $c) foreach ($c['children'] as $s) $catRows[] = [$c['slug'], $nm($c['names']), $s['slug'], $nm($s['names'])];
    $buf = Office::writeXlsx([
        ['name' => $T['sheet'], 'header' => true, 'sampleRows' => [1, 2], 'rows' => array_merge([array_map(fn ($k) => "$k | " . (Import::COL_LABELS[$lang][$k] ?? $k), $IC)], $samples), 'widths' => array_map(fn ($k) => $k === 'title' || $k === 'description' ? 44 : ($k === 'compatibility' ? 30 : 20), $IC)],
        ['name' => $T['cats'], 'header' => true, 'rows' => $catRows, 'widths' => [18, 34, 24, 40]],
        ['name' => $T['vals'], 'header' => true, 'rows' => array_merge([[$T['field'], $T['value'], $T['meaning']]], $enum), 'widths' => [18, 22, 34]],
    ]);
    return HemuTools::download($buf, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'hemu-import.xlsx');
});

// ---------- Ommaviy yuklash: Excel (.xlsx), Word (.docx), CSV — bir nechta fayl birdaniga ----------
Route::post('/my/listings/import', function () {
    $u = Auth::requireAuth();
    Auth::rateLimit('import', 60000, 10, (string) $u['id']);
    $req = Ctx::$req;
    $list = [];
    foreach (['file', 'files'] as $field) {
        $raw = $req->file($field);
        if ($raw === null) continue;
        foreach (is_array($raw) ? $raw : [$raw] as $f) $list[] = $f;
    }
    $list = array_slice($list, 0, Import::MAX_FILES);
    if (!$list) ApiError::fail(422, 'err.validation', ['file' => 'required']);
    $files = [];
    foreach ($list as $f) {
        if (!$f->isValid() || $f->getSize() > 10 * 1024 * 1024) continue;
        // Fon ishi so'rovdan keyin ham ishlaydi — fayl vaqtinchalik joyga ko'chiriladi
        $p = tempnam(sys_get_temp_dir(), 'hemu-imp-');
        copy($f->getRealPath(), $p);
        $files[] = ['name' => $f->getClientOriginalName(), 'path' => $p];
    }
    $b = $req->request->all();
    $kind = in_array($b['kind'] ?? '', ['parts', 'special', 'trucks', 'construction'], true) ? $b['kind'] : '';
    $publish = in_array($b['publish'] ?? '', ['1', 'true'], true);
    if (Import::activeJob((int) $u['id'])) { foreach ($files as $f) @unlink($f['path']); ApiError::fail(429, 'err.too_many'); }
    $job = ['id' => bin2hex(random_bytes(8)), 'user_id' => (int) $u['id'], 'started' => Util::ms(), 'done' => false, 'total' => 0, 'processed' => 0, 'created' => 0, 'files' => [], 'results' => []];
    Import::saveJob($job);
    $opts = ['kind' => $kind, 'publish' => $publish, 'token' => Auth::tokenFrom(), 'lang' => Ctx::$lang, 'city' => $u['city'] ?? ''];
    if ((Ctx::query()['async'] ?? '') === '1') {
        // Javob darhol qaytadi, ish keyin shu jarayonda davom etadi (php-fpm: fastcgi_finish_request)
        app()->terminating(function () use ($job, $files, $opts) { Import::run($job, $files, $opts); });
        return response()->json(Import::jobView($job), 202);
    }
    Import::run($job, $files, $opts);
    if (!$job['total'] && count($job['files']) === 1 && !empty($job['files'][0]['error'])) {
        ApiError::fail(422, $job['files'][0]['error'] === 'empty' ? 'err.validation' : 'err.file_type', ['file' => $job['files'][0]['error']]);
    }
    return Import::jobView($job);
});
Route::get('/my/listings/import/jobs/{id}', function ($id) {
    $u = Auth::requireAuth();
    $j = Import::getJob((string) $id);
    if (!$j || (int) $j['user_id'] !== (int) $u['id']) ApiError::notFound();
    return Import::jobView($j);
});

// ---------- Diler fidi ----------
Route::get('/my/feed', fn () => HemuTools::feedView(Db::get('SELECT * FROM listing_feeds WHERE user_id = ?', Auth::requireAuth()['id'])));
Route::put('/my/feed', function () {
    $u = Auth::requireAuth();
    $v = Http::validate(Ctx::body(), ['url' => ['type' => 'string', 'min' => 10, 'max' => 1000, 'required' => true], 'active' => ['type' => 'bool']]);
    try { Feeds::assertPublic(Feeds::normalizeUrl($v['url'])); } catch (\RuntimeException $e) { ApiError::fail(422, 'err.validation', ['url' => $e->getMessage()]); }
    $cur = Db::get('SELECT * FROM listing_feeds WHERE user_id = ?', $u['id']);
    $url = trim($v['url']);
    $active = ($v['active'] ?? null) === false ? 0 : 1;
    if ($cur) Db::run('UPDATE listing_feeds SET url = ?, active = ?, last_run_at = ? WHERE id = ?', $url, $active, $cur['url'] === $url ? $cur['last_run_at'] : null, $cur['id']);
    else Db::insert('listing_feeds', ['user_id' => $u['id'], 'url' => $url, 'active' => $active]);
    return HemuTools::feedView(Db::get('SELECT * FROM listing_feeds WHERE user_id = ?', $u['id']));
});
Route::post('/my/feed/run', function () {
    $u = Auth::requireAuth();
    Auth::rateLimit('feed', 10 * 60000, 1, (string) $u['id']);
    $f = Db::get('SELECT * FROM listing_feeds WHERE user_id = ?', $u['id']);
    if (!$f) ApiError::notFound();
    return HemuTools::feedView(Feeds::syncFeed((int) $f['id']));
});
Route::delete('/my/feed', function () {
    $u = Auth::requireAuth();
    $f = Db::get('SELECT id FROM listing_feeds WHERE user_id = ?', $u['id']);
    if ($f) {
        Db::run('UPDATE listings SET feed_id = NULL WHERE feed_id = ?', $f['id']);
        Db::run('DELETE FROM listing_feeds WHERE id = ?', $f['id']);
    }
    return ['ok' => true];
});

// ---------- Kengaytirilgan statistika ----------
Route::get('/seller/analytics', function () {
    $me = (int) Auth::requireAuth()['id'];
    $days = min(365, max(7, (int) (Ctx::query()['days'] ?? 0) ?: 30));
    $day = Util::today("-$days days");
    $at = Util::now("-$days days");
    $s = Db::get('SELECT COALESCE(SUM(s.views), 0) AS views, COALESCE(SUM(s.phone_reveals), 0) AS phones, COALESCE(SUM(s.favorites), 0) AS favs FROM listing_stats s JOIN listings l ON l.id = s.listing_id WHERE l.user_id = ? AND s.day > ?', $me, $day);
    $n = fn ($t) => (int) Db::val("SELECT COUNT(*) FROM $t WHERE seller_id = ? AND created_at > ?", $me, $at);
    $funnel = array_map(fn ($x) => ['key' => $x[0], 'value' => (int) $x[1]], [
        ['views', $s['views']], ['phone_reveals', $s['phones']], ['favorites', $s['favs']],
        ['conversations', $n('conversations')], ['leads', $n('leads')], ['orders', $n('orders')], ['bookings', $n('bookings')],
    ]);
    $sources = array_map(fn ($x) => ['source' => $x['source'], 'n' => (int) $x['n']], Db::all('SELECT v.source, SUM(v.n) AS n FROM listing_view_sources v JOIN listings l ON l.id = v.listing_id WHERE l.user_id = ? AND v.day > ? GROUP BY v.source ORDER BY n DESC', $me, $day));
    $top = array_map(function ($x) {
        $v = (int) $x['views']; $p = (int) $x['phones']; $c = (int) $x['chats'];
        return ['id' => (int) $x['id'], 'title' => $x['title'], 'views' => $v, 'phones' => $p, 'chats' => $c, 'conversion' => $v ? round(($p + $c) / $v * 1000) / 10 : 0];
    }, Db::all(
        "SELECT l.id, MIN(l.title) AS title, COALESCE(SUM(s.views), 0) AS views, COALESCE(SUM(s.phone_reveals), 0) AS phones,
           (SELECT COUNT(*) FROM conversations c WHERE c.listing_id = l.id AND c.created_at > ?) AS chats
         FROM listings l LEFT JOIN listing_stats s ON s.listing_id = l.id AND s.day > ?
         WHERE l.user_id = ? AND l.status = 'active' GROUP BY l.id ORDER BY views DESC, l.id LIMIT 10",
        $at, $day, $me,
    ));
    $daily = array_map(fn ($x) => ['day' => $x['day'], 'views' => (int) $x['views'], 'phones' => (int) $x['phones']], Db::all('SELECT s.day, SUM(s.views) AS views, SUM(s.phone_reveals) AS phones FROM listing_stats s JOIN listings l ON l.id = s.listing_id WHERE l.user_id = ? AND s.day > ? GROUP BY s.day ORDER BY s.day', $me, $day));
    return ['days' => $days, 'funnel' => $funnel, 'sources' => $sources, 'top' => $top, 'daily' => $daily];
});
