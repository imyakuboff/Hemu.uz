<?php

// src/routes/seller.js + src/routes/business.js — kompaniya, servis xaritasi, sharhlar, sotuvchi kabineti, filiallar, xodimlar, obuna, do'kon
use App\Hemu\{ApiError, Auth, Categories, Company, Ctx, Data, Db, Files, Geo, Http, I18n, Images, Insights, Legal, Listings as L, Money, Notify, Store, Upload, Util};
use Illuminate\Support\Facades\Route;

final class HemuSeller
{
    public static function rules(): array
    {
        return [
            'name' => ['type' => 'string', 'min' => 2, 'max' => 120, 'required' => true],
            'tin' => ['type' => 'string', 'max' => 20, 'pattern' => '/^[0-9A-Za-z-]{5,20}$/'],
            'reg_number' => ['type' => 'string', 'max' => 30],
            'activity' => ['type' => 'string', 'max' => 120],
            'about' => ['type' => 'string', 'max' => 3000],
            'country' => ['type' => 'enum', 'values' => array_keys(Geo::country())],
            'region' => ['type' => 'string', 'max' => 40],
            'city' => ['type' => 'string', 'max' => 80],
            'address' => ['type' => 'string', 'max' => 200],
            'phone' => ['type' => 'string', 'max' => 30],
            'email' => ['type' => 'string', 'max' => 120, 'pattern' => '/^[^\s@]+@[^\s@]+\.[^\s@]+$/u'],
            'website' => ['type' => 'string', 'max' => 200],
            'work_hours' => ['type' => 'string', 'max' => 80],
            'legal_form' => ['type' => 'string', 'max' => 20],
        ];
    }

    public static function completeness(array $c, ?array $u): int
    {
        $cert = Db::get("SELECT 1 FROM company_documents WHERE company_id = ? AND doc_type = 'reg_cert'", $c['id']);
        $f = [$c['name'], $c['legal_form'], $c['tin'], $c['reg_number'] ?: $c['legal_form'], $c['bank_account'], $c['activity'] ?: $c['activities'], $c['about'], $c['city'], $c['address'], $c['phone'], $c['email'], $c['work_hours'], $c['logo'], $u['name'] ?? null, $u['email'] ?? null, $cert, $c['verification'] === 'verified' ? 1 : null];
        return (int) Money::jsRound(count(array_filter($f)) / count($f) * 100);
    }

    public static function missingDocs(array $c): array
    {
        $have = array_flip(array_column(Db::all('SELECT doc_type FROM company_documents WHERE company_id = ?', $c['id']), 'doc_type'));
        return array_values(array_filter(Data::get('legal')['required_docs'], fn ($d) => !isset($have[$d])));
    }

    public static function view(array $c, bool $full = false): array
    {
        $lang = Ctx::$lang;
        $u = Db::get('SELECT name, email FROM users WHERE id = ?', $c['owner_id']);
        $vt = L::verifiedType($c['owner_id'], $c);
        $v = [
            'id' => (int) $c['id'], 'name' => $c['name'], 'activity' => $c['activity'], 'about' => $c['about'], 'country' => $c['country'],
            'country_name' => Geo::countryName($c['country'], $lang), 'region' => $c['region'], 'region_name' => Geo::regionName($c['country'], $c['region'], $lang),
            'city' => $c['city'], 'address' => $c['address'], 'website' => $c['website'], 'work_hours' => $c['work_hours'],
            'short_url' => !empty($c['store_slug']) ? "/{$c['store_slug']}" : null, 'store_slug' => ($c['store_slug'] ?? null) ?: null,
            'logo' => Files::url($c['logo']), 'verified' => (bool) $vt, 'verified_type' => $vt,
            'rating' => Util::num(Money::jsRound($c['rating_avg'] * 10) / 10), 'reviews_count' => (int) $c['rating_count'], 'since' => substr($c['created_at'], 0, 4),
            'active_listings' => (int) Db::val("SELECT COUNT(*) FROM listings WHERE company_id = ? AND status = 'active'", $c['id']),
            'response_minutes' => L::responseMinutes($c['owner_id']),
        ];
        if ($full) {
            $form = Legal::formOf($c['country'], $c['legal_form']);
            $fname = null;
            if ($form) foreach (Legal::spec($c['country'], $lang)['forms'] as $f) if ($f['code'] === $c['legal_form']) $fname = $f['name'];
            $req = ['legal_form' => $c['legal_form'], 'legal_form_name' => $fname, 'individual' => (bool) ($form['individual'] ?? false)];
            foreach (Data::get('legal_fields') as $k) $req[$k] = $c[$k] ?? null;
            $v = array_merge($v, [
                'tin' => $c['tin'], 'reg_number' => $c['reg_number'], 'activities' => json_decode($c['activities'] ?: '[]', true), 'phone' => $c['phone'], 'email' => $c['email'],
                'verification' => $c['verification'], 'verified_at' => $c['verified_at'], 'completeness' => self::completeness($c, $u),
            ], $req, [
                'documents' => array_map(fn ($d) => $d + ['type_name' => Legal::docName($d['doc_type'], $lang)], Db::all('SELECT id, doc_type, original_name, size, created_at FROM company_documents WHERE company_id = ? ORDER BY id', $c['id'])),
                'missing_docs' => self::missingDocs($c), 'reject_reason' => $c['reject_reason'], 'blocked' => (bool) $c['blocked'],
            ]);
        }
        return $v;
    }

    public static function prepare(array $body, ?array $ex): array
    {
        foreach (['tin', 'reg_number'] as $k) if (is_string($body[$k] ?? null)) $body[$k] = preg_replace('/\s+/', '', $body[$k]);
        $v = Http::validate($body, self::rules(), (bool) $ex);
        $v['country'] = ($v['country'] ?? null) ?: (($ex['country'] ?? null) ?: Ctx::$user['country']);
        if (!empty($v['region']) && !Geo::isValidRegion($v['country'], $v['region'])) ApiError::fail(422, 'err.validation', ['region' => 'invalid']);
        if (!empty($v['phone'])) {
            $p = Geo::normalizePhone($v['phone'], $v['country']);
            if (!$p) ApiError::fail(422, 'err.invalid_phone');
            $v['phone'] = $p['e164'];
        }
        $form = ($v['legal_form'] ?? null) ?: ($ex['legal_form'] ?? null);
        if (!empty($v['legal_form']) && !Legal::formOf($v['country'], $v['legal_form'])) ApiError::fail(422, 'err.validation', ['legal_form' => 'invalid']);
        if ($form && Legal::formOf($v['country'], $form)) {
            $rq = Legal::validateRequisites($v['country'], $form, $body);
            if ($rq['errors']) ApiError::fail(422, 'err.validation', $rq['errors']);
            $v = array_merge($v, $rq['values']);
        } elseif (array_key_exists('tin', $v) && $v['tin'] !== null) {
            $v['tin'] = preg_replace('/\s+/', '', $v['tin']);
        }
        if (!$ex && empty($v['legal_form'])) ApiError::fail(422, 'err.validation', ['legal_form' => 'required']);
        if (is_array($body['activities'] ?? null)) {
            $acts = array_values(array_unique(array_filter($body['activities'], fn ($a) => in_array($a, Company::ACTIVITIES, true))));
            if (!$acts) ApiError::fail(422, 'err.validation', ['activities' => 'required']);
            $v['activities'] = json_encode($acts);
        }
        return $v;
    }

    public static function reviewsOf($sellerId, int $limit, int $offset = 0): array
    {
        return Db::all('SELECT r.id, r.rating, r.text, r.created_at, u.name AS author FROM reviews r JOIN users u ON u.id = r.author_id WHERE r.seller_id = ? ORDER BY r.id DESC LIMIT ? OFFSET ?', $sellerId, $limit, $offset);
    }

    public static function sumViews(int $uid, int $from, int $to): int
    {
        return (int) Db::val('SELECT COALESCE(SUM(s.views), 0) FROM listing_stats s JOIN listings l ON l.id = s.listing_id WHERE l.user_id = ? AND s.day > ? AND s.day <= ?', $uid, Util::today("-$from days"), Util::today("-$to days"));
    }

    public static function leadView(array $x): array
    {
        $lang = Ctx::$lang;
        $b = Db::get('SELECT name FROM users WHERE id = ?', $x['buyer_id']);
        $bc = Db::get('SELECT name FROM companies WHERE owner_id = ?', $x['buyer_id']);
        $type = ($x['type'] ?? null) ?: 'lead';
        return [
            'id' => (int) $x['id'], 'type' => $type, 'kind' => $x['kind'] ?? null, 'from' => implode(' · ', array_filter([$b['name'] ?? null, $bc['name'] ?? null])),
            'buyer_id' => (int) $x['buyer_id'], 'listing' => ['id' => $x['listing_id'] !== null ? (int) $x['listing_id'] : null, 'title' => $x['title']],
            'message' => $x['message'], 'preferred_at' => $x['preferred_at'] ?? null, 'amount' => Util::num($x['amount']),
            'amount_formatted' => $x['amount'] !== null ? Money::formatAmount(Util::num($x['amount']), $x['currency'], $lang) : null,
            'status' => $x['status'], 'status_label' => $type === 'order' ? I18n::t($lang, "os.{$x['status']}") : I18n::t($lang, "lead.{$x['status']}"), 'created_at' => $x['created_at'],
        ];
    }

    // ---------- business.js ----------
    public static function ownCompany(array $roles = ['owner']): array
    {
        $c = Company::companyFor(Ctx::uid());
        if (!$c) ApiError::notFound();
        if (!in_array($c['member_role'], $roles, true)) ApiError::forbidden();
        return $c;
    }

    public static function branchView(array $b): array
    {
        foreach (['lat', 'lng'] as $k) $b[$k] = Util::num($b[$k]);
        return $b + ['region_name' => Geo::regionName($b['country'], $b['region'], Ctx::$lang)];
    }

    public static function prepBranch(array $c, $body, bool $partial): array
    {
        $v = Http::validate($body, [
            'name' => ['type' => 'string', 'min' => 2, 'max' => 120, 'required' => true], 'country' => ['type' => 'enum', 'values' => array_keys(Geo::country())],
            'region' => ['type' => 'string', 'max' => 40], 'city' => ['type' => 'string', 'max' => 80], 'address' => ['type' => 'string', 'max' => 200],
            'phone' => ['type' => 'string', 'max' => 30], 'work_hours' => ['type' => 'string', 'max' => 80],
            'lat' => ['type' => 'number', 'min' => -90, 'max' => 90], 'lng' => ['type' => 'number', 'min' => -180, 'max' => 180],
        ], $partial);
        $v['country'] = ($v['country'] ?? null) ?: $c['country'];
        if (!empty($v['region']) && !Geo::isValidRegion($v['country'], $v['region'])) ApiError::fail(422, 'err.validation', ['region' => 'invalid']);
        if (!empty($v['phone'])) {
            $p = Geo::normalizePhone($v['phone'], $v['country']);
            if (!$p) ApiError::fail(422, 'err.invalid_phone');
            $v['phone'] = $p['e164'];
        }
        return $v;
    }

    public static function ownStore(): array
    {
        $c = Db::get('SELECT * FROM companies WHERE owner_id = ?', Ctx::uid());
        if (!$c) ApiError::notFound();
        if (!Store::isActive($c)) ApiError::fail(402, 'err.store_inactive');
        return $c;
    }

    public static function storePlanView(array $c): ?array
    {
        if (!Store::isActive($c)) return null;
        $ids = Store::pinnedIds($c);
        $pinned = $ids ? L::cardsByIds('SELECT l.* FROM listings l WHERE l.id IN (' . Db::in($ids) . ") AND l.company_id = ? AND l.status = 'active'", [...$ids, $c['id']], L::ctx()) : [];
        usort($pinned, fn ($a, $b) => array_search($a['id'], $ids) - array_search($b['id'], $ids));
        return ['cover' => Files::url($c['cover']), 'color' => ($c['store_color'] ?? null) ?: null, 'tagline' => ($c['store_tagline'] ?? null) ?: null, 'slug' => ($c['store_slug'] ?? null) ?: null, 'pinned' => $pinned];
    }

    public static function storeExtras(int $cid): array
    {
        $sections = [];
        foreach (Db::all("SELECT subcategory_id AS id, COUNT(*) AS n FROM listings WHERE company_id = ? AND status = 'active' AND subcategory_id IS NOT NULL GROUP BY subcategory_id ORDER BY n DESC, subcategory_id ASC", $cid) as $x) {
            $c = Categories::byId($x['id']);
            if ($c) $sections[] = ['slug' => $c['slug'], 'name' => I18n::pick($c['names'], Ctx::$lang), 'count' => (int) $x['n']];
        }
        $c = Db::get('SELECT * FROM companies WHERE id = ?', $cid);
        $out = [
            'branches' => array_map([self::class, 'branchView'], Db::all('SELECT * FROM company_branches WHERE company_id = ? ORDER BY id', $cid)),
            'followers' => (int) Db::val('SELECT COUNT(*) FROM company_follows WHERE company_id = ?', $cid),
            'following' => Ctx::$user ? (bool) Db::get('SELECT 1 FROM company_follows WHERE user_id = ? AND company_id = ?', Ctx::uid(), $cid) : false,
            'sections' => $sections,
            'activities' => json_decode(($c['activities'] ?? null) ?: '[]', true),
            'members' => (int) Db::val('SELECT COUNT(*) FROM company_members WHERE company_id = ?', $cid) + 1,
            'store_plan' => $c ? self::storePlanView($c) : null,
        ];
        if ($c && Store::isActive($c)) $out['phone'] = $c['phone'];
        return $out;
    }
}

Route::get('/companies/{id}', function ($id) {
    $c = Db::get('SELECT * FROM companies WHERE id = ?', (int) $id);
    if (!$c || ($c['blocked'] && (Ctx::$user['role'] ?? null) !== 'admin')) ApiError::notFound();
    $q = Ctx::query();
    $pg = Http::paging($q, 12);
    $r = L::search(array_filter(['company' => (int) $c['id'], 'sort' => $q['sort'] ?? null, 'category' => $q['category'] ?? null, 'q' => $q['q'] ?? null], fn ($x) => $x !== null), L::ctx(), $pg);
    return array_merge(HemuSeller::view($c), HemuSeller::storeExtras((int) $c['id']), ['listings' => Http::pageResult($r['rows'], $r['total'], $pg), 'reviews' => HemuSeller::reviewsOf($c['owner_id'], 5)]);
})->where('id', '[0-9]+');

Route::get('/service-map', function () {
    $q = Ctx::query();
    $type = in_array($q['type'] ?? null, ['parts', 'repair'], true) ? $q['type'] : null;
    $where = ['c.blocked = 0'];
    $ps = [];
    if ($type) { $where[] = 'c.activities LIKE ?'; $ps[] = "%\"$type\"%"; } else $where[] = "(c.activities LIKE '%\"repair\"%' OR c.activities LIKE '%\"parts\"%')";
    if (!empty($q['q'])) {
        $s = '%' . mb_substr(trim((string) $q['q']), 0, 60) . '%';
        $where[] = '(c.name LIKE ? OR c.about LIKE ? OR c.activity LIKE ? OR c.city LIKE ? OR c.address LIKE ?)';
        array_push($ps, $s, $s, $s, $s, $s);
    }
    $region = !empty($q['region']) ? (string) $q['region'] : null;
    $country = !empty($q['country']) ? (string) $q['country'] : null;
    $in = fn ($x) => (!$country || $x['country'] === $country) && (!$region || $x['region'] === $region);
    $points = [];
    $list = [];
    foreach (Db::all('SELECT c.* FROM companies c WHERE ' . implode(' AND ', $where) . ' ORDER BY c.rating_avg DESC, c.id DESC LIMIT 300', $ps) as $c) {
        $acts = json_decode($c['activities'] ?: '[]', true) ?: [];
        $branches = Db::all('SELECT * FROM company_branches WHERE company_id = ?', $c['id']);
        if (!$in($c) && !array_filter($branches, $in)) continue;
        $url = !empty($c['store_slug']) ? "/{$c['store_slug']}" : "/company/{$c['id']}";
        $a2 = array_values(array_filter($acts, fn ($a) => $a === 'repair' || $a === 'parts'));
        $item = [
            'id' => (int) $c['id'], 'name' => $c['name'], 'logo' => Files::url($c['logo']), 'activities' => $a2, 'city' => $c['city'],
            'region_name' => Geo::regionName($c['country'], $c['region'], Ctx::$lang), 'address' => $c['address'], 'work_hours' => $c['work_hours'],
            'rating' => Util::num(Money::jsRound($c['rating_avg'] * 10) / 10), 'reviews_count' => (int) $c['rating_count'], 'verified' => (bool) L::verifiedType($c['owner_id'], $c),
            'active_listings' => (int) Db::val("SELECT COUNT(*) FROM listings WHERE company_id = ? AND status = 'active'", $c['id']), 'url' => $url,
        ];
        $pins = array_filter($branches, fn ($b) => $b['lat'] && $b['lng'] && $in($b));
        $item['on_map'] = count($pins) > 0;
        foreach ($pins as $b) $points[] = ['lat' => Util::num($b['lat']), 'lng' => Util::num($b['lng']), 'company_id' => (int) $c['id'], 'name' => $c['name'], 'branch' => $b['name'], 'address' => implode(', ', array_filter([$b['city'], $b['address']])), 'work_hours' => ($b['work_hours'] ?: null) ?? $c['work_hours'], 'activities' => $a2, 'url' => $url];
        $list[] = $item;
    }
    return ['points' => $points, 'companies' => $list];
});

Route::get('/companies/{id}/reviews', function ($id) {
    $c = Db::get('SELECT * FROM companies WHERE id = ?', (int) $id);
    if (!$c) ApiError::notFound();
    $pg = Http::paging(Ctx::query(), 20);
    $total = (int) Db::val('SELECT COUNT(*) FROM reviews WHERE seller_id = ?', $c['owner_id']);
    $dist = [];
    foreach (Db::all('SELECT rating, COUNT(*) AS n FROM reviews WHERE seller_id = ? GROUP BY rating', $c['owner_id']) as $x) $dist[$x['rating']] = (int) $x['n'];
    $out = Http::pageResult(HemuSeller::reviewsOf($c['owner_id'], $pg['perPage'], $pg['offset']), $total, $pg);
    $out['distribution'] = array_map(fn ($s) => ['rating' => $s, 'count' => $dist[$s] ?? 0], [5, 4, 3, 2, 1]);
    return $out;
})->where('id', '[0-9]+');

Route::get('/my/company', function () {
    $u = Auth::requireAuth();
    $c = Db::get('SELECT * FROM companies WHERE owner_id = ?', $u['id']);
    if (!$c) ApiError::notFound();
    return HemuSeller::view($c, true);
});

Route::post('/my/company', function () {
    $u = Auth::requireAuth();
    if (Db::get('SELECT 1 FROM companies WHERE owner_id = ?', $u['id'])) ApiError::fail(409, 'err.duplicate');
    $v = HemuSeller::prepare(Ctx::body(), null);
    $id = Db::insert('companies', $v + ['owner_id' => $u['id']]);
    Db::run('UPDATE listings SET company_id = ? WHERE user_id = ?', $id, $u['id']);
    return response()->json(HemuSeller::view(Db::get('SELECT * FROM companies WHERE id = ?', $id), true), 201);
});

Route::patch('/my/company', function () {
    $u = Auth::requireAuth();
    $c = Db::get('SELECT * FROM companies WHERE owner_id = ?', $u['id']);
    if (!$c) ApiError::notFound();
    $v = HemuSeller::prepare(Ctx::body(), $c);
    $changed = fn ($k) => array_key_exists($k, $v) && $v[$k] !== $c[$k];
    if ($c['verification'] === 'verified' && array_filter(['name', 'tin', 'reg_number', 'legal_form', 'bank_account'], $changed)) { $v['verification'] = 'pending'; $v['verified_at'] = null; }
    Db::update('companies', $c['id'], $v);
    return HemuSeller::view(Db::get('SELECT * FROM companies WHERE id = ?', $c['id']), true);
});

Route::post('/my/company/logo', function () {
    $u = Auth::requireAuth();
    $c = Db::get('SELECT * FROM companies WHERE owner_id = ?', $u['id']);
    if (!$c) ApiError::notFound();
    $f = Upload::take('file', 'avatars', Upload::IMAGE, 1);
    if (!$f) ApiError::fail(422, 'err.file_type');
    $f = Images::optimize($f, 'avatars')[0];
    Upload::remove($c['logo']);
    Db::update('companies', $c['id'], ['logo' => "avatars/{$f['filename']}"]);
    return HemuSeller::view(Db::get('SELECT * FROM companies WHERE id = ?', $c['id']), true);
});

Route::post('/my/company/verification', function () {
    $u = Auth::requireAuth();
    $c = Db::get('SELECT * FROM companies WHERE owner_id = ?', $u['id']);
    if (!$c) ApiError::notFound();
    $type = Util::jsString(Ctx::body()['doc_type'] ?? 'reg_cert') ?: 'reg_cert';
    if (!isset(Data::get('legal')['docs'][$type])) ApiError::fail(422, 'err.validation', ['doc_type' => 'invalid']);
    foreach (Upload::take('files', 'docs', Upload::DOCS, 10) as $f) {
        Db::insert('company_documents', ['company_id' => $c['id'], 'doc_type' => $type, 'path' => "docs/{$f['filename']}", 'original_name' => mb_substr((string) $f['originalname'], 0, 120), 'size' => $f['size']]);
    }
    $fresh = Db::get('SELECT * FROM companies WHERE id = ?', $c['id']);
    if ($c['verification'] !== 'verified' && !HemuSeller::missingDocs($fresh)) {
        Db::run("UPDATE companies SET verification = 'pending', reject_reason = NULL WHERE id = ?", $c['id']);
        foreach (Db::all("SELECT id FROM users WHERE role = 'admin'") as $a) Notify::notify((int) $a['id'], 'company_new', ['name' => $c['name']], '/admin/companies');
    }
    return HemuSeller::view(Db::get('SELECT * FROM companies WHERE id = ?', $c['id']), true);
});

Route::delete('/my/company/documents/{id}', function ($id) {
    $u = Auth::requireAuth();
    $c = Db::get('SELECT * FROM companies WHERE owner_id = ?', $u['id']);
    if (!$c) ApiError::notFound();
    $d = Db::get('SELECT * FROM company_documents WHERE id = ? AND company_id = ?', (int) $id, $c['id']);
    if (!$d) ApiError::notFound();
    if ($c['verification'] === 'verified') ApiError::fail(409, 'err.invalid_status');
    Db::run('DELETE FROM company_documents WHERE id = ?', $d['id']);
    Upload::remove($d['path']);
    if (HemuSeller::missingDocs($c) && $c['verification'] === 'pending') Db::run("UPDATE companies SET verification = 'none' WHERE id = ?", $c['id']);
    return HemuSeller::view(Db::get('SELECT * FROM companies WHERE id = ?', $c['id']), true);
});

Route::get('/legal-forms', function () {
    $cc = strtoupper((string) ((Ctx::query()['country'] ?? null) ?: (Ctx::$country ?: 'UZ')));
    return Legal::spec(Geo::country($cc) ? $cc : 'UZ', Ctx::$lang);
});

// ---------- Sotuvchi kabineti ----------
Route::get('/seller/dashboard', function () {
    $me = (int) Auth::requireAuth()['id'];
    $lang = Ctx::$lang;
    $company = Db::get('SELECT * FROM companies WHERE owner_id = ?', $me);
    $n = fn ($sql, ...$p) => (int) Db::val($sql, ...$p);
    $active = $n("SELECT COUNT(*) FROM listings WHERE user_id = ? AND status = 'active'", $me);
    $activeNew = $n("SELECT COUNT(*) FROM listings WHERE user_id = ? AND status = 'active' AND published_at >= ?", $me, Util::now('-30 days'));
    $viewsTotal = $n('SELECT COALESCE(SUM(views), 0) FROM listings WHERE user_id = ?', $me);
    $week = HemuSeller::sumViews($me, 7, 0);
    $prev = HemuSeller::sumViews($me, 14, 7);
    $w7 = Util::now('-7 days');
    $leadsNew = $n("SELECT COUNT(*) FROM leads WHERE seller_id = ? AND status IN ('new', 'awaiting', 'negotiating')", $me) + $n("SELECT COUNT(*) FROM orders WHERE seller_id = ? AND status = 'new'", $me);
    $leadsWeek = $n('SELECT COUNT(*) FROM leads WHERE seller_id = ? AND created_at >= ?', $me, $w7) + $n('SELECT COUNT(*) FROM orders WHERE seller_id = ? AND created_at >= ?', $me, $w7);
    if ($company) $rating = ['avg' => Util::num(Money::jsRound($company['rating_avg'] * 10) / 10), 'count' => (int) $company['rating_count']];
    else { $x = Db::get('SELECT AVG(rating) AS a, COUNT(*) AS n FROM reviews WHERE seller_id = ?', $me); $rating = ['avg' => $x['n'] ? Util::num(Money::jsRound($x['a'] * 10) / 10) : 0, 'count' => (int) $x['n']]; }
    $stats = [];
    foreach (Db::all('SELECT s.day, SUM(s.views) AS views, SUM(s.phone_reveals) AS phones, SUM(s.favorites) AS favs FROM listing_stats s JOIN listings l ON l.id = s.listing_id WHERE l.user_id = ? AND s.day > ? GROUP BY s.day', $me, Util::today('-7 days')) as $x) $stats[$x['day']] = $x;
    $wd = Data::get('weekdays')[$lang] ?? Data::get('weekdays')['en'];
    $days = [];
    for ($i = 6; $i >= 0; $i--) {
        $t = time() - $i * 86400;
        $key = gmdate('Y-m-d', $t);
        $days[] = ['day' => $key, 'label' => $wd[(int) gmdate('w', $t)], 'views' => (int) ($stats[$key]['views'] ?? 0), 'phone_reveals' => (int) ($stats[$key]['phones'] ?? 0), 'favorites' => (int) ($stats[$key]['favs'] ?? 0)];
    }
    $leads = Db::all("SELECT x.*, 'lead' AS type, l.title FROM leads x JOIN listings l ON l.id = x.listing_id WHERE x.seller_id = ? AND x.status != 'closed' ORDER BY x.id DESC LIMIT 5", $me);
    $orders = array_map(fn ($o) => $o + ['message' => "{$o['qty']} × {$o['title']}"], Db::all("SELECT o.id, o.buyer_id, o.listing_id, o.title, o.total AS amount, o.currency, o.status, o.created_at, 'order' AS type, NULL AS kind, o.qty, NULL AS preferred_at
        FROM orders o WHERE o.seller_id = ? AND o.status IN ('new', 'confirmed') ORDER BY o.id DESC LIMIT 5", $me));
    $inbox = array_merge($leads, $orders);
    usort($inbox, fn ($a, $b) => strcmp($b['created_at'], $a['created_at']));
    $inbox = array_map([HemuSeller::class, 'leadView'], array_slice($inbox, 0, 6));
    $ctx = ['lang' => $lang, 'currency' => Ctx::$currency, 'favs' => null];
    $mine = array_map(fn ($row) => L::card($row, $ctx) + ['conversations' => (int) $row['conversations']], Db::all('SELECT ' . L::CARD_COLS . ", (SELECT COUNT(*) FROM conversations c WHERE c.listing_id = l.id) AS conversations FROM listings l WHERE l.user_id = ? AND l.status = 'active' ORDER BY l.views DESC, l.id DESC LIMIT 3", $me));
    $events = array_map(fn ($x) => Notify::render($x, $lang), Db::all('SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 6', $me));
    $u = Db::get('SELECT name, email FROM users WHERE id = ?', $me);
    return [
        'company' => $company ? ['id' => (int) $company['id'], 'name' => $company['name'], 'activity' => $company['activity'], 'city' => $company['city'], 'verified' => $company['verification'] === 'verified', 'verification' => $company['verification']] : null,
        'stats' => [
            'active_listings' => ['value' => $active, 'delta_month' => $activeNew],
            'views' => ['value' => $viewsTotal, 'week' => $week, 'prev_week' => $prev, 'change_pct' => $prev ? (int) Money::jsRound(($week - $prev) / $prev * 100) : null],
            'new_leads' => ['value' => $leadsNew, 'delta_week' => $leadsWeek],
            'rating' => ['value' => $rating['avg'], 'reviews' => $rating['count']],
        ],
        'views_chart' => $days,
        'profile' => ['completeness' => $company ? HemuSeller::completeness($company, $u) : null, 'response_minutes' => L::responseMinutes($me)],
        'inbox' => $inbox, 'listings' => $mine, 'events' => $events,
    ];
});

Route::get('/seller/leads', function () {
    $u = Auth::requireAuth();
    $q = Ctx::query();
    $pg = Http::paging($q, 20);
    $st = in_array($q['status'] ?? null, ['new', 'awaiting', 'negotiating', 'closed'], true) ? $q['status'] : null;
    $p = $st ? [$u['id'], $st] : [$u['id']];
    $w = 'x.seller_id = ? ' . ($st ? 'AND x.status = ?' : '');
    $total = (int) Db::val("SELECT COUNT(*) FROM leads x WHERE $w", $p);
    $rows = Db::all("SELECT x.*, l.title FROM leads x JOIN listings l ON l.id = x.listing_id WHERE $w ORDER BY x.id DESC LIMIT ? OFFSET ?", $p, $pg['perPage'], $pg['offset']);
    return Http::pageResult(array_map([HemuSeller::class, 'leadView'], $rows), $total, $pg);
});

Route::patch('/seller/leads/{id}', function ($id) {
    $u = Auth::requireAuth();
    $v = Http::validate(Ctx::body(), ['status' => ['type' => 'enum', 'values' => ['new', 'awaiting', 'negotiating', 'closed'], 'required' => true]]);
    $x = Db::get('SELECT * FROM leads WHERE id = ?', (int) $id);
    if (!$x) ApiError::notFound();
    if ((int) $x['seller_id'] !== (int) $u['id']) ApiError::forbidden();
    Db::run('UPDATE leads SET status = ? WHERE id = ?', $v['status'], $x['id']);
    return HemuSeller::leadView(Db::get('SELECT x.*, l.title FROM leads x JOIN listings l ON l.id = x.listing_id WHERE x.id = ?', $x['id']));
});

Route::get('/my/leads', function () {
    $u = Auth::requireAuth();
    return array_map([HemuSeller::class, 'leadView'], Db::all('SELECT x.*, l.title FROM leads x JOIN listings l ON l.id = x.listing_id WHERE x.buyer_id = ? ORDER BY x.id DESC LIMIT 100', $u['id']));
});

Route::get('/seller/insights', fn () => Insights::sellerSummary((int) Auth::requireAuth()['id'], Ctx::$lang, Ctx::$currency));

Route::get('/seller/insights/{id}', function ($id) {
    $u = Auth::requireAuth();
    $l = Db::get('SELECT * FROM listings WHERE id = ?', (int) $id);
    if (!$l || (int) $l['user_id'] !== (int) $u['id']) ApiError::notFound();
    return Insights::listingInsight($l, Ctx::$lang, Ctx::$currency) + ['title' => $l['title'], 'status' => $l['status']];
});

Route::get('/seller/stats', function () {
    $u = Auth::requireAuth();
    $q = Ctx::query();
    $days = min(365, max(1, (int) ($q['days'] ?? 0) ?: 30));
    $lid = !empty($q['listing_id']) ? (int) $q['listing_id'] : null;
    $rows = Db::all('SELECT s.day, SUM(s.views) AS views, SUM(s.phone_reveals) AS phone_reveals, SUM(s.favorites) AS favorites FROM listing_stats s JOIN listings l ON l.id = s.listing_id
        WHERE l.user_id = ? AND s.day > ? ' . ($lid ? 'AND l.id = ?' : '') . ' GROUP BY s.day ORDER BY s.day', $u['id'], Util::today("-$days days"), $lid ? [$lid] : []);
    return ['days' => $days, 'items' => array_map(fn ($r) => ['day' => $r['day'], 'views' => (int) $r['views'], 'phone_reveals' => (int) $r['phone_reveals'], 'favorites' => (int) $r['favorites']], $rows)];
});

// ---------- Filiallar ----------
Route::get('/business/branches', function () {
    Auth::requireAuth();
    $c = HemuSeller::ownCompany(['owner', 'manager', 'sales', 'viewer']);
    return array_map([HemuSeller::class, 'branchView'], Db::all('SELECT * FROM company_branches WHERE company_id = ? ORDER BY id', $c['id']));
});
Route::post('/business/branches', function () {
    Auth::requireAuth();
    $c = HemuSeller::ownCompany(['owner', 'manager']);
    if ((int) Db::val('SELECT COUNT(*) FROM company_branches WHERE company_id = ?', $c['id']) >= 50) ApiError::fail(429, 'err.too_many');
    $id = Db::insert('company_branches', HemuSeller::prepBranch($c, Ctx::body(), false) + ['company_id' => $c['id']]);
    return response()->json(HemuSeller::branchView(Db::get('SELECT * FROM company_branches WHERE id = ?', $id)), 201);
});
Route::patch('/business/branches/{id}', function ($id) {
    Auth::requireAuth();
    $c = HemuSeller::ownCompany(['owner', 'manager']);
    $b = Db::get('SELECT * FROM company_branches WHERE id = ? AND company_id = ?', (int) $id, $c['id']);
    if (!$b) ApiError::notFound();
    Db::update('company_branches', $b['id'], HemuSeller::prepBranch($c, Ctx::body(), true));
    return HemuSeller::branchView(Db::get('SELECT * FROM company_branches WHERE id = ?', $b['id']));
});
Route::delete('/business/branches/{id}', function ($id) {
    Auth::requireAuth();
    $c = HemuSeller::ownCompany(['owner', 'manager']);
    Db::run('DELETE FROM company_branches WHERE id = ? AND company_id = ?', (int) $id, $c['id']);
    return ['ok' => true];
});

// ---------- Xodimlar ----------
Route::get('/business/members', function () {
    Auth::requireAuth();
    $c = HemuSeller::ownCompany(['owner', 'manager']);
    $rows = Db::all("SELECT m.*, u.name AS user_name, u.last_seen_at, (SELECT COUNT(*) FROM listings l WHERE l.user_id = m.user_id AND l.company_id = m.company_id AND l.status = 'active') AS listings
        FROM company_members m LEFT JOIN users u ON u.id = m.user_id WHERE m.company_id = ? ORDER BY m.id", $c['id']);
    $owner = Db::get('SELECT id, name, phone FROM users WHERE id = ?', $c['owner_id']);
    return ['owner' => $owner, 'items' => array_map(fn ($m) => ['id' => (int) $m['id'], 'phone' => $m['phone'], 'name' => ($m['name'] ?: null) ?? $m['user_name'], 'role' => $m['role'], 'joined' => (bool) $m['user_id'], 'last_seen_at' => $m['last_seen_at'], 'listings' => (int) $m['listings']], $rows)];
});
Route::post('/business/members', function () {
    $u = Auth::requireAuth();
    $c = HemuSeller::ownCompany(['owner']);
    $v = Http::validate(Ctx::body(), ['phone' => ['type' => 'string', 'required' => true, 'max' => 30], 'name' => ['type' => 'string', 'max' => 80], 'role' => ['type' => 'enum', 'values' => ['manager', 'sales', 'viewer']]]);
    $p = Geo::normalizePhone($v['phone'], $c['country']);
    if (!$p) ApiError::fail(422, 'err.invalid_phone');
    if ($p['e164'] === $u['phone']) ApiError::fail(409, 'err.duplicate');
    if (Db::get('SELECT 1 FROM company_members WHERE company_id = ? AND phone = ?', $c['id'], $p['e164'])) ApiError::fail(409, 'err.duplicate');
    if ((int) Db::val('SELECT COUNT(*) FROM company_members WHERE company_id = ?', $c['id']) >= 100) ApiError::fail(429, 'err.too_many');
    $ex = Db::get('SELECT id FROM users WHERE phone = ?', $p['e164']);
    $role = ($v['role'] ?? null) ?: 'sales';
    $id = Db::insert('company_members', ['company_id' => $c['id'], 'phone' => $p['e164'], 'name' => $v['name'] ?? null, 'role' => $role, 'user_id' => $ex['id'] ?? null]);
    if ($ex) Notify::notify((int) $ex['id'], 'member_added', ['company' => $c['name']], '/dashboard');
    return response()->json(['id' => $id, 'phone' => $p['e164'], 'role' => $role, 'joined' => (bool) $ex], 201);
});
Route::patch('/business/members/{id}', function ($id) {
    Auth::requireAuth();
    $c = HemuSeller::ownCompany(['owner']);
    $v = Http::validate(Ctx::body(), ['role' => ['type' => 'enum', 'values' => ['manager', 'sales', 'viewer'], 'required' => true]]);
    if (!Db::run('UPDATE company_members SET role = ? WHERE id = ? AND company_id = ?', $v['role'], (int) $id, $c['id'])) ApiError::notFound();
    return ['ok' => true];
});
Route::delete('/business/members/{id}', function ($id) {
    Auth::requireAuth();
    $c = HemuSeller::ownCompany(['owner']);
    Db::run('DELETE FROM company_members WHERE id = ? AND company_id = ?', (int) $id, $c['id']);
    return ['ok' => true];
});

// ---------- Obuna ----------
Route::put('/companies/{id}/follow', function ($id) {
    $u = Auth::requireAuth();
    $c = Db::get('SELECT id, owner_id FROM companies WHERE id = ?', (int) $id);
    if (!$c) ApiError::notFound();
    if ((int) $c['owner_id'] === (int) $u['id']) ApiError::fail(409, 'err.own_listing');
    Db::insertOrIgnore('company_follows', ['user_id' => $u['id'], 'company_id' => $c['id']]);
    return ['following' => true, 'followers' => (int) Db::val('SELECT COUNT(*) FROM company_follows WHERE company_id = ?', $c['id'])];
});
Route::delete('/companies/{id}/follow', function ($id) {
    $u = Auth::requireAuth();
    Db::run('DELETE FROM company_follows WHERE user_id = ? AND company_id = ?', $u['id'], (int) $id);
    return ['following' => false, 'followers' => (int) Db::val('SELECT COUNT(*) FROM company_follows WHERE company_id = ?', (int) $id)];
});
Route::get('/my/follows', function () {
    $u = Auth::requireAuth();
    return array_map(fn ($c) => array_merge($c, ['id' => (int) $c['id'], 'listings' => (int) $c['listings'], 'verified' => $c['verification'] === 'verified']), Db::all("SELECT c.id, c.name, c.city, c.verification, c.logo,
        (SELECT COUNT(*) FROM listings l WHERE l.company_id = c.id AND l.status = 'active') AS listings
        FROM company_follows f JOIN companies c ON c.id = f.company_id WHERE f.user_id = ? ORDER BY f.created_at DESC, c.id DESC", $u['id']));
});

// ---------- Do'kon sozlamalari ----------
Route::patch('/my/store', function () {
    $u = Auth::requireAuth();
    $b = Ctx::body();
    $onlySlug = !array_diff(array_keys($b), ['slug']);
    $c = $onlySlug ? Db::get('SELECT * FROM companies WHERE owner_id = ?', $u['id']) : HemuSeller::ownStore();
    if (!$c) ApiError::notFound();
    $v = Http::validate($b, ['tagline' => ['type' => 'string', 'max' => 120]], true);
    $upd = [];
    if (array_key_exists('slug', $b)) {
        $slug = strtolower(trim(Util::jsString($b['slug'] ?? '')));
        if ($slug !== '') {
            if (!preg_match(Store::SLUG_RE, $slug) || in_array($slug, Store::RESERVED, true)) ApiError::fail(422, 'err.validation', ['slug' => 'invalid']);
            if (Db::get('SELECT 1 FROM companies WHERE LOWER(store_slug) = ? AND id != ?', $slug, $c['id'])) ApiError::fail(409, 'err.validation', ['slug' => 'taken']);
        }
        $upd['store_slug'] = $slug ?: null;
    }
    if (array_key_exists('tagline', $v)) $upd['store_tagline'] = ($v['tagline'] ?? null) ?: null;
    if (array_key_exists('color', $b)) {
        $col = strtolower(Util::jsString($b['color'] ?? ''));
        if ($col !== '' && !in_array($col, Store::COLORS, true)) ApiError::fail(422, 'err.validation', ['color' => 'invalid']);
        $upd['store_color'] = $col ?: null;
    }
    if (array_key_exists('pinned', $b)) {
        $ids = array_slice(array_values(array_unique(array_filter(array_map(fn ($x) => is_numeric($x) && floor($x) == $x ? (int) $x : null, is_array($b['pinned']) ? $b['pinned'] : []), fn ($x) => $x !== null))), 0, 6);
        $upd['store_pinned'] = json_encode(array_values(array_filter($ids, fn ($id) => Db::get("SELECT 1 FROM listings WHERE id = ? AND company_id = ? AND status = 'active'", $id, $c['id']))));
    }
    if ($upd) Db::update('companies', $c['id'], $upd);
    return ['ok' => true];
});

Route::post('/my/store/cover', function () {
    Auth::requireAuth();
    $c = HemuSeller::ownStore();
    $f = Upload::take('file', 'banners', Upload::IMAGE, 1);
    if (!$f) ApiError::fail(422, 'err.file_type');
    $f = Images::optimize($f, 'banners')[0];
    Upload::remove($c['cover']);
    Db::update('companies', $c['id'], ['cover' => "banners/{$f['filename']}"]);
    return ['cover' => Files::url("banners/{$f['filename']}")];
});

Route::delete('/my/store/cover', function () {
    Auth::requireAuth();
    $c = HemuSeller::ownStore();
    Upload::remove($c['cover']);
    Db::run('UPDATE companies SET cover = NULL WHERE id = ?', $c['id']);
    return ['ok' => true];
});
