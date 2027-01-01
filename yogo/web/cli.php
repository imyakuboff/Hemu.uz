<?php
declare(strict_types=1);
// php web/cli.php install | owner EMAIL ISM | password EMAIL | demo | cron
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/app/boot.php';
switch ($argv[1] ?? '') {
    case 'install':
        // Faqat yetishmagan jadvallar yaratiladi: mavjud baza ham yangilanadi, ma'lumotga tegilmaydi
        $has = array_map(fn($r) => array_values($r)[0], Db::all(Db::pg() ? "SELECT tablename FROM pg_tables WHERE schemaname='yogo'" : 'SHOW TABLES'));
        foreach (preg_split('/;\s*\n/', preg_replace('/^--.*$/m', '', file_get_contents(__DIR__ . '/../sql/' . (Db::pg() ? 'schema.pg.sql' : 'schema.sql')))) as $q) { if (trim($q) === '' || (preg_match('/CREATE (?:TABLE|INDEX ON) (\w+)/', $q, $m) && in_array($m[1], $has, true))) continue; Db::pdo()->exec($q); }
        // Eski bazada "go" hisobi yo'q bo'lsa qo'shiladi
        foreach (['balances', 'ledger'] as $t) if (!str_contains((string)Db::val(Db::pg() ? "SELECT pg_get_constraintdef(oid) FROM pg_constraint WHERE conname=? AND connamespace='yogo'::regnamespace" : "SELECT column_type FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name='account'", [Db::pg() ? "{$t}_account_check" : $t]), "'go'"))
            Db::pdo()->exec(Db::pg() ? "ALTER TABLE $t DROP CONSTRAINT {$t}_account_check, ADD CONSTRAINT {$t}_account_check CHECK (account IN ('money','bonus','go'))" : "ALTER TABLE $t MODIFY account ENUM('money','bonus','go') NOT NULL" . ($t === 'balances' ? " DEFAULT 'money'" : ''));
        // Yuk tashish: klass turi va xizmat ro'yxatiga "cargo" qo'shiladi
        foreach ([['classes', 'kind', ['taxi', 'courier', 'cargo']], ['rides', 'service', ['taxi', 'delivery', 'rental', 'intercity', 'return', 'cargo']]] as [$t, $c, $l]) { $in = "'" . implode("','", $l) . "'";
            if (!str_contains((string)Db::val(Db::pg() ? "SELECT pg_get_constraintdef(oid) FROM pg_constraint WHERE conname=? AND connamespace='yogo'::regnamespace" : "SELECT column_type FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name='$c'", [Db::pg() ? "{$t}_{$c}_check" : $t]), "'cargo'"))
                Db::pdo()->exec(Db::pg() ? "ALTER TABLE $t DROP CONSTRAINT IF EXISTS {$t}_{$c}_check, ADD CONSTRAINT {$t}_{$c}_check CHECK ($c IN ($in))" : "ALTER TABLE $t MODIFY $c ENUM($in) NOT NULL DEFAULT 'taxi'"); }
        // Kuryerlik yopilgan: liniyada qolganlar chiqariladi, yozuvlar saqlanadi
        Db::run("UPDATE drivers SET online=0 WHERE kind='courier' AND online=1 AND NOT EXISTS (SELECT 1 FROM rides r WHERE r.driver_id=drivers.user_id AND r.status IN ('accepted','arrived','started'))");
        Demo::seed(); Demo::cargo(); echo "Baza tayyor\n"; break;
    case 'owner':
        $e = mb_strtolower($argv[2] ?? ''); if (!filter_var($e, FILTER_VALIDATE_EMAIL)) exit("Email kerak\n");
        $p = getenv('OWNER_PASSWORD') ?: ''; if ($p === '') { fwrite(STDERR, 'Parol (kamida 10 belgi): '); $p = trim((string)fgets(STDIN)); } if (mb_strlen($p) < 10) exit("Parol kamida 10 belgi\n");
        Db::insert('users', ['role' => 'staff', 'staff_role' => 'owner', 'email' => $e, 'name' => $argv[3] ?? 'Ega', 'pass_hash' => password_hash($p, PASSWORD_DEFAULT)]); echo "Ega yaratildi\n"; break;
    case 'password':
        // Xodim parolini almashtiradi va uning eski seanslarini yopadi
        $p = getenv('OWNER_PASSWORD') ?: ''; if (mb_strlen($p) < 10) { fwrite(STDERR, "Parol kamida 10 belgi\n"); exit(1); }
        $id = Db::val("SELECT id FROM users WHERE email=? AND role='staff'", [mb_strtolower($argv[2] ?? '')]); if (!$id) { fwrite(STDERR, "Xodim topilmadi\n"); exit(1); }
        Db::update('users', ['pass_hash' => password_hash($p, PASSWORD_DEFAULT)], 'id=?', [$id]); Db::run('DELETE FROM sessions WHERE user_id=?', [$id]); Db::run('DELETE FROM rate_hits WHERE k=?', ['pass:' . mb_strtolower($argv[2])]); echo "Parol almashtirildi\n"; break;
    case 'fix-20270101':
        // Egasi so'ragan bir martalik ish: qarzi 175 680 bo'lgan yagona haydovchiga 5 000 000 va demo buyurtma
        $b = Db::all("SELECT b.owner_id FROM balances b JOIN drivers d ON d.user_id=b.owner_id WHERE b.owner='user' AND b.account='money' AND b.amount=-175680"); if (count($b) !== 1) { echo 'haydovchi aniqlanmadi: ', count($b), "\n"; exit(1); }
        $u = (int)$b[0]['owner_id']; echo 'balans: ', Ledger::add('user', $u, 5000000, 'manual', 'owner-topup-20270101', null, 'money', 'Hisob to\'ldirildi') && Ledger::balance('user', $u) === 4824320 ? 'tayyor' : 'XATO', "\n"; Notify::user($u, 'Hisobingiz to\'ldirildi', som(5000000));
        try { Demo::order($u); echo "demo buyurtma: yuborildi\n"; } catch (Fail $e) { echo 'demo buyurtma: ', $e->err, "\n"; } break;
    case 'demo': Demo::fill(); echo "Demo tayyor\n"; break;
    case 'radars': $r = (int)Db::val('SELECT COUNT(*) FROM radars') ? null : Radars::sync(); echo 'radarlar: ', (int)Db::val('SELECT COUNT(*) FROM radars WHERE active=1'), ', tezligi yozilgan: ', (int)Db::val('SELECT COUNT(*) FROM radars WHERE active=1 AND kmh>0'), "\n"; break;
    case 'cron': echo json_encode(Cron::run()), "\n"; break;
    default: echo "install | owner EMAIL ISM | password EMAIL | demo | cron\n";
}
