<?php
declare(strict_types=1);
final class Business {
    public static function company(int $user): ?array { return Db::one('SELECT * FROM companies WHERE owner_id=? ORDER BY id LIMIT 1', [$user]); }
    /** Xodim kompaniya hisobidan yura oladimi: holat, oylik va bir martalik limit, qoldiq (band safarlar ham hisobda) */
    public static function check(int $user, int $due, ?int $person): array {
        Settings::need('companies');
        $p = $person ? Db::one("SELECT p.*,c.status,c.credit_limit FROM company_people p JOIN companies c ON c.id=p.company_id WHERE p.id=? FOR UPDATE", [$person])
            : Db::one("SELECT p.*,c.status,c.credit_limit FROM company_people p JOIN companies c ON c.id=p.company_id WHERE p.user_id=? AND p.active=1 AND c.status='active' LIMIT 1 FOR UPDATE", [$user]);
        if (!$p || !$p['active'] || $p['status'] !== 'active') fail('no_company', 403);
        if ($p['ride_limit'] && $due > $p['ride_limit']) fail('company_limit');
        if ($p['month_limit'] && $due + self::spent((int)$p['id']) > $p['month_limit']) fail('company_limit');
        $open = (int)Db::val("SELECT COALESCE(SUM(price-discount-bonus_used),0) FROM rides WHERE company_id=? AND status IN ('scheduled','searching','accepted','arrived','started')", [$p['company_id']]);
        if (Ledger::balance('company', (int)$p['company_id']) + $p['credit_limit'] - $open < $due) fail('company_money');
        return $p;
    }
    public static function spent(int $person): int { return (int)Db::val("SELECT COALESCE(SUM(price+raised-discount-bonus_used),0) FROM rides WHERE company_person=? AND status NOT IN ('cancelled','no_car') AND created_at>=?", [$person, gmdate('Y-m-01')]); }
    public static function byKey(): array {
        Settings::need('company_api');
        $h = $_SERVER['HTTP_AUTHORIZATION'] ?? ''; if (!str_starts_with($h, 'Bearer ygk_')) fail('login', 401);
        $p = Db::one("SELECT p.*,c.owner_id,c.name AS company,c.status,c.credit_limit FROM company_people p JOIN companies c ON c.id=p.company_id WHERE p.key_hash=? AND p.active=1 AND c.status='active'", [hash('sha256', substr($h, 7))]) ?? fail('login', 401);
        Http::limit("api:{$p['id']}", 120, 60);
        return $p;
    }
    public static function order(array $r): array { $v = Rides::view($r, 'client'); $st = $v['status']; return ['id' => $v['id'], 'reference' => $r['reference'], 'status' => $st, 'from' => $v['from'], 'to' => $v['to'], 'at' => $v['at'], 'class' => $v['class']['code'], 'price' => $v['total'], 'driver' => $v['driver'] ?? null, 'track_url' => $v['share_url'], 'pin' => $v['pin']]; }
    public static function hook(int $company, int $ride): void {
        $c = Db::one('SELECT hook_url FROM companies WHERE id=?', [$company]); if (!$c || !$c['hook_url']) return;
        $o = self::order(Db::one('SELECT * FROM rides WHERE id=?', [$ride]));
        Db::insert('hook_queue', ['company_id' => $company, 'body' => json_encode(['event' => 'order.' . $o['status'], 'order' => $o], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'next_at' => now()]);
    }
    /** Webhook manzili ichki tarmoqqa qaratilmasin (SSRF). Tekshirilgan IP ga ulanamiz, DNS keyin almashtirilsa ham. */
    public static function safeIp(string $url): ?array {
        $p = parse_url($url); if (($p['scheme'] ?? '') !== 'https' || empty($p['host']) || isset($p['user'])) return null;
        $ip = filter_var($p['host'], FILTER_VALIDATE_IP) ? $p['host'] : gethostbyname($p['host']);
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) ? [$p['host'], $p['port'] ?? 443, $ip] : null;
    }
    public static function sendHooks(): int {
        $n = 0;
        foreach (Db::all('SELECT q.*,c.hook_url,c.hook_secret FROM hook_queue q JOIN companies c ON c.id=q.company_id WHERE q.done=0 AND q.next_at<=? ORDER BY q.id LIMIT 30', [now()]) as $q) {
            $ok = false;
            if ($q['hook_url'] && ($s = self::safeIp($q['hook_url']))) {
                $c = curl_init($q['hook_url']);
                curl_setopt_array($c, [CURLOPT_POSTFIELDS => $q['body'], CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_RESOLVE => ["{$s[0]}:{$s[1]}:{$s[2]}"], CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Yogo-Signature: sha256=' . hash_hmac('sha256', $q['body'], $q['hook_secret'])]]);
                curl_exec($c); $code = curl_getinfo($c, CURLINFO_HTTP_CODE); $ok = $code >= 200 && $code < 300; curl_close($c);
            }
            // 8 urinish, ikki sutkagacha cho'ziladi
            $wait = [60, 300, 900, 3600, 10800, 43200, 86400][$q['tries']] ?? null;
            Db::update('hook_queue', $ok || $wait === null ? ['done' => $ok ? 1 : 2, 'tries' => $q['tries'] + 1] : ['tries' => $q['tries'] + 1, 'next_at' => now($wait)], 'id=?', [$q['id']]); $n++;
        }
        return $n;
    }
}
