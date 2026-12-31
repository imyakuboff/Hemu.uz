<?php
declare(strict_types=1);
/** Egasiga maslahatlar: oxirgi 14 kun bo'yicha, AI siz */
final class Tips {
    public static function list(): array {
        if (!Settings::on('tips')) return [];
        $o = []; $from = now(-14 * 86400); $tz = (int)Settings::get('tz_offset');
        $wd = ['', 'Yakshanba', 'Dushanba', 'Seshanba', 'Chorshanba', 'Payshanba', 'Juma', 'Shanba'];
        foreach (Db::all("SELECT DAYOFWEEK(created_at + INTERVAL $tz HOUR) d, FLOOR(HOUR(created_at + INTERVAL $tz HOUR)/2)*2 h, COUNT(*) n FROM rides WHERE status='no_car' AND created_at>? GROUP BY d,h HAVING COUNT(*)>=3 ORDER BY n DESC LIMIT 2", [$from]) as $r)
            $o[] = ['code' => "nocar:{$r['d']}:{$r['h']}", 'title' => "{$wd[$r['d']]} {$r['h']}:00–" . ($r['h'] + 2) . ":00 da {$r['n']} ta buyurtma yo'qolgan", 'text' => 'Bu soatlarda mashina yetmayapti. Qidiruv radiusini oshiring yoki talab narxini yoqing.', 'fix' => Settings::on('surge') ? 'radius' : 'surge'];
        $r = Db::one("SELECT COUNT(*) n, SUM(status='declined') x FROM offers WHERE at>?", [$from]);
        if ($r['n'] >= 20 && $r['x'] / $r['n'] > .4) $o[] = ['code' => 'declines', 'title' => 'Haydovchilar takliflarning ' . round($r['x'] / $r['n'] * 100) . '% ini rad etyapti', 'text' => 'Kim ko\'proq rad etayotganini va qisqa safar narxini ko\'ring.', 'link' => 'drivers'];
        $r = Db::one("SELECT COUNT(*) n, AVG(TIMESTAMPDIFF(MINUTE,accepted_at,arrived_at)) m FROM rides WHERE arrived_at>?", [$from]);
        if ($r['n'] >= 10 && $r['m'] > 12) $o[] = ['code' => 'slow', 'title' => 'Mashina o\'rtacha ' . round((float)$r['m']) . ' daqiqada keladi', 'text' => 'Uzoq hududlarga haydovchi jalb qiling.', 'link' => 'drivers'];
        $n = (int)Db::val("SELECT COUNT(*) FROM rides WHERE status='cancelled' AND cancel_by='client' AND accepted_at IS NOT NULL AND created_at>?", [$from]); $all = (int)Db::val('SELECT COUNT(*) FROM rides WHERE created_at>?', [$from]);
        if ($all >= 20 && $n / $all > .15) $o[] = ['code' => 'late_cancel', 'title' => "Mijozlar $n ta buyurtmani haydovchi topilgach bekor qilgan", 'text' => 'Bepul bekor qilish vaqtini qisqartirish mumkin.', 'link' => 'settings'];
        $n = (int)Db::val("SELECT COUNT(*) FROM (SELECT client_id FROM rides WHERE status='done' GROUP BY client_id HAVING COUNT(*)>=3 AND MAX(done_at) BETWEEN ? AND ?) x", [now(-60 * 86400), now(-21 * 86400)]);
        if ($n) $o[] = ['code' => 'lost', 'title' => "$n ta doimiy mijoz 3 haftadan beri buyurtma bermagan", 'text' => 'Ularga promokod yuboring.', 'link' => 'promos'];
        if (!Settings::get('tg_token')) $o[] = ['code' => 'bot', 'title' => 'Telegram bot ulanmagan', 'text' => 'Bot orqali buyurtma ilovasiz ishlaydi.', 'link' => 'settings'];
        if (!Db::val('SELECT 1 FROM points LIMIT 1')) $o[] = ['code' => 'points', 'title' => 'QR-nuqtalar yo\'q', 'text' => 'Mehmonxona va do\'konlarga QR qo\'ying.', 'link' => 'points'];
        $hid = array_column(Db::all('SELECT code FROM tips_hidden WHERE until_at>?', [now()]), 'code');
        return array_values(array_filter($o, fn($t) => !in_array($t['code'], $hid, true)));
    }
    public static function hide(string $code): void { Db::run('REPLACE INTO tips_hidden VALUES (?,?)', [mb_substr($code, 0, 80), now(14 * 86400)]); }
    public static function fix(string $what): void { if ($what === 'surge') Settings::set('f.surge', '1'); elseif ($what === 'radius') Settings::set('search_radius_km', (string)min(15, Settings::num('search_radius_km') + 2)); else fail('bad_field', 422, ['field' => 'fix']); }
}
