<?php

// src/routes/rental.js — ijara: bandlik kalendari, narx hisobi, bron
use App\Hemu\{ApiError, Auth, Ctx, Db, Files, Http, I18n, Money, Notify, Util};
use Illuminate\Support\Facades\Route;

final class HemuRent
{
    const DAY = '/^\d{4}-\d{2}-\d{2}$/';

    public static function days(string $a, string $b): array
    {
        $out = [];
        $d = strtotime("$a 00:00:00 UTC");
        $end = strtotime("$b 00:00:00 UTC");
        while ($d !== false && $end !== false && $d <= $end && count($out) < 366) { $out[] = gmdate('Y-m-d', $d); $d += 86400; }
        return $out;
    }

    public static function busy(int $lid, string $from, string $to, ?int $except = null): array
    {
        $s = [];
        foreach (Db::all("SELECT id, start_date, end_date FROM bookings WHERE listing_id = ? AND status = 'confirmed' AND end_date >= ? AND start_date <= ?", $lid, $from, $to) as $b) {
            if ((int) $b['id'] === $except) continue;
            foreach (self::days($b['start_date'], $b['end_date']) as $d) $s[$d] = true;
        }
        return $s;
    }

    public static function blocked(int $lid, string $from, string $to): array
    {
        $s = [];
        foreach (Db::all('SELECT day FROM listing_blocked_dates WHERE listing_id = ? AND day BETWEEN ? AND ?', $lid, $from, $to) as $x) $s[$x['day']] = true;
        return $s;
    }

    public static function quote(array $l, string $start, string $end, ?int $hours): array
    {
        $days = count(self::days($start, $end));
        $total = null;
        if ($l['price'] !== null) {
            $p = Util::num($l['price']);
            if ($l['price_unit'] === 'hour') $total = $p * $days * ($hours ?: 8);
            elseif (in_array($l['price_unit'], ['day', 'shift'], true)) $total = $p * $days;
            else $total = $p;
        }
        return ['days' => $days, 'hours_per_day' => $l['price_unit'] === 'hour' ? ($hours ?: 8) : null, 'total' => $total === null ? null : Util::num($total), 'currency' => $l['currency']];
    }

    public static function load($id): array
    {
        $l = Db::get('SELECT * FROM listings WHERE id = ?', (int) $id);
        if (!$l) ApiError::notFound();
        return $l;
    }

    public static function rules(): array
    {
        return ['start_date' => ['type' => 'string', 'required' => true, 'pattern' => self::DAY], 'end_date' => ['type' => 'string', 'required' => true, 'pattern' => self::DAY],
            'hours_per_day' => ['type' => 'int', 'min' => 1, 'max' => 24], 'note' => ['type' => 'string', 'max' => 1000]];
    }

    public static function view(array $b): array
    {
        $me = Ctx::uid();
        $l = Db::get('SELECT id, title, price_unit FROM listings WHERE id = ?', $b['listing_id']);
        $cover = Db::val('SELECT path FROM listing_photos WHERE listing_id = ? ORDER BY sort, id LIMIT 1', $b['listing_id']);
        $other = Db::get('SELECT id, name, phone FROM users WHERE id = ?', $me === (int) $b['renter_id'] ? $b['seller_id'] : $b['renter_id']);
        $co = Db::get('SELECT name FROM companies WHERE owner_id = ?', $other['id']);
        return [
            'id' => (int) $b['id'], 'listing' => ['id' => isset($l['id']) ? (int) $l['id'] : null, 'title' => $l['title'] ?? null, 'cover' => Files::url($cover)],
            'role' => $me === (int) $b['renter_id'] ? 'renter' : 'seller',
            'with' => ['name' => ($co['name'] ?? null) ?: $other['name'], 'phone' => $b['status'] === 'confirmed' ? $other['phone'] : null],
            'start_date' => $b['start_date'], 'end_date' => $b['end_date'], 'days' => count(self::days($b['start_date'], $b['end_date'])), 'hours_per_day' => $b['hours_per_day'],
            'total' => Util::num($b['total']), 'currency' => $b['currency'], 'total_formatted' => $b['total'] !== null ? Money::formatAmount(Util::num($b['total']), $b['currency'], Ctx::$lang) : null,
            'note' => $b['note'], 'status' => $b['status'], 'status_label' => I18n::t(Ctx::$lang, "bs.{$b['status']}"), 'created_at' => $b['created_at'],
        ];
    }
}

Route::get('/listings/{id}/availability', function ($id) {
    $l = HemuRent::load($id);
    $q = Ctx::query();
    $from = preg_match(HemuRent::DAY, (string) ($q['from'] ?? '')) ? $q['from'] : gmdate('Y-m-d');
    $to = preg_match(HemuRent::DAY, (string) ($q['to'] ?? '')) ? $q['to'] : gmdate('Y-m-d', time() + 62 * 86400);
    $busy = array_keys(HemuRent::busy((int) $l['id'], $from, $to));
    $bl = array_keys(HemuRent::blocked((int) $l['id'], $from, $to));
    sort($busy);
    sort($bl);
    return ['from' => $from, 'to' => $to, 'busy' => $busy, 'blocked' => $bl];
})->where('id', '[0-9]+');

Route::put('/listings/{id}/blocked-dates', function ($id) {
    $u = Auth::requireAuth();
    $l = HemuRent::load($id);
    if ((int) $l['user_id'] !== (int) $u['id']) ApiError::forbidden();
    $b = Ctx::body();
    $f = fn ($k) => array_slice(array_values(array_filter(is_array($b[$k] ?? null) ? $b[$k] : [], fn ($d) => is_string($d) && preg_match(HemuRent::DAY, $d))), 0, 366);
    $add = $f('add');
    $rm = $f('remove');
    Db::tx(function () use ($l, $add, $rm) {
        foreach ($add as $d) Db::insertOrIgnore('listing_blocked_dates', ['listing_id' => $l['id'], 'day' => $d]);
        foreach ($rm as $d) Db::run('DELETE FROM listing_blocked_dates WHERE listing_id = ? AND day = ?', $l['id'], $d);
    });
    return ['ok' => true];
})->where('id', '[0-9]+');

Route::post('/listings/{id}/bookings/quote', function ($id) {
    $l = HemuRent::load($id);
    $v = Http::validate(Ctx::body(), HemuRent::rules());
    if ($v['end_date'] < $v['start_date']) ApiError::fail(422, 'err.validation', ['end_date' => 'min']);
    $q = HemuRent::quote($l, $v['start_date'], $v['end_date'], $v['hours_per_day'] ?? null);
    $busy = HemuRent::busy((int) $l['id'], $v['start_date'], $v['end_date']) + HemuRent::blocked((int) $l['id'], $v['start_date'], $v['end_date']);
    $conflict = (bool) array_filter(HemuRent::days($v['start_date'], $v['end_date']), fn ($d) => isset($busy[$d]));
    return $q + ['available' => !$conflict, 'total_formatted' => $q['total'] !== null ? Money::formatAmount($q['total'], $q['currency'], Ctx::$lang) : null];
})->where('id', '[0-9]+');

Route::post('/listings/{id}/bookings', function ($id) {
    $u = Auth::requireAuth();
    Auth::rateLimit('booking', 3600000, 30, (string) $u['id']);
    $l = HemuRent::load($id);
    if ($l['status'] !== 'active' || $l['deal_type'] !== 'rent') ApiError::fail(409, 'err.invalid_status');
    if ((int) $l['user_id'] === (int) $u['id']) ApiError::fail(409, 'err.own_listing');
    $v = Http::validate(Ctx::body(), HemuRent::rules());
    if ($v['end_date'] < $v['start_date'] || $v['start_date'] < gmdate('Y-m-d')) ApiError::fail(422, 'err.validation', ['start_date' => 'min']);
    $busy = HemuRent::busy((int) $l['id'], $v['start_date'], $v['end_date']) + HemuRent::blocked((int) $l['id'], $v['start_date'], $v['end_date']);
    if (array_filter(HemuRent::days($v['start_date'], $v['end_date']), fn ($d) => isset($busy[$d]))) ApiError::fail(409, 'err.dates_busy');
    $q = HemuRent::quote($l, $v['start_date'], $v['end_date'], $v['hours_per_day'] ?? null);
    $bid = Db::insert('bookings', ['listing_id' => $l['id'], 'renter_id' => $u['id'], 'seller_id' => $l['user_id'], 'start_date' => $v['start_date'], 'end_date' => $v['end_date'],
        'hours_per_day' => $q['hours_per_day'], 'total' => $q['total'], 'currency' => $l['currency'], 'note' => $v['note'] ?? null]);
    Notify::notify((int) $l['user_id'], 'booking_new', ['name' => $u['name'] ?: $u['phone'], 'title' => $l['title'], 'dates' => "{$v['start_date']} — {$v['end_date']}", 'booking_id' => $bid], '/my/orders?tab=bookings');
    return response()->json(HemuRent::view(Db::get('SELECT * FROM bookings WHERE id = ?', $bid)), 201);
})->where('id', '[0-9]+');

Route::get('/my/bookings', function () {
    $u = Auth::requireAuth();
    $col = (Ctx::query()['role'] ?? null) === 'seller' ? 'seller_id' : 'renter_id';
    return array_map([HemuRent::class, 'view'], Db::all("SELECT * FROM bookings WHERE $col = ? ORDER BY start_date DESC, id DESC LIMIT 200", $u['id']));
});

Route::post('/bookings/{id}/{action}', function ($id, $action) {
    $u = Auth::requireAuth();
    if (!in_array($action, ['confirm', 'reject', 'cancel'], true)) ApiError::notFound();
    $b = Db::get('SELECT * FROM bookings WHERE id = ?', (int) $id);
    if (!$b) ApiError::notFound();
    $s = (int) $b['seller_id'] === (int) $u['id'];
    $r = (int) $b['renter_id'] === (int) $u['id'];
    if (!$s && !$r) ApiError::forbidden();
    $status = ['confirm' => 'confirmed', 'reject' => 'rejected', 'cancel' => 'cancelled'][$action];
    if (in_array($action, ['confirm', 'reject'], true) && (!$s || $b['status'] !== 'pending')) ApiError::fail(409, 'err.invalid_status');
    if ($action === 'cancel' && !in_array($b['status'], ['pending', 'confirmed'], true)) ApiError::fail(409, 'err.invalid_status');
    if ($action === 'confirm') {
        $busy = HemuRent::busy((int) $b['listing_id'], $b['start_date'], $b['end_date'], (int) $b['id']);
        if (array_filter(HemuRent::days($b['start_date'], $b['end_date']), fn ($d) => isset($busy[$d]))) ApiError::fail(409, 'err.dates_busy');
    }
    Db::run('UPDATE bookings SET status = ? WHERE id = ?', $status, $b['id']);
    Notify::notify($s ? (int) $b['renter_id'] : (int) $b['seller_id'], 'booking_status', ['title' => Db::val('SELECT title FROM listings WHERE id = ?', $b['listing_id']), 'dates' => "{$b['start_date']} — {$b['end_date']}", 'status_key' => "bs.$status", 'booking_id' => (int) $b['id']], '/my/orders?tab=bookings');
    return HemuRent::view(Db::get('SELECT * FROM bookings WHERE id = ?', $b['id']));
})->where('id', '[0-9]+');
