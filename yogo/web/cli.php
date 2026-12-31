<?php
declare(strict_types=1);
// php web/cli.php install | owner EMAIL ISM | demo | cron
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/app/boot.php';
switch ($argv[1] ?? '') {
    case 'install':
        if (!Db::val("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='settings'"))
            foreach (preg_split('/;\s*\n/', preg_replace('/^--.*$/m', '', file_get_contents(__DIR__ . '/../sql/schema.sql'))) as $q) if (trim($q) !== '') Db::pdo()->exec($q);
        Demo::seed(); echo "Baza tayyor\n"; break;
    case 'owner':
        $e = mb_strtolower($argv[2] ?? ''); if (!filter_var($e, FILTER_VALIDATE_EMAIL)) exit("Email kerak\n");
        $p = getenv('OWNER_PASSWORD') ?: ''; if ($p === '') { fwrite(STDERR, 'Parol (kamida 10 belgi): '); $p = trim((string)fgets(STDIN)); } if (mb_strlen($p) < 10) exit("Parol kamida 10 belgi\n");
        Db::insert('users', ['role' => 'staff', 'staff_role' => 'owner', 'email' => $e, 'name' => $argv[3] ?? 'Ega', 'pass_hash' => password_hash($p, PASSWORD_DEFAULT)]); echo "Ega yaratildi\n"; break;
    case 'demo': Demo::fill(); echo "Demo tayyor\n"; break;
    case 'cron': echo json_encode(Cron::run()), "\n"; break;
    default: echo "install | owner EMAIL ISM | demo | cron\n";
}
