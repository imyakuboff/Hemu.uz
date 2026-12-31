<?php

// src/routes/people.js — mexaniklar, haydovchilar (rezyume), vakansiyalar
use App\Hemu\{ApiError, Auth, Company, Ctx, Db, Geo, Http, I18n, Money, Notify, People as P, Util};
use Illuminate\Support\Facades\Route;

final class HemuPeople
{
    public static function textFilter($q, string $col = 'search_text'): array
    {
        $out = [];
        foreach (array_slice(array_values(array_filter(explode(' ', I18n::normalizeSearch($q ?? '')))), 0, 6) as $tok) {
            $vs = I18n::searchVariants($tok);
            $out[] = ['(' . implode(' OR ', array_fill(0, count($vs), "$col LIKE ?")) . ')', array_map(fn ($v) => "%$v%", $vs)];
        }
        return $out;
    }

    public static function jobRules(): array
    {
        return [
            'kind' => ['type' => 'enum', 'values' => ['driver', 'mechanic'], 'required' => true],
            'title' => ['type' => 'string', 'min' => 5, 'max' => 120, 'required' => true],
            'description' => ['type' => 'string', 'min' => 10, 'max' => 3000, 'required' => true],
            'requirements' => ['type' => 'array', 'max' => 20, 'itemMax' => 40],
            'salary_min' => ['type' => 'number', 'min' => 0],
            'salary_max' => ['type' => 'number', 'min' => 0],
            'currency' => ['type' => 'enum', 'values' => Geo::currencyCodes()],
            'salary_unit' => ['type' => 'enum', 'values' => ['month', 'shift', 'day', 'hour']],
            'schedule' => ['type' => 'string', 'max' => 60],
            'country' => ['type' => 'enum', 'values' => array_keys(Geo::country())],
            'region' => ['type' => 'string', 'max' => 40],
            'city' => ['type' => 'string', 'max' => 80],
        ];
    }

    public static function jobView(array $j): array
    {
        $lang = Ctx::$lang;
        $u = Db::get('SELECT name FROM users WHERE id = ?', $j['user_id']);
        $c = $j['company_id'] ? Db::get('SELECT id, name, verification FROM companies WHERE id = ?', $j['company_id']) : null;
        $fmt = fn ($n) => $n === null ? null : Money::formatAmount(Util::num($n), $j['currency'], $lang);
        return [
            'id' => (int) $j['id'], 'kind' => $j['kind'], 'title' => $j['title'], 'description' => $j['description'], 'requirements' => Http::parseJson($j['requirements'], []) ?? [],
            'salary' => ['min' => Util::num($j['salary_min']), 'max' => Util::num($j['salary_max']), 'currency' => $j['currency'], 'unit' => $j['salary_unit'], 'formatted' => implode(' — ', array_filter([$fmt($j['salary_min']), $fmt($j['salary_max'])])) ?: null],
            'schedule' => $j['schedule'],
            'location' => ['country' => $j['country'], 'country_name' => Geo::countryName($j['country'], $lang), 'region' => $j['region'], 'region_name' => Geo::regionName($j['country'], $j['region'], $lang), 'city' => $j['city']],
            'employer' => $c ? ['company_id' => (int) $c['id'], 'name' => $c['name'], 'verified' => $c['verification'] === 'verified'] : ['name' => $u['name'] ?? null],
            'user_id' => (int) $j['user_id'], 'status' => $j['status'], 'is_owner' => Ctx::uid() === (int) $j['user_id'], 'created_at' => $j['created_at'],
        ];
    }
}

Route::get('/specialists', function () {
    $q = Ctx::query();
    $pg = Http::paging($q, 20);
    $kind = in_array($q['kind'] ?? null, ['mechanic', 'driver'], true) ? $q['kind'] : null;
    $where = ["status = 'active'"];
    $p = [];
    if ($kind) { $where[] = 'kind = ?'; $p[] = $kind; }
    if (!P::demoVisible($kind)) $where[] = 'demo = 0';
    if (!empty($q['country'])) { $where[] = 'country = ?'; $p[] = strtoupper((string) $q['country']); }
    if (!empty($q['region'])) { $where[] = 'region = ?'; $p[] = (string) $q['region']; }
    if (!empty($q['skill'])) { $where[] = 'skills LIKE ?'; $p[] = '%"' . str_replace(['%', '"'], '', (string) $q['skill']) . '"%'; }
    if (!empty($q['license'])) { $where[] = 'license LIKE ?'; $p[] = '%"' . str_replace(['%', '"'], '', (string) $q['license']) . '"%'; }
    if (($q['mobile'] ?? null) === '1') $where[] = 'mobile = 1';
    if (($q['available'] ?? null) === '1') $where[] = 'available = 1';
    foreach (HemuPeople::textFilter($q['q'] ?? null) as [$w, $ps]) { $where[] = $w; array_push($p, ...$ps); }
    $sql = implode(' AND ', $where);
    $total = (int) Db::val("SELECT COUNT(*) FROM specialists WHERE $sql", $p);
    $rows = Db::all("SELECT * FROM specialists WHERE $sql ORDER BY demo ASC, available DESC, updated_at DESC, id DESC LIMIT ? OFFSET ?", $p, $pg['perPage'], $pg['offset']);
    return Http::pageResult(array_map(fn ($s) => P::specialistView($s), $rows), $total, $pg);
});

Route::get('/specialists/options', fn () => ['mechanic_skills' => P::MECHANIC_SKILLS, 'driver_skills' => P::DRIVER_SKILLS, 'licenses' => P::LICENSES, 'rate_units' => P::RATE_UNITS]);

Route::get('/specialists/{id}', function (string $id) {
    $s = preg_match('/^\d+$/', $id) ? Db::get('SELECT * FROM specialists WHERE id = ?', (int) $id) : Db::get('SELECT * FROM specialists WHERE slug = ?', strtolower($id));
    if (!$s || ($s['status'] !== 'active' && Ctx::uid() !== (int) $s['user_id'])) ApiError::notFound();
    $own = Ctx::uid() === (int) $s['user_id'];
    if (!$own) Db::run('UPDATE specialists SET views = views + 1 WHERE id = ?', $s['id']);
    $v = P::specialistView($s, true) + ['is_owner' => $own];
    if ($own && !empty($v['slug'])) $v['card_key'] = P::ownerKey($v['slug']);
    return $v;
});

Route::post('/specialists/{id}/phone', function ($id) {
    Auth::requireAuth();
    $s = Db::get('SELECT user_id, demo FROM specialists WHERE id = ?', (int) $id);
    if (!$s) ApiError::notFound();
    if ($s['demo']) ApiError::fail(409, 'err.demo_profile');
    return ['phone' => Db::val('SELECT phone FROM users WHERE id = ?', $s['user_id'])];
});

Route::get('/me/specialist', function () {
    $u = Auth::requireAuth();
    $s = Db::get('SELECT * FROM specialists WHERE user_id = ?', $u['id']);
    if (!$s) ApiError::notFound();
    return P::specialistView($s, true) + ['status' => $s['status']];
});

Route::put('/me/specialist', function () {
    $u = Auth::requireAuth();
    $b = Ctx::body();
    $kind = ($b['kind'] ?? null) === 'driver' ? 'driver' : (($b['kind'] ?? null) === 'mechanic' ? 'mechanic' : ($u['account_type'] === 'driver' ? 'driver' : 'mechanic'));
    $id = P::upsertSpecialist($u, $kind, $b);
    if (array_key_exists('hidden', $b)) Db::run('UPDATE specialists SET status = ? WHERE id = ?', $b['hidden'] ? 'hidden' : 'active', $id);
    if (!in_array($u['account_type'], ['mechanic', 'driver'], true)) Db::run('UPDATE users SET account_type = ? WHERE id = ? AND account_type = ?', $kind, $u['id'], 'client');
    return P::specialistView(Db::get('SELECT * FROM specialists WHERE id = ?', $id), true);
});

// ---------- Vakansiyalar ----------
Route::get('/jobs', function () {
    $q = Ctx::query();
    $pg = Http::paging($q, 20);
    $where = ["status = 'open'"];
    $p = [];
    if (in_array($q['kind'] ?? null, ['driver', 'mechanic'], true)) { $where[] = 'kind = ?'; $p[] = $q['kind']; }
    if (!empty($q['country'])) { $where[] = 'country = ?'; $p[] = strtoupper((string) $q['country']); }
    foreach (HemuPeople::textFilter($q['q'] ?? null) as [$w, $ps]) { $where[] = $w; array_push($p, ...$ps); }
    $sql = implode(' AND ', $where);
    $total = (int) Db::val("SELECT COUNT(*) FROM jobs WHERE $sql", $p);
    $rows = Db::all("SELECT * FROM jobs WHERE $sql ORDER BY id DESC LIMIT ? OFFSET ?", $p, $pg['perPage'], $pg['offset']);
    return Http::pageResult(array_map([HemuPeople::class, 'jobView'], $rows), $total, $pg);
});

Route::get('/my/jobs', function () {
    $u = Auth::requireAuth();
    return array_map([HemuPeople::class, 'jobView'], Db::all('SELECT * FROM jobs WHERE user_id = ? ORDER BY id DESC', $u['id']));
});

Route::post('/jobs', function () {
    $u = Auth::requireAuth();
    Auth::rateLimit('jobs', 3600000, 20, (string) $u['id']);
    $v = Http::validate(Ctx::body(), HemuPeople::jobRules());
    $v['country'] = ($v['country'] ?? null) ?: $u['country'];
    if (!empty($v['region']) && !Geo::isValidRegion($v['country'], $v['region'])) ApiError::fail(422, 'err.validation', ['region' => 'invalid']);
    if (empty($v['currency'])) $v['currency'] = Geo::country($v['country'])['currency'];
    $company = Company::companyFor((int) $u['id']);
    $id = Db::insert('jobs', $v + [
        'user_id' => $u['id'], 'company_id' => $company['id'] ?? null,
        'search_text' => I18n::normalizeSearch(implode(' ', array_filter([$v['title'], $v['description'], implode(' ', $v['requirements'] ?? []), $v['city'] ?? null, $company['name'] ?? null]))),
        'expires_at' => Util::now('+30 days'),
    ]);
    $city = ($v['city'] ?? null) ?: (!empty($v['region']) ? Geo::regionName($v['country'], $v['region'], 'uz') : '');
    $to = P::specialistsToNotify($v['kind'], $v['country'], $v['region'] ?? null, (int) $u['id']);
    foreach ($to as $uid) Notify::notify($uid, 'job_new', ['title' => $v['title'], 'city_txt' => $city ? " · $city" : '', 'job_id' => $id], "/{$v['kind']}");
    return response()->json(HemuPeople::jobView(Db::get('SELECT * FROM jobs WHERE id = ?', $id)) + ['notified' => count($to)], 201);
});

Route::post('/jobs/{id}/close', function ($id) {
    $u = Auth::requireAuth();
    $j = Db::get('SELECT * FROM jobs WHERE id = ?', (int) $id);
    if (!$j) ApiError::notFound();
    if ((int) $j['user_id'] !== (int) $u['id']) ApiError::forbidden();
    Db::run("UPDATE jobs SET status = 'closed' WHERE id = ?", $j['id']);
    return ['ok' => true];
});

Route::post('/contact/{type}/{id}/phone', function ($type, $id) {
    Auth::requireAuth();
    if ($type !== 'job') ApiError::notFound();
    $x = Db::get('SELECT user_id FROM jobs WHERE id = ?', (int) $id);
    if (!$x) ApiError::notFound();
    return ['phone' => Db::val('SELECT phone FROM users WHERE id = ?', $x['user_id'])];
});
