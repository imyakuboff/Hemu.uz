<?php
declare(strict_types=1);
/** Haydovchi maqsadlari: belgilangan soatlarda n ta safar uchun Yogo Go. Kun — xizmat vaqt mintaqasida. */
final class Goals {
    /** Bitta mijoz bilan kunda shundan ortiq safar maqsadga qo'shilmaydi (o'zaro soxta safarlarga qarshi) */
    private const PER_CLIENT = 2;
    public static function list(int $driver): array {
        if (!Settings::on('goals')) return [];
        $tz = 3600 * (int)Settings::get('tz_offset'); $day = intdiv(time() + $tz, 86400) * 86400; $hm = gmdate('H:i', time() + $tz); $o = [];
        $paid = array_column(Db::all("SELECT idem FROM ledger WHERE owner='user' AND owner_id=? AND kind='goal' AND at>=?", [$driver, gmdate('Y-m-d H:i:s', $day - $tz)]), 'idem');
        foreach (Db::all('SELECT * FROM goals WHERE active=1 ORDER BY sort,id') as $g) {
            $at = fn(string $s) => $day - $tz + 60 * ((int)substr($s, 0, 2) * 60 + (int)substr($s, 3, 2)); $all = $g['hm_from'] === '00:00' && $g['hm_to'] === '23:59';
            $done = (int)Db::val("SELECT COALESCE(SUM(LEAST(c," . self::PER_CLIENT . ")),0) FROM (SELECT COUNT(*) c FROM rides WHERE driver_id=? AND client_id<>? AND status='done' AND done_at>=? AND done_at<? GROUP BY client_id) x", [$driver, $driver, gmdate('Y-m-d H:i:s', $at($g['hm_from'])), gmdate('Y-m-d H:i:s', $g['hm_to'] === '23:59' ? $day - $tz + 86400 : $at($g['hm_to']))]);
            $t = []; foreach ([1, 2, 3] as $k) if ($g["n$k"] > 0 && $g["sum$k"] > 0) { $key = 'goal:' . $g['id'] . ':' . gmdate('Ymd', $day) . ":$driver:$k"; $t[] = ['n' => (int)$g["n$k"], 'sum' => (int)$g["sum$k"], 'paid' => in_array($key, $paid, true), 'key' => $key]; }
            if ($t) $o[] = ['id' => (int)$g['id'], 'name' => ['uz' => $g['name_uz'], 'ru' => $g['name_ru'], 'en' => $g['name_en']], 'from' => $g['hm_from'], 'to' => $g['hm_to'], 'all_day' => $all, 'state' => $hm < $g['hm_from'] ? 'later' : ($g['hm_to'] !== '23:59' && $hm >= $g['hm_to'] ? 'past' : 'now'), 'day' => gmdate('Y-m-d', $day), 'done' => $done, 'tiers' => $t];
        }
        return $o;
    }
    /** Safar yakunlanganda: yetilgan har bir bosqich kuniga bir marta to'lanadi */
    public static function pay(int $driver): void {
        foreach (self::list($driver) as $g) foreach ($g['tiers'] as $t) if (!$t['paid'] && $g['done'] >= $t['n'] && Ledger::add('user', $driver, $t['sum'], 'goal', $t['key'], null, 'go', $g['name']['uz']))
            Notify::user($driver, 'Maqsad bajarildi', $g['name']['uz'] . ': +' . $t['sum'] . ' Go');
    }
    public static function check(array $g): void {
        foreach (['hm_from', 'hm_to'] as $k) if (isset($g[$k]) && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $g[$k])) fail('bad_field', 422, ['field' => $k]);
        if (isset($g['hm_from'], $g['hm_to']) && $g['hm_from'] >= $g['hm_to']) fail('bad_field', 422, ['field' => 'hm_to']);
        $was = 0; foreach ([1, 2, 3] as $k) { $n = (int)($g["n$k"] ?? 0); $s = (int)($g["sum$k"] ?? 0); if ($n < 0 || $s < 0 || $s > 1000) fail('bad_field', 422, ['field' => "sum$k"]); if ($n > 0) { if ($n <= $was) fail('bad_field', 422, ['field' => "n$k"]); $was = $n; } }
    }
}
