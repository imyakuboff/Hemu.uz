<?php

// Fon vazifalari (src/server.js startJobs). Serverda bitta cron qatori kifoya:
//   * * * * * cd /opt/hemu/laravel && php artisan schedule:run >> /dev/null 2>&1
// Har vazifa alohida jarayonda emas — yengil, ketma-ket; bir vaqtda ikki nusxa ishlamaydi (withoutOverlapping).
use App\Hemu\{Categories, Cfg, Feeds, Insights, Jobs, Money, Telegram};
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('hemu:expire', function () {
    $r = Jobs::expire();
    Jobs::cleanup();
    if ($r['listings']) $this->info("{$r['listings']} ta e'lon muddati tugab arxivlandi");
})->purpose("Muddati o'tgan e'lonlar, to'lovlar va eski ma'lumotlarni tozalash");

Artisan::command('hemu:care', function () {
    Jobs::escrowAutoComplete();
    Jobs::expiryReminders();
    Insights::weeklyReports();
})->purpose('Xavfsiz bitim avto-yakunlash, muddat eslatmalari, haftalik hisobotlar');

Artisan::command('hemu:backup', function () {
    $f = Jobs::backup();
    $this->info($f ? "Zaxira: $f" : 'Zaxira olinmadi');
})->purpose('Bazaning kunlik zaxira nusxasi');

Artisan::command('hemu:feeds', fn () => Feeds::runDue())->purpose('Diler fidlarini sinxronlash');
Artisan::command('hemu:indexnow', function () { $this->info(Jobs::indexNowAll() . ' ta manzil yuborildi'); })->purpose('IndexNow: barcha sahifalar');
Artisan::command('hemu:rates', function () { Money::syncFromCbu(); $this->info('Valyuta kurslari yangilandi'); })->purpose('CBU kurslari');
Artisan::command('hemu:sync', function () { Categories::syncCatalog(); $this->info('Katalog yangilandi'); })->purpose('Kategoriyalar katalogini bazaga yozish');

// Telegram bot: uzun so'rov (alohida doimiy jarayon — systemd/supervisor)
Artisan::command('hemu:telegram', function () {
    if (!Cfg::get('telegramToken')) { $this->warn('TELEGRAM_BOT_TOKEN yo\'q'); return; }
    $this->info('Telegram: @' . Telegram::username());
    while (true) {
        try { Telegram::poll(25); } catch (\Throwable $e) { $this->warn($e->getMessage()); sleep(5); }
    }
})->purpose('Telegram botni ishga tushirish');

Schedule::command('hemu:expire')->hourly()->withoutOverlapping();
Schedule::command('hemu:care')->hourlyAt(7)->withoutOverlapping();
Schedule::command('hemu:feeds')->hourlyAt(15)->withoutOverlapping(120);
if (Cfg::env('BACKUP_DISABLED') !== '1') Schedule::command('hemu:backup')->dailyAt('03:10')->withoutOverlapping();
Schedule::command('hemu:indexnow')->dailyAt('04:20');
if (Cfg::env('RATES_AUTO_SYNC') === '1') Schedule::command('hemu:rates')->everySixHours();

// Ko'chirish: eski SQLite bazadagi barcha ma'lumotlarni joriy bazaga (PostgreSQL/MySQL) o'tkazish.
// Avval: php artisan migrate --force. Jadval tuzilishi bir xil (migratsiya Node sxemasidan yasalgan).
Artisan::command('hemu:import-sqlite {file} {--fresh : Maqsad jadvallarni avval tozalash}', function (string $file) {
    if (!is_file($file)) { $this->error("Fayl yo'q: $file"); return 1; }
    $src = new \PDO('sqlite:' . $file);
    $src->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    $dst = \Illuminate\Support\Facades\DB::connection();
    $driver = $dst->getDriverName();
    $schema = \Illuminate\Support\Facades\Schema::getFacadeRoot();
    $tables = array_column($src->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' AND name NOT LIKE 'listings_fts%' ORDER BY name")->fetchAll(\PDO::FETCH_ASSOC), 'name');
    // Migratsiyada tashqi kalitlar yo'q; superuser bo'lsa baribir o'chiriladi (oddiy foydalanuvchiga ruxsat yo'q — shart emas)
    $replica = false;
    if ($driver === 'pgsql') { try { $dst->statement("SET session_replication_role = 'replica'"); $replica = true; } catch (\Throwable) {} }
    if ($driver === 'mysql') $dst->statement('SET FOREIGN_KEY_CHECKS = 0');
    $total = 0;
    foreach ($tables as $t) {
        if (!$schema->hasTable($t)) { $this->warn("o'tkazib yuborildi: $t (maqsadda yo'q)"); continue; }
        $cols = $schema->getColumnListing($t);
        if ($this->option('fresh')) $dst->table($t)->delete();
        $n = 0;
        $st = $src->query("SELECT * FROM \"$t\"");
        $batch = [];
        while ($row = $st->fetch(\PDO::FETCH_ASSOC)) {
            $batch[] = array_intersect_key($row, array_flip($cols));
            if (count($batch) >= 500) { $dst->table($t)->insert($batch); $n += count($batch); $batch = []; }
        }
        if ($batch) { $dst->table($t)->insert($batch); $n += count($batch); }
        // Avto-raqam (id) ketma-ketligini davom ettirish
        if ($driver === 'pgsql' && in_array('id', $cols, true) && $dst->selectOne("SELECT pg_get_serial_sequence('\"$t\"', 'id') AS s")->s) {
            $dst->statement("SELECT setval(pg_get_serial_sequence('\"$t\"', 'id'), COALESCE((SELECT MAX(id) FROM \"$t\"), 0) + 1, false)");
        }
        $total += $n;
        $this->line(sprintf('%-28s %8d', $t, $n));
    }
    if ($replica) $dst->statement("SET session_replication_role = 'origin'");
    if ($driver === 'mysql') $dst->statement('SET FOREIGN_KEY_CHECKS = 1');
    $this->info("Jami: $total qator");
})->purpose("SQLite bazadan ma'lumotlarni ko'chirish");

// Admin akkaunti (scripts/set-admin.js ning PHP nusxasi): ADMIN_LOGIN, ADMIN_PASSWORD muhitdan; parol hech qayerda chiqmaydi
Artisan::command('hemu:set-admin', function () {
    $login = trim((string) getenv('ADMIN_LOGIN'));
    $password = (string) getenv('ADMIN_PASSWORD');
    if ($login === '' || $password === '') { $this->line('skip: ADMIN_LOGIN/ADMIN_PASSWORD berilmagan'); return 0; }
    if (!preg_match(\App\Hemu\Users::USERNAME, $login)) { $this->line('XATO: login 3–32 belgi (harf, raqam, . _ -)'); return 1; }
    if (strlen($password) < 8) { $this->line('XATO: parol kamida 8 belgi'); return 1; }
    $u = \App\Hemu\Db::get('SELECT * FROM users WHERE LOWER(username) = LOWER(?)', $login);
    if (!$u) {
        for ($i = 1; $i < 100; $i++) { $phone = '+0000000000' . str_pad((string) $i, 2, '0', STR_PAD_LEFT); if (!\App\Hemu\Db::get('SELECT 1 FROM users WHERE phone = ?', $phone)) break; }
        $id = \App\Hemu\Db::insert('users', ['phone' => $phone, 'name' => 'Admin', 'username' => $login, 'role' => 'admin', 'country' => 'UZ', 'lang' => 'uz', 'currency' => 'UZS']);
        $u = \App\Hemu\Db::get('SELECT * FROM users WHERE id = ?', $id);
    }
    $changed = !\App\Hemu\Users::checkPassword($password, $u['password_hash']) || $u['role'] !== 'admin' || $u['blocked'];
    \App\Hemu\Db::run("UPDATE users SET role = 'admin', blocked = 0, username = ?, password_hash = ?, password_set_at = ? WHERE id = ?", $login, \App\Hemu\Users::hashPassword($password), \App\Hemu\Util::now(), $u['id']);
    if ($changed) \App\Hemu\Db::run('DELETE FROM sessions WHERE user_id = ?', $u['id']);
    $seed = \App\Hemu\Db::get('SELECT id FROM users WHERE phone = ? AND id != ? AND username IS NULL', '+998900000001', $u['id']);
    if ($seed) { \App\Hemu\Db::run("UPDATE users SET role = 'user', blocked = 1, password_hash = NULL WHERE id = ?", $seed['id']); \App\Hemu\Db::run('DELETE FROM sessions WHERE user_id = ?', $seed['id']); }
    $this->line("OK admin=$login (id {$u['id']})" . ($changed ? ', parol yangilandi' : '') . ($seed ? ', seed admin bloklandi' : ''));
})->purpose('Admin akkauntini login va parol bilan o\'rnatish');
