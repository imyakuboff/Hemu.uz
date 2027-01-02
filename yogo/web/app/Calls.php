<?php
declare(strict_types=1);
/** Qo'ng'iroqlar: dispetcher telefoni (Yogo Liniya ilovasi) panelga ulanadi. Ovoz telefonda qoladi, serverga faqat raqam va holat keladi */
final class Calls {
    /** Panelda ochilgan kod telefonga bir marta teriladi, o'rniga doimiy kalit beriladi */
    public static function code(int $line): string {
        $c = (string)random_int(10000000, 99999999); if (!Db::update('phone_lines', ['code' => hash('sha256', $c), 'code_at' => now()], 'id=?', [$line])) fail('not_found', 404); return $c;
    }
    public static function pair(string $code): array {
        Http::limit('linepair:' . Http::ip(), 10, 900); $h = hash('sha256', preg_replace('/\D/', '', $code)); $t = bin2hex(random_bytes(32));
        $l = Db::one('SELECT id,name FROM phone_lines WHERE code=? AND code_at>? AND active=1', [$h, now(-900)]) ?? fail('code_bad');
        if (!Db::update('phone_lines', ['code' => null, 'code_at' => null, 'token' => hash('sha256', $t), 'seen_at' => now()], 'id=? AND code=?', [$l['id'], $h])) fail('code_bad');
        return ['token' => $t, 'name' => $l['name']];
    }
    public static function line(): array {
        $h = $_SERVER['HTTP_AUTHORIZATION'] ?? ''; $t = str_starts_with($h, 'Bearer ') ? substr($h, 7) : '';
        return ($t === '' ? null : Db::one('SELECT * FROM phone_lines WHERE token=? AND active=1', [hash('sha256', $t)])) ?? fail('login', 401);
    }
    /** Telefon holati: ring | answered | ended. Javob berilmay tugasa — javobsiz */
    public static function event(array $l, string $state, string $phone): array {
        $id = (int)$l['id']; Http::limit("line:$id", 240, 600);
        return Db::tx(function () use ($id, $l, $state, $phone) {
            Db::one('SELECT id FROM phone_lines WHERE id=? FOR UPDATE', [$id]); Db::update('phone_lines', ['seen_at' => now()], 'id=?', [$id]);
            $c = Db::one("SELECT * FROM calls WHERE line_id=? AND status IN ('ring','answered') ORDER BY id DESC LIMIT 1", [$id]); $d = preg_replace('/[^\d+]/', '', $phone); $p = strlen($d) >= 9 ? Http::phone($d) : mb_substr($d, 0, 20);
            if ($state === 'ring') {
                // Android bitta qo'ng'iroq uchun ikki marta xabar beradi: avval raqamsiz, keyin raqam bilan
                if ($c && $c['status'] === 'ring' && $c['at'] > now(-60) && ($c['phone'] === '' || $c['phone'] === $p || $p === '')) { if ($c['phone'] === '' && $p !== '') Db::update('calls', ['phone' => $p], 'id=?', [$c['id']]); }
                else { if ($c) self::close($c); $c = ['id' => Db::insert('calls', ['line_id' => $id, 'user_id' => $l['user_id'], 'phone' => $p])]; }
            } elseif (!$c) return ['ok' => true];
            elseif ($state === 'answered') { if ($c['status'] === 'ring') Db::update('calls', ['status' => 'answered', 'answered_at' => now()], 'id=?', [$c['id']]); }
            else self::close($c);
            self::tell((int)$c['id']); return ['id' => (int)$c['id']];
        });
    }
    private static function close(array $c): void { Db::update('calls', ['status' => $c['status'] === 'ring' ? 'missed' : 'ended', 'ended_at' => now(), 'want' => 0], 'id=?', [$c['id']]); }
    private const SQL = 'SELECT c.*,l.name line,w.name operator,u.id client_id,u.name client,u.note FROM calls c JOIN phone_lines l ON l.id=c.line_id LEFT JOIN users w ON w.id=c.user_id LEFT JOIN users u ON u.phone=c.phone AND u.deleted_at IS NULL';
    public static function view(array $c): array {
        return ['id' => (int)$c['id'], 'phone' => $c['phone'], 'status' => $c['status'], 'line' => $c['line'], 'user_id' => $c['user_id'] ? (int)$c['user_id'] : null, 'operator' => $c['operator'], 'name' => (string)$c['client'], 'note' => (string)$c['note'], 'ride_id' => $c['ride_id'] ? (int)$c['ride_id'] : null, 'at' => $c['at'], 'secs' => $c['answered_at'] ? max(0, strtotime($c['ended_at'] ?? now()) - strtotime($c['answered_at'])) : 0];
    }
    private static function tell(int $id): void { Notify::later(function () use ($id) { Notify::push('staff', 'call', self::view(Db::one(self::SQL . ' WHERE c.id=?', [$id])) + ['last' => self::last($id)]); }); }
    /** Mijozning oxirgi buyurtmasi: bir bosishda takrorlash uchun */
    public static function last(int $call): ?array {
        $r = Db::one("SELECT r.* FROM calls c JOIN users u ON u.phone=c.phone JOIN rides r ON r.client_id=u.id WHERE c.id=? AND c.phone<>'' AND r.service IN ('taxi','intercity') ORDER BY r.id DESC LIMIT 1", [$call]); if (!$r) return null;
        $p = fn($k) => $r["{$k}_title"] === null ? null : ['title' => $r["{$k}_title"], 'lat' => (float)$r["{$k}_lat"], 'lng' => (float)$r["{$k}_lng"]];
        return ['id' => (int)$r['id'], 'status' => $r['status'], 'at' => $r['created_at'], 'class_id' => (int)$r['class_id'], 'from' => $p('from'), 'to' => $p('to')];
    }
    /** Paneldan «Javob berish»: telefon jiringlab turganda ilova buni so'rab turadi */
    public static function want(int $id): void { if (!Db::update('calls', ['want' => 1], "id=? AND status='ring'", [$id])) fail('call_over', 409); }
    public static function wanted(array $l): array { Db::update('phone_lines', ['seen_at' => now()], 'id=?', [$l['id']]); return ['answer' => (bool)Db::val("SELECT 1 FROM calls WHERE line_id=? AND status='ring' AND want=1 LIMIT 1", [$l['id']])]; }
    public static function list(string $q, string $st, int $days): array {
        $w = 'c.at>?'; $a = [now(-86400 * $days)]; if ($st !== '') { $w .= ' AND c.status=?'; $a[] = $st; } if ($q !== '') { $w .= ' AND (c.phone LIKE ? OR u.name LIKE ?)'; array_push($a, "%$q%", "%$q%"); }
        return array_map(self::view(...), Db::all(self::SQL . " WHERE $w ORDER BY c.id DESC LIMIT 300", $a));
    }
    public static function lines(): array { return Db::all('SELECT l.id,l.name,l.phone,l.user_id,l.active,l.seen_at,u.name operator,CASE WHEN l.token IS NULL THEN 0 ELSE 1 END paired,CASE WHEN l.token IS NOT NULL AND l.seen_at>? THEN 1 ELSE 0 END live FROM phone_lines l LEFT JOIN users u ON u.id=l.user_id ORDER BY l.active DESC,l.id', [now(-180)]); }
    /** Dispetcherlar kesimida: nechta qo'ng'iroq, nechta javobsiz, nechta buyurtma */
    public static function stats(int $days): array {
        return Db::all("SELECT COALESCE(u.name,l.name) name,COUNT(*) n,SUM(CASE WHEN c.status='missed' THEN 1 ELSE 0 END) missed,SUM(CASE WHEN c.ride_id IS NULL THEN 0 ELSE 1 END) orders FROM calls c JOIN phone_lines l ON l.id=c.line_id LEFT JOIN users u ON u.id=c.user_id WHERE c.at>? GROUP BY COALESCE(u.name,l.name) ORDER BY n DESC", [now(-86400 * $days)]);
    }
    /** Shu raqamdan kelgan oxirgi qo'ng'iroq yaratilgan buyurtmaga bog'lanadi */
    public static function ordered(string $phone, int $ride): void { if ($id = Db::val('SELECT id FROM calls WHERE phone=? AND at>? AND ride_id IS NULL ORDER BY id DESC LIMIT 1', [$phone, now(-3600)])) Db::update('calls', ['ride_id' => $ride], 'id=?', [$id]); }
    /** Aloqa uzilib qolgan qo'ng'iroqlar yopiladi, 90 kundan eskisi o'chiriladi */
    public static function cron(): int {
        $n = 0; foreach (Db::all("SELECT * FROM calls WHERE (status='ring' AND at<?) OR (status='answered' AND answered_at<?) LIMIT 100", [now(-150), now(-10800)]) as $c) { self::close($c); self::tell((int)$c['id']); $n++; }
        Db::run('DELETE FROM calls WHERE at<?', [now(-86400 * 90)]); return $n;
    }
}
