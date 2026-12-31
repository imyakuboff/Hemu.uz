<?php
declare(strict_types=1);
/** Bitta jumladan buyurtma: «ertaga 8 da uydan aeroportga komfort, bolalar o'rindig'i bilan». Pullik AI kerak emas. uz / ru / en. */
final class Phrase {
    private const CLASSES = ['ekonom' => 'economy', 'эконом' => 'economy', 'economy' => 'economy', 'komfort' => 'comfort', 'комфорт' => 'comfort', 'comfort' => 'comfort', 'biznes' => 'business', 'бизнес' => 'business', 'business' => 'business', 'miniven' => 'minivan', 'минивэн' => 'minivan', 'minivan' => 'minivan'];
    private const OPTIONS = ['child' => '(?:bolalar|bola)\s+(?:orindigi|kreslosi)(?:\s+bilan)?|(?:с\s+)?детск\w+\s+кресл\w+|(?:with\s+)?(?:a\s+)?child\s+seat', 'pet' => '(?:hayvon|mushuk|it)\s+bilan|с\s+(?:животным|собакой|кошкой)|with\s+(?:a\s+)?(?:pet|dog|cat)', 'bags' => 'kop\s+yuk(?:\s+bilan)?|с\s+багажом|with\s+luggage'];
    public static function parse(string $raw, ?int $user): array {
        $s = ' ' . Geo::norm($raw) . ' '; $s = preg_replace('/[,;!?]+/u', ' ', $s); $s = preg_replace('/\.(?!\d)/u', ' ', $s);
        $out = ['class' => null, 'options' => [], 'at' => null, 'from' => null, 'to' => null];
        foreach (self::OPTIONS as $k => $re) $s = preg_replace_callback("/(?<=\s)(?:$re)(?=\s)/u", function () use (&$out, $k) { $out['options'][] = $k; return ' '; }, $s);
        foreach (self::CLASSES as $w => $c) $s = preg_replace_callback("/(?<=\s)$w(?:da)?(?=\s)/u", function () use (&$out, $c) { $out['class'] = $c; return ' '; }, $s);
        [$s, $out['at']] = self::time($s);
        $s = preg_replace('/(?<=\s)(?:menga|kerak|taksi|mashina|iltimos|bormoqchiman|boraman|borish|нужно|нужна|такси|машина|машину|пожалуйста|поехали|please|taxi|a|need|i|car)(?=\s)/u', ' ', $s);
        $s = trim(preg_replace('/\s+/u', ' ', $s)); $f = $t = null;
        if (preg_match('/^(?:от|из|с)\s+(.+?)\s+(?:до|в|на)\s+(.+)$/u', $s, $m) || preg_match('/^from\s+(.+?)\s+to\s+(.+)$/u', $s, $m)) [$f, $t] = [$m[1], $m[2]];
        elseif (preg_match('/^(.+?)dan\s+(.+?)(?:gacha|ga|ka|qa)?$/u', $s, $m)) [$f, $t] = [$m[1], $m[2]];
        elseif (preg_match('/^(?:до|в|на|to)\s+(.+)$/u', $s, $m)) $t = $m[1];
        elseif (preg_match('/^(.+?)(?:gacha|ga|ka|qa)$/u', $s, $m)) $t = $m[1];
        elseif ($s !== '') $t = $s;
        $out['from'] = $f !== null ? self::place($f, $user) : null; $out['to'] = $t !== null ? self::place($t, $user) : null;
        $out['missing'] = array_values(array_filter(['from', 'to'], fn($k) => $out[$k] === null)); $out['from_text'] = $f; $out['to_text'] = $t;
        return $out;
    }
    private static function place(string $w, ?int $user): ?array {
        $w = trim($w);
        foreach (['home' => '/^(uy|uyim|дома?|дому|home)$/u', 'work' => '/^(ish|ishxona|ishxonam|работ\w|work|office|офиса?)$/u'] as $k => $re)
            if (preg_match($re, $w)) { $p = $user ? Db::one('SELECT title,lat,lng FROM places WHERE user_id=? AND kind=?', [$user, $k]) : null; return $p ? ['title' => $p['title'], 'lat' => (float)$p['lat'], 'lng' => (float)$p['lng']] : null; }
        return Geo::search($w)[0] ?? null;
    }
    /** @return array{0:string,1:?string} qolgan matn va ISO vaqt (UTC) */
    private static function time(string $s): array {
        $tz = 3600 * (int)Settings::get('tz_offset'); $local = time() + $tz;
        if (preg_match('/(?<=\s)(?:(\d{1,3}|yarim|bir|ikki|uch)\s*(soat|daqiqa|minut)(?:dan)?\s+keyin|через\s+(?:(\d{1,3}|полчаса|час)\s*(час\w*|мин\w*)?)|in\s+(\d{1,3}|an|half\s+an)\s+(hours?|min\w*))(?=\s)/u', $s, $m)) {
            $n = $m[1] ?: ($m[3] ?? '') ?: ($m[5] ?? ''); $unit = $m[2] ?: ($m[4] ?? '') ?: ($m[6] ?? '');
            $k = ['yarim' => .5, 'bir' => 1, 'ikki' => 2, 'uch' => 3, 'полчаса' => .5, 'час' => 1, 'an' => 1, 'half an' => .5][$n] ?? (float)$n;
            return [str_replace($m[0], ' ', $s), gmdate('c', time() + (int)($k * (preg_match('/^(daq|min|мин)/u', $unit) ? 60 : 3600)))];
        }
        $day = null;
        if (preg_match('/(?<=\s)(bugun|сегодня|today|ertaga|завтра|tomorrow|indinga|послезавтра)(?=\s)/u', $s, $m)) { $day = ['bugun' => 0, 'сегодня' => 0, 'today' => 0, 'ertaga' => 1, 'завтра' => 1, 'tomorrow' => 1, 'indinga' => 2, 'послезавтра' => 2][$m[1]]; $s = str_replace($m[0], ' ', $s); }
        $part = null;
        if (preg_match('/(?<=\s)(ertalab|утра|утром|kechqurun|kechki|вечера|вечером|kunduzi|дня|днем|am|pm)(?=\s)/u', $s, $m)) { $part = in_array($m[1], ['ertalab', 'утра', 'утром', 'am'], true) ? 'am' : 'pm'; $s = str_replace($m[0], ' ', $s); }
        $h = null; $min = 0;
        if (preg_match('/(?<=\s)(?:(?:soat|в|к|at)\s+)?(\d{1,2})[:.](\d{2})\s*(?:da)?(?=\s)/u', $s, $m) || preg_match('/(?<=\s)soat\s+(\d{1,2})\s*(?:da)?(?=\s)/u', $s, $m) || preg_match('/(?<=\s)(\d{1,2})\s*da(?=\s)/u', $s, $m) || preg_match('/(?<=\s)(?:в|к|at)\s+(\d{1,2})(?:\s+час\w*)?(?=\s)/u', $s, $m) || ($part && preg_match('/(?<=\s)(\d{1,2})(?=\s)/u', $s, $m))) {
            $h = (int)$m[1]; $min = (int)($m[2] ?? 0); if ($h > 23 || $min > 59) return [$s, null];
            $s = preg_replace('/' . preg_quote($m[0], '/') . '/u', ' ', $s, 1); if ($part === 'pm' && $h < 12) $h += 12;
        }
        if ($h === null) { if ($day === null || $day === 0) return [$s, null]; $h = $part === 'pm' ? 18 : 9; }
        $t = gmmktime($h, $min, 0, (int)gmdate('n', $local), (int)gmdate('j', $local) + ($day ?? 0), (int)gmdate('Y', $local)) - $tz;
        if ($t < time() && $day === null) $t += 86400;
        return [$s, $t < time() ? null : gmdate('c', $t)];
    }
}
