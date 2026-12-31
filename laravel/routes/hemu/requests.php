<?php

// src/routes/requests.js — xaridor so'rovlari, takliflar, ustalar uchun buyurtmalar
use App\Hemu\{ApiError, Auth, Categories, Ctx, Db, Geo, Http, I18n, Money, Notify, People, Upload, Util};
use Illuminate\Support\Facades\Route;

final class HemuRequests
{
    const SKILL_WORDS = [
        'hydraulics' => ['gidrav', 'nasos', 'silindr', 'silindir', 'raspredel', 'taksimla', 'shlang', 'rukav'],
        'engine' => ['dvigat', 'motor', 'porshen', 'turbin', 'forsunk', 'tnvd', 'kapital'],
        'electrics' => ['elektr', 'starter', 'generator', 'akkumul', 'provod', 'simlar'],
        'transmission' => ['korobk', 'kpp', 'transmis', 'stsepl', 'mufta', 'reduktor', 'most'],
        'undercarriage' => ['gusenit', 'katok', 'yurish', 'hodov', 'lenivet', 'zvezdoch'],
        'welding' => ['payvand', 'svark', 'kovsh', 'treshin', 'yoriq'],
        'diagnostics' => ['diagnost', 'oshibk', 'hato kod', 'skaner', 'kompyuter', 'chek engine'],
        'ac' => ['kondits', 'konditsioner', 'kondisioner', 'freon', 'pech'],
        'tires' => ['shina', 'balon', 'gildirak', 'kolesa', 'kolyos', 'vulkan'],
    ];

    public static function rules(): array
    {
        return [
            'want' => ['type' => 'enum', 'values' => ['equipment', 'part', 'service'], 'required' => true],
            'deal_type' => ['type' => 'enum', 'values' => ['sale', 'rent', 'service']],
            'category' => ['type' => 'string', 'required' => true],
            'subcategory' => ['type' => 'string', 'required' => true],
            'title' => ['type' => 'string', 'min' => 5, 'max' => 120, 'required' => true],
            'description' => ['type' => 'string', 'min' => 10, 'max' => 3000, 'required' => true],
            'condition' => ['type' => 'enum', 'values' => ['new', 'used', 'any']],
            'quantity' => ['type' => 'string', 'max' => 60],
            'budget_min' => ['type' => 'number', 'min' => 0],
            'budget_max' => ['type' => 'number', 'min' => 0],
            'currency' => ['type' => 'enum', 'values' => Geo::currencyCodes()],
            'country' => ['type' => 'enum', 'values' => array_keys(Geo::country())],
            'region' => ['type' => 'string', 'max' => 40],
            'city' => ['type' => 'string', 'max' => 80],
            'needed_by' => ['type' => 'string', 'max' => 40],
            'contact_name' => ['type' => 'string', 'max' => 80],
            'contact_phone' => ['type' => 'string', 'max' => 30],
            'contact_email' => ['type' => 'string', 'max' => 120, 'pattern' => '/^[^\s@]+@[^\s@]+\.[^\s@]+$/u'],
            'company_name' => ['type' => 'string', 'max' => 120],
            'needs_delivery' => ['type' => 'bool'],
            'accept_messages' => ['type' => 'bool'],
        ];
    }

    public static function view(array $x, bool $withOffers = false): array
    {
        $lang = Ctx::$lang;
        $fmt = fn ($n) => $n === null ? null : Money::formatAmount(Util::num($n), ($x['currency'] ?: null) ?? 'USD', $lang);
        $isOwner = Ctx::uid() === (int) $x['user_id'];
        $v = [
            'id' => (int) $x['id'], 'want' => $x['want'], 'deal_type' => $x['deal_type'],
            'category' => Categories::brief(Categories::byId($x['category_id']), $lang), 'subcategory' => Categories::brief(Categories::byId($x['subcategory_id']), $lang),
            'title' => $x['title'], 'description' => $x['description'], 'condition' => $x['condition'], 'quantity' => $x['quantity'],
            'budget' => ['min' => Util::num($x['budget_min']), 'max' => Util::num($x['budget_max']), 'currency' => $x['currency'], 'formatted' => implode(' — ', array_filter([$fmt($x['budget_min']), $fmt($x['budget_max'])])) ?: null],
            'location' => ['country' => $x['country'], 'country_name' => Geo::countryName($x['country'], $lang), 'region' => $x['region'], 'region_name' => Geo::regionName($x['country'], $x['region'], $lang), 'city' => $x['city']],
            'needed_by' => $x['needed_by'], 'needs_delivery' => (bool) $x['needs_delivery'],
            'attachment' => $x['attachment'] ? "/api/v1/files/{$x['attachment']}" : null,
            'status' => $x['status'],
            'offers_count' => (int) Db::val('SELECT COUNT(*) FROM request_offers WHERE request_id = ?', $x['id']),
            'is_owner' => $isOwner, 'created_at' => $x['created_at'],
        ];
        if (Ctx::$user && !$isOwner) {
            $mo = Db::get('SELECT id, price, currency, message, status FROM request_offers WHERE request_id = ? AND seller_id = ?', $x['id'], Ctx::uid());
            if ($mo) $mo['price'] = Util::num($mo['price']);
            $v['my_offer'] = $mo;
        }
        if ($withOffers && $isOwner) {
            $v['contact'] = ['name' => $x['contact_name'], 'phone' => $x['contact_phone'], 'email' => $x['contact_email'], 'company' => $x['company_name']];
            $edit = $x;
            foreach (['budget_min', 'budget_max'] as $k) $edit[$k] = Util::num($edit[$k]);
            $v['edit'] = array_merge($edit, ['category' => Categories::byId($x['category_id'])['slug'] ?? null, 'subcategory' => Categories::byId($x['subcategory_id'])['slug'] ?? null]);
            $v['offers'] = array_map(function ($o) use ($lang) {
                $u = Db::get('SELECT name FROM users WHERE id = ?', $o['seller_id']);
                $c = Db::get('SELECT id, name, verification, rating_avg, rating_count FROM companies WHERE owner_id = ?', $o['seller_id']);
                return [
                    'id' => (int) $o['id'],
                    'seller' => ['user_id' => (int) $o['seller_id'], 'name' => ($c['name'] ?? null) ?: ($u['name'] ?? null), 'company_id' => $c ? (int) $c['id'] : null, 'verified' => ($c['verification'] ?? null) === 'verified',
                        'rating' => $c ? Util::num(Money::jsRound($c['rating_avg'] * 10) / 10) : 0, 'reviews_count' => $c ? (int) $c['rating_count'] : 0],
                    'listing_id' => $o['listing_id'], 'price' => Util::num($o['price']), 'currency' => $o['currency'],
                    'price_formatted' => $o['price'] !== null ? Money::formatAmount(Util::num($o['price']), $o['currency'], $lang) : null,
                    'message' => $o['message'], 'status' => $o['status'], 'created_at' => $o['created_at'],
                ];
            }, Db::all('SELECT * FROM request_offers WHERE request_id = ? ORDER BY id DESC', $x['id']));
        }
        return $v;
    }

    public static function prepare(array $body, ?array $ex): array
    {
        $v = Http::validate($body, self::rules(), (bool) $ex);
        $cat = Categories::find($v['category'] ?? ($ex['category_id'] ?? null));
        if (!$cat || $cat['parent_id']) ApiError::fail(422, 'err.validation', ['category' => 'invalid']);
        $sub = Categories::find($v['subcategory'] ?? ($ex['subcategory_id'] ?? null));
        if (!$sub || (int) $sub['parent_id'] !== (int) $cat['id']) ApiError::fail(422, 'err.validation', ['subcategory' => 'invalid']);
        unset($v['category'], $v['subcategory']);
        $v['category_id'] = (int) $cat['id'];
        $v['subcategory_id'] = (int) $sub['id'];
        $v['country'] = ($v['country'] ?? null) ?: (($ex['country'] ?? null) ?: Ctx::$user['country']);
        if (!empty($v['region']) && !Geo::isValidRegion($v['country'], $v['region'])) ApiError::fail(422, 'err.validation', ['region' => 'invalid']);
        if (empty($v['currency']) && !$ex) $v['currency'] = Geo::country($v['country'])['currency'];
        if (!empty($v['budget_min']) && !empty($v['budget_max']) && $v['budget_min'] > $v['budget_max']) ApiError::fail(422, 'err.validation', ['budget_max' => 'min']);
        if (!empty($v['contact_phone'])) {
            $p = Geo::normalizePhone($v['contact_phone'], $v['country']);
            if (!$p) ApiError::fail(422, 'err.invalid_phone');
            $v['contact_phone'] = $p['e164'];
        }
        return $v;
    }

    public static function skillHits(string $text, array $skills): array
    {
        $s = I18n::normalizeSearch($text);
        return array_values(array_filter($skills, function ($k) use ($s) {
            foreach (self::SKILL_WORDS[$k] ?? [] as $w) if (str_contains($s, I18n::normalizeSearch($w))) return true;
            return false;
        }));
    }

    public static function open(int $id, int $userId): int
    {
        Db::run("UPDATE requests SET status = 'open', expires_at = ? WHERE id = ?", Util::now('+30 days'), $id);
        $x = Db::get('SELECT * FROM requests WHERE id = ?', $id);
        $sub = $x['subcategory_id'] ?? -1;
        $sellers = Db::all("SELECT user_id FROM listings
            WHERE status = 'active' AND country = ? AND user_id != ? AND (subcategory_id = ? OR category_id = ?)
            GROUP BY user_id
            ORDER BY MAX(CASE WHEN subcategory_id = ? THEN 1 ELSE 0 END) DESC, MAX(CASE WHEN region = ? THEN 1 ELSE 0 END) DESC, MAX(bumped_at) DESC, user_id ASC
            LIMIT 200", $x['country'], $userId, $sub, $x['category_id'], $sub, $x['region'] ?? '');
        if ($x['want'] === 'part') {
            $words = array_slice(array_values(array_unique(array_filter(explode(' ', I18n::normalizeSearch("{$x['title']} {$x['description']}")), fn ($w) => mb_strlen($w) >= 3 && !in_array($w, ['qism', 'artikul', 'tehnika', 'izoh', 'soni'], true)))), 0, 8);
            if ($words) {
                $seen = array_flip(array_column($sellers, 'user_id'));
                $exact = Db::all("SELECT user_id, COUNT(*) AS hits FROM listings WHERE status = 'active' AND kind = 'part' AND country = ? AND user_id != ? AND (" . implode(' OR ', array_fill(0, count($words), 'search_text LIKE ?')) . ')
                    GROUP BY user_id ORDER BY hits DESC, user_id ASC LIMIT 100', $x['country'], $userId, array_map(fn ($w) => "%$w%", $words));
                foreach ($exact as $e) if (!isset($seen[$e['user_id']])) { array_unshift($sellers, ['user_id' => $e['user_id']]); $seen[$e['user_id']] = true; }
            }
        }
        foreach ($sellers as $s) Notify::notify((int) $s['user_id'], 'request_match', ['title' => $x['title'], 'request_id' => (int) $x['id']], "/requests/{$x['id']}");
        $mech = [];
        if ($x['want'] === 'service') {
            $sent = array_flip(array_column($sellers, 'user_id'));
            $mech = array_values(array_filter(People::specialistsToNotify('mechanic', $x['country'], $x['region'], $userId), fn ($id) => !isset($sent[$id])));
            $city = ($x['city'] ?: null) ?? ($x['region'] ? Geo::regionName($x['country'], $x['region'], 'uz') : '');
            foreach ($mech as $uid) Notify::notify($uid, 'request_repair', ['title' => $x['title'], 'city_txt' => $city ? " · $city" : '', 'request_id' => (int) $x['id']], "/requests/{$x['id']}");
        }
        return count($sellers) + count($mech);
    }

    public static function load($id): array
    {
        $x = Db::get('SELECT * FROM requests WHERE id = ?', (int) $id);
        if (!$x) ApiError::notFound();
        return $x;
    }
}

Route::get('/requests', function () {
    $q = Ctx::query();
    $pg = Http::paging($q, 20);
    $where = ["status = 'open'"];
    $p = [];
    $cat = Categories::find($q['category'] ?? null);
    if ($cat) { $where[] = $cat['parent_id'] ? 'subcategory_id = ?' : 'category_id = ?'; $p[] = $cat['id']; }
    if (!empty($q['country'])) { $where[] = 'country = ?'; $p[] = strtoupper((string) $q['country']); }
    if (in_array($q['want'] ?? null, ['equipment', 'part', 'service'], true)) { $where[] = 'want = ?'; $p[] = $q['want']; }
    $s = mb_substr(mb_strtolower(trim((string) ($q['q'] ?? ''))), 0, 80);
    if ($s !== '') { $where[] = "(LOWER(title) LIKE ? OR LOWER(description) LIKE ? OR LOWER(COALESCE(city, '')) LIKE ?)"; array_push($p, "%$s%", "%$s%", "%$s%"); }
    if (($q['mine_categories'] ?? null) === '1' && Ctx::$user) { $where[] = "subcategory_id IN (SELECT DISTINCT subcategory_id FROM listings WHERE user_id = ? AND status = 'active')"; $p[] = Ctx::uid(); }
    $sql = implode(' AND ', $where);
    $total = (int) Db::val("SELECT COUNT(*) FROM requests WHERE $sql", $p);
    $rows = Db::all("SELECT * FROM requests WHERE $sql ORDER BY id DESC LIMIT ? OFFSET ?", $p, $pg['perPage'], $pg['offset']);
    return Http::pageResult(array_map(fn ($x) => HemuRequests::view($x), $rows), $total, $pg);
});

Route::get('/me/work', function () {
    $u = Auth::requireAuth();
    $q = Ctx::query();
    $spec = Db::get('SELECT * FROM specialists WHERE user_id = ?', $u['id']);
    $kind = $spec['kind'] ?? (($q['kind'] ?? null) === 'driver' ? 'driver' : 'mechanic');
    $country = ($spec['country'] ?? null) ?: ($u['country'] ?: 'UZ');
    $region = ($spec['region'] ?? null) ?: null;
    $scope = ($q['scope'] ?? null) === 'all' || !$region ? 'all' : 'near';
    $period = in_array($q['period'] ?? null, ['today', 'week'], true) ? $q['period'] : 'all';
    $skills = Http::parseJson($spec['skills'] ?? null, []) ?: [];
    $table = $kind === 'driver' ? 'jobs' : 'requests';
    $base = ["status = 'open'", 'country = ?', 'user_id != ?'];
    $bp = [$country, $u['id']];
    if ($table === 'requests') $base[] = "want = 'service'";
    $count = fn ($extra = [], $ps = []) => (int) Db::val("SELECT COUNT(*) FROM $table WHERE " . implode(' AND ', array_merge($base, $extra)), $bp, $ps);
    $nearW = $region ? ['(region = ? OR region IS NULL)'] : [];
    $nearP = $region ? [$region] : [];
    $todayW = ['created_at > ?'];
    $todayP = [Util::now('-1 day')];
    $weekW = ['created_at > ?'];
    $weekP = [Util::now('-7 days')];
    $my = $table === 'requests'
        ? Db::get("SELECT COUNT(*) AS n, COALESCE(SUM(CASE WHEN o.status = 'accepted' THEN 1 ELSE 0 END), 0) AS acc FROM request_offers o JOIN requests x ON x.id = o.request_id WHERE o.seller_id = ? AND x.want = 'service'", $u['id'])
        : ['n' => 0, 'acc' => 0];
    $stats = [
        'today' => $count($todayW, $todayP),
        'today_near' => $region ? $count(array_merge($todayW, $nearW), array_merge($todayP, $nearP)) : null,
        'week' => $count($weekW, $weekP),
        'open' => $count(),
        'open_near' => $region ? $count($nearW, $nearP) : null,
        'my_offers' => (int) $my['n'], 'accepted' => (int) $my['acc'],
    ];
    $where = $base;
    $ps = $bp;
    if ($scope === 'near') { $where = array_merge($where, $nearW); $ps = array_merge($ps, $nearP); }
    if ($period === 'today') { $where = array_merge($where, $todayW); $ps = array_merge($ps, $todayP); }
    if ($period === 'week') { $where = array_merge($where, $weekW); $ps = array_merge($ps, $weekP); }
    $pg = Http::paging($q, 20);
    $w = implode(' AND ', $where);
    $total = (int) Db::val("SELECT COUNT(*) FROM $table WHERE $w", $ps);
    $rows = Db::all("SELECT * FROM $table WHERE $w ORDER BY (CASE WHEN region = ? THEN 1 ELSE 0 END) DESC, id DESC LIMIT ? OFFSET ?", $ps, $region ?: '', $pg['perPage'], $pg['offset']);
    $items = array_map(function ($x) use ($table, $skills, $region) {
        $v = $table === 'jobs' ? HemuPeople::jobView($x) : HemuRequests::view($x);
        $hits = $table === 'jobs' ? array_values(array_filter(Http::parseJson($x['requirements'], []) ?: [], fn ($k) => in_array($k, $skills, true))) : HemuRequests::skillHits("{$x['title']} {$x['description']}", $skills);
        return $v + ['near' => (bool) ($region && $x['region'] === $region), 'is_new' => Util::parseMs(str_replace(' ', 'T', (string) $x['created_at']) . 'Z') > Util::ms() - 86400000, 'match' => $hits];
    }, $rows);
    return [
        'kind' => $kind, 'has_profile' => (bool) $spec, 'available' => $spec ? (bool) $spec['available'] : null,
        'region_name' => $region ? Geo::regionName($country, $region, Ctx::$lang) : null,
        'scope' => $scope, 'period' => $period, 'stats' => $stats,
    ] + Http::pageResult($items, $total, $pg);
});

Route::get('/my/requests', function () {
    $u = Auth::requireAuth();
    return array_map(fn ($x) => HemuRequests::view($x), Db::all('SELECT * FROM requests WHERE user_id = ? ORDER BY id DESC', $u['id']));
});

Route::post('/requests', function () {
    $u = Auth::requireAuth();
    Auth::rateLimit('req', 3600000, 20, (string) $u['id']);
    $b = Ctx::body();
    $v = HemuRequests::prepare($b, null);
    $draft = ($b['draft'] ?? null) === true;
    $id = Db::insert('requests', $v + [
        'user_id' => $u['id'], 'contact_name' => ($v['contact_name'] ?? null) ?: $u['name'], 'contact_phone' => ($v['contact_phone'] ?? null) ?: $u['phone'],
        'contact_email' => ($v['contact_email'] ?? null) ?: $u['email'], 'status' => $draft ? 'draft' : 'open',
    ]);
    $n = $draft ? 0 : HemuRequests::open($id, (int) $u['id']);
    return response()->json(HemuRequests::view(HemuRequests::load($id), true) + ['notified_sellers' => $n], 201);
});

Route::post('/parts/find', function () {
    $u = Auth::requireAuth();
    Auth::rateLimit('partfind', 3600000, 10, (string) $u['id']);
    $v = Http::validate(Ctx::body(), [
        'name' => ['type' => 'string', 'min' => 3, 'max' => 100, 'required' => true],
        'part_number' => ['type' => 'string', 'max' => 60], 'machine' => ['type' => 'string', 'max' => 80], 'quantity' => ['type' => 'string', 'max' => 40],
        'note' => ['type' => 'string', 'max' => 1000], 'condition' => ['type' => 'enum', 'values' => ['new', 'used', 'any']],
        'region' => ['type' => 'string', 'max' => 40], 'city' => ['type' => 'string', 'max' => 80], 'contact_phone' => ['type' => 'string', 'max' => 30],
    ]);
    $root = Categories::find('parts');
    $sub = People::guessChild(implode(' ', array_filter([$v['name'], $v['machine'] ?? null, $v['note'] ?? null])), $root['children']) ?? Categories::find('parts-special') ?? $root['children'][0];
    $title = implode(' ', array_filter([$v['name'], $v['part_number'] ?? null]));
    if (!empty($v['machine'])) $title .= " — {$v['machine']}";
    if (mb_strlen($title) < 5) $title = "$title (zapchast)";
    $desc = implode("\n", array_filter(["Qism: {$v['name']}", !empty($v['part_number']) ? "Artikul: {$v['part_number']}" : null, !empty($v['machine']) ? "Texnika: {$v['machine']}" : null,
        !empty($v['quantity']) ? "Soni: {$v['quantity']}" : null, !empty($v['note']) ? "Izoh: {$v['note']}" : null]));
    $desc = $desc . str_repeat('.', max(0, 10 - mb_strlen($desc)));
    $p = HemuRequests::prepare(array_filter(['want' => 'part', 'category' => $root['slug'], 'subcategory' => $sub['slug'], 'title' => mb_substr($title, 0, 120), 'description' => $desc,
        'condition' => ($v['condition'] ?? null) ?: 'any', 'quantity' => $v['quantity'] ?? null, 'region' => $v['region'] ?? null, 'city' => $v['city'] ?? null,
        'contact_phone' => $v['contact_phone'] ?? null, 'accept_messages' => true], fn ($x) => $x !== null), null);
    $id = Db::insert('requests', $p + ['user_id' => $u['id'], 'contact_name' => $u['name'], 'contact_phone' => ($p['contact_phone'] ?? null) ?: $u['phone'], 'contact_email' => $u['email'], 'status' => 'draft']);
    $n = HemuRequests::open($id, (int) $u['id']);
    return response()->json(HemuRequests::view(HemuRequests::load($id), true) + ['notified_sellers' => $n], 201);
});

Route::post('/requests/{id}/publish', function ($id) {
    $u = Auth::requireAuth();
    $x = HemuRequests::load($id);
    if ((int) $x['user_id'] !== (int) $u['id']) ApiError::forbidden();
    if ($x['status'] === 'open') ApiError::fail(409, 'err.invalid_status');
    $n = HemuRequests::open((int) $x['id'], (int) $u['id']);
    return HemuRequests::view(HemuRequests::load($x['id']), true) + ['notified_sellers' => $n];
})->where('id', '[0-9]+');

Route::post('/requests/{id}/attachment', function ($id) {
    $u = Auth::requireAuth();
    $x = Db::get('SELECT * FROM requests WHERE id = ?', (int) $id);
    if (!$x) ApiError::notFound();
    if ((int) $x['user_id'] !== (int) $u['id']) ApiError::forbidden();
    $f = Upload::take('file', 'docs', Upload::DOCS, 1)[0] ?? null;
    if (!$f) ApiError::fail(422, 'err.file_type');
    Upload::remove($x['attachment']);
    Db::run('UPDATE requests SET attachment = ? WHERE id = ?', "docs/{$f['filename']}", $x['id']);
    return HemuRequests::view(HemuRequests::load($x['id']), true);
})->where('id', '[0-9]+');

Route::get('/requests/{id}', function ($id) {
    $x = Db::get('SELECT * FROM requests WHERE id = ?', (int) $id);
    if (!$x || ($x['status'] !== 'open' && Ctx::uid() !== (int) $x['user_id'])) ApiError::notFound();
    return HemuRequests::view($x, true);
})->where('id', '[0-9]+');

Route::patch('/requests/{id}', function ($id) {
    $u = Auth::requireAuth();
    $x = HemuRequests::load($id);
    if ((int) $x['user_id'] !== (int) $u['id']) ApiError::forbidden();
    Db::update('requests', $x['id'], HemuRequests::prepare(Ctx::body(), $x));
    return HemuRequests::view(HemuRequests::load($x['id']), true);
})->where('id', '[0-9]+');

Route::post('/requests/{id}/close', function ($id) {
    $u = Auth::requireAuth();
    $x = HemuRequests::load($id);
    if ((int) $x['user_id'] !== (int) $u['id']) ApiError::forbidden();
    Db::run("UPDATE requests SET status = 'closed' WHERE id = ?", $x['id']);
    return ['ok' => true];
})->where('id', '[0-9]+');

Route::post('/requests/{id}/offers', function ($id) {
    $u = Auth::requireAuth();
    $x = Db::get('SELECT * FROM requests WHERE id = ?', (int) $id);
    if (!$x || $x['status'] !== 'open') ApiError::notFound();
    if ((int) $x['user_id'] === (int) $u['id']) ApiError::fail(409, 'err.own_listing');
    $v = Http::validate(Ctx::body(), [
        'message' => ['type' => 'string', 'min' => 5, 'max' => 2000, 'required' => true], 'price' => ['type' => 'number', 'min' => 0],
        'currency' => ['type' => 'enum', 'values' => Geo::currencyCodes()], 'listing_id' => ['type' => 'int'],
    ]);
    if (!empty($v['listing_id']) && !Db::get("SELECT 1 FROM listings WHERE id = ? AND user_id = ? AND status = 'active'", $v['listing_id'], $u['id'])) ApiError::fail(422, 'err.validation', ['listing_id' => 'invalid']);
    if (Db::get('SELECT 1 FROM request_offers WHERE request_id = ? AND seller_id = ?', $x['id'], $u['id'])) ApiError::fail(409, 'err.duplicate');
    $oid = Db::insert('request_offers', ['request_id' => $x['id'], 'seller_id' => $u['id'], 'listing_id' => $v['listing_id'] ?? null, 'price' => $v['price'] ?? null, 'currency' => ($v['currency'] ?? null) ?: $x['currency'], 'message' => $v['message']]);
    $c = Db::get('SELECT name FROM companies WHERE owner_id = ?', $u['id']);
    Notify::notify((int) $x['user_id'], 'offer', ['name' => ($c['name'] ?? null) ?: ($u['name'] ?: '—'), 'title' => $x['title'], 'request_id' => (int) $x['id'], 'offer_id' => $oid], "/requests/{$x['id']}");
    return response()->json(['id' => $oid, 'status' => 'pending'], 201);
})->where('id', '[0-9]+');

Route::post('/requests/{id}/offers/{offerId}/{action}', function ($id, $offerId, $action) {
    $u = Auth::requireAuth();
    if (!in_array($action, ['accept', 'reject'], true)) ApiError::notFound();
    $x = HemuRequests::load($id);
    if ((int) $x['user_id'] !== (int) $u['id']) ApiError::forbidden();
    $o = Db::get('SELECT * FROM request_offers WHERE id = ? AND request_id = ?', (int) $offerId, $x['id']);
    if (!$o) ApiError::notFound();
    $status = $action === 'accept' ? 'accepted' : 'rejected';
    Db::run('UPDATE request_offers SET status = ? WHERE id = ?', $status, $o['id']);
    return ['id' => (int) $o['id'], 'status' => $status];
})->where('id', '[0-9]+');
