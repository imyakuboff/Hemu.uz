<?php
declare(strict_types=1);
/** Telegram, WhatsApp va SMS uchun bitta suhbat: qayerdan → qayerga → narx → buyurtma → baho */
final class Bot {
    public static ?array $sent = null; // testlar uchun: massiv bo'lsa, xabar tashqariga ketmaydi
    public static function send(string $ch, string $chat, string $text, array $buttons = [], bool $askPhone = false): void {
        if (self::$sent !== null) { self::$sent[] = [$ch, $chat, $text]; return; }
        if ($ch === 'telegram' && ($t = Settings::get('tg_token'))) {
            $p = ['chat_id' => $chat, 'text' => $text];
            if ($askPhone) $p['reply_markup'] = ['keyboard' => [[['text' => '📱 Raqamni yuborish', 'request_contact' => true]]], 'resize_keyboard' => true, 'one_time_keyboard' => true];
            elseif ($buttons) $p['reply_markup'] = ['keyboard' => array_map(fn($b) => [['text' => $b]], $buttons), 'resize_keyboard' => true];
            else $p['reply_markup'] = ['remove_keyboard' => true];
            Http::fetch("https://api.telegram.org/bot$t/sendMessage", $p);
        } elseif ($ch === 'whatsapp' && ($t = Settings::get('wa_token'))) Http::fetch('https://graph.facebook.com/v21.0/' . rawurlencode(Settings::get('wa_phone_id')) . '/messages', ['messaging_product' => 'whatsapp', 'to' => $chat, 'type' => 'text', 'text' => ['body' => $text]], ["Authorization: Bearer $t"]);
        elseif ($ch === 'sms') Notify::sms($chat, $text);
    }
    private static function save(string $ch, string $chat, ?int $user, array $st): void { Db::run('REPLACE INTO bot_chats (channel,chat_id,user_id,state,updated_at) VALUES (?,?,?,?,?)', [$ch, $chat, $user, json_encode($st ?: new stdClass, JSON_UNESCAPED_UNICODE), now()]); }

    public static function handle(string $ch, string $chat, string $text, ?string $phone = null, ?array $loc = null, string $name = ''): void {
        if (!Settings::on($ch)) return;
        $c = Db::one('SELECT * FROM bot_chats WHERE channel=? AND chat_id=?', [$ch, $chat]); $st = $c ? (json_decode($c['state'], true) ?: []) : []; $uid = $c['user_id'] ?? null;
        $say = fn(string $m, array $b = []) => self::send($ch, $chat, $m, $b);
        if ($phone && !$uid) { $uid = Auth::byPhone(Http::phone($phone), $name); self::save($ch, $chat, $uid, $st); if ($ch === 'telegram') { $say("Rahmat! Endi qayerdan qayerga borishni yozing.\nMasalan: ertaga 8 da Chorsudan aeroportga"); return; } }
        if (!$uid) { self::send($ch, $chat, "Yogo'ga xush kelibsiz! Haydovchi siz bilan bog'lana olishi uchun raqamingizni yuboring.", [], true); self::save($ch, $chat, null, $st); return; }
        $uid = (int)$uid; $n = Geo::norm($text);
        try {
            $ride = Db::one("SELECT * FROM rides WHERE client_id=? AND status IN ('searching','accepted','arrived','started') AND source=? ORDER BY id DESC LIMIT 1", [$uid, $ch]);
            if (in_array($n, ['bekor', 'bekor qilish', 'отмена', 'cancel', 'stop'], true)) { if ($ride) { $r = Rides::cancel((int)$ride['id'], 'client', $uid, $ch); $say('Buyurtma bekor qilindi.' . ($r['fee'] ? ' Kech bekor qilish haqi: ' . som($r['fee']) : '')); } else $say('Yangi manzilni yozing.'); self::save($ch, $chat, $uid, []); return; }
            if ($ride) {
                if ($ride['driver_id'] && $text !== '') { Chat::post("ride:{$ride['id']}", $uid, $text); $say('Haydovchiga yetkazildi.'); }
                else $say("Mashina qidiryapmiz. Bekor qilish uchun «bekor» deb yozing.");
                return;
            }
            if (($st['step'] ?? '') === '' && preg_match('/^[1-5]$/', $n) && ($last = Db::one("SELECT r.id FROM rides r LEFT JOIN ratings g ON g.ride_id=r.id AND g.from_id=r.client_id WHERE r.client_id=? AND r.status='done' AND r.done_at>? AND g.ride_id IS NULL ORDER BY r.id DESC LIMIT 1", [$uid, now(-86400)]))) { Rides::rate((int)$last['id'], $uid, (int)$n, [], ''); $say('Rahmat, bahoyingiz qabul qilindi!'); return; }
            if (str_starts_with($n, '/start') || in_array($n, ['salom', 'привет', 'hi', 'yangi'], true)) { self::save($ch, $chat, $uid, ['step' => 'from']); $say("Qayerdan olib ketamiz? Yoki bir jumlada yozing: Chorsudan aeroportga"); return; }
            if (($st['step'] ?? '') === 'confirm') {
                $q = Db::one('SELECT data FROM quotes WHERE id=? AND expires_at>?', [$st['quote'], now()]);
                if (!$q) { $st = ['step' => 'to', 'from' => $st['from'], 'at' => $st['at'] ?? null]; $text = $st['to_text'] ?? $text; $say('Narx eskirdi, qayta yozing: qayerga?'); self::save($ch, $chat, $uid, $st); return; }
                $cls = json_decode($q['data'], true)['classes']; $i = preg_match('/^(\d+)/', $n, $m) ? (int)$m[1] : 0;
                if ($i >= 1 && $i <= count($cls)) { $r = Rides::create($uid, ['quote_id' => $st['quote'], 'class_id' => $cls[$i - 1]['class_id'], 'pay' => 'cash'], $ch); self::save($ch, $chat, $uid, []); $say("Buyurtma №{$r['id']} qabul qilindi: " . som($r['total']) . ($r['status'] === 'scheduled' ? ". Vaqtida mashina yuboramiz." : ". Mashina qidiryapmiz.") . "\nKuzatish: {$r['share_url']}"); return; }
                if ($i === 0 && $n === '0') { self::save($ch, $chat, $uid, ['step' => 'from']); $say('Qayerdan olib ketamiz?'); return; }
            }
            // Joylashuv yoki manzil
            if ($loc) { $p = Geo::reverse($loc[0], $loc[1]); if (($st['step'] ?? '') === 'to') $st['to'] = $p; else $st['from'] = $p; }
            elseif (($st['step'] ?? '') === 'from' && !str_contains($n, 'dan ') && !preg_match('/^(от|из|from) /u', $n)) $st['from'] = Geo::search($text)[0] ?? null;
            else {
                if (!Settings::on('phrase') && ($st['step'] ?? '') !== 'to') { $say('Qayerdan olib ketamiz?'); self::save($ch, $chat, $uid, ['step' => 'from']); return; }
                $p = Phrase::parse($text, $uid); $st['from'] = $p['from'] ?? $st['from'] ?? null; $st['to'] = $p['to']; $st['at'] = $p['at'] ?? $st['at'] ?? null;
            }
            foreach (['from' => 'Qayerdan olib ketamiz? Joylashuv yuborsangiz ham bo\'ladi.', 'to' => 'Qayerga boramiz?'] as $k => $ask) if (empty($st[$k])) { $st['step'] = $k; self::save($ch, $chat, $uid, $st); $say($ask); return; }
            $q = Fare::quote(['from' => $st['from'], 'to' => $st['to'], 'at' => $st['at'] ?? null], $uid);
            $st = ['step' => 'confirm', 'quote' => $q['quote_id'], 'from' => $st['from'], 'at' => $st['at'] ?? null];
            self::save($ch, $chat, $uid, $st);
            $l = array_map(fn($c, $i) => ($i + 1) . ". {$c['name']['uz']} — " . som($c['total']), $q['classes'], array_keys($q['classes']));
            $say("{$q['from']['title']} → {$q['to']['title']}\n{$q['km']} km, ~{$q['min']} daqiqa" . ($q['at'] ? "\nVaqti: " . gmdate('d.m H:i', strtotime($q['at'] . ' UTC') + 3600 * (int)Settings::get('tz_offset')) : '') . "\n\n" . implode("\n", $l) . "\n\nRaqamini yuboring. 0 — boshqa manzil.", $ch === 'telegram' ? [...$l, '0. Boshqa manzil'] : []);
        } catch (Fail $e) { $say(Lang::err($e->err, 'uz', $e->vars)); if (!in_array($e->err, ['no_money'], true)) self::save($ch, $chat, $uid, ['step' => 'from']); }
    }
    /** @param array $u Telegram update */
    public static function telegram(array $u): void {
        $m = $u['message'] ?? null; if (!$m || ($m['chat']['type'] ?? '') !== 'private') return;
        // Faqat o'z kontaktini qabul qilamiz, birovnikini emas
        $ph = isset($m['contact']) && ($m['contact']['user_id'] ?? 0) === ($m['from']['id'] ?? -1) ? $m['contact']['phone_number'] : null;
        self::handle('telegram', (string)$m['chat']['id'], (string)($m['text'] ?? ''), $ph, isset($m['location']) ? [$m['location']['latitude'], $m['location']['longitude']] : null, mb_substr((string)($m['from']['first_name'] ?? ''), 0, 80));
    }
    public static function whatsapp(array $b): void {
        foreach ($b['entry'] ?? [] as $e) foreach ($e['changes'] ?? [] as $c) foreach ($c['value']['messages'] ?? [] as $m)
            self::handle('whatsapp', (string)$m['from'], (string)($m['text']['body'] ?? ''), (string)$m['from'], isset($m['location']) ? [$m['location']['latitude'], $m['location']['longitude']] : null, mb_substr((string)($c['value']['contacts'][0]['profile']['name'] ?? ''), 0, 80));
    }
}
