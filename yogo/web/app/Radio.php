<?php
declare(strict_types=1);
/** Ratsiya: dispetcher va haydovchilar qisqa ovozli xabar bilan gaplashadi. driver_id bo'sh — umumiy kanal, aks holda shaxsiy */
final class Radio {
    private const TYPES = ['audio/webm', 'video/webm', 'audio/ogg', 'application/ogg', 'video/ogg', 'audio/mp4', 'video/mp4', 'audio/x-m4a', 'audio/aac', 'audio/x-hx-aac-adts', 'audio/3gpp', 'video/3gpp'];
    public static function send(array $u, ?int $driver): array {
        Settings::need('radio'); $staff = $u['role'] === 'staff'; $f = $_FILES['file'] ?? null;
        if (!$staff && $driver === null && !(int)Settings::num('radio_talk')) fail('no_access', 403);
        if ($driver !== null && !Db::val('SELECT 1 FROM drivers WHERE user_id=?', [$driver])) fail('not_found', 404);
        Http::limit("radio:{$u['id']}", 20, 60); $secs = Http::int('secs', 1, (int)Settings::num('radio_secs') + 2);
        if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] < 200 || $f['size'] > 1500000 || !in_array((new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']), self::TYPES, true)) fail('bad_audio');
        $n = token(32) . '.aud'; if (!move_uploaded_file($f['tmp_name'], File::dir() . "/$n")) fail('bad_audio');
        $id = Db::insert('radio', ['user_id' => $u['id'], 'driver_id' => $driver, 'file' => $n, 'secs' => $secs]); $m = self::one($id);
        Notify::push('staff', 'radio', $m); Notify::push($driver === null ? 'role:driver' : "user:$driver", 'radio', $m); return $m;
    }
    private const SQL = "SELECT x.id,x.user_id,x.driver_id,x.secs,x.at,u.name,u.role='staff' staff FROM radio x JOIN users u ON u.id=x.user_id";
    private static function one(int $id): array { return Db::one(self::SQL . ' WHERE x.id=?', [$id]); }
    public static function list(?int $driver, bool $staff): array {
        Settings::need('radio'); [$w, $p] = $staff ? ($driver === null ? ['1=1', []] : ['x.driver_id=?', [$driver]]) : ['(x.driver_id IS NULL OR x.driver_id=?)', [$driver]];
        return array_reverse(Db::all(self::SQL . " WHERE $w ORDER BY x.id DESC LIMIT 40", $p));
    }
    /** @param ?int $driver null — xodim, hammasini eshitadi */
    public static function out(int $id, ?int $driver): never {
        $m = Db::one('SELECT file,driver_id FROM radio WHERE id=?', [$id]); if (!$m || ($driver !== null && $m['driver_id'] !== null && (int)$m['driver_id'] !== $driver)) fail('not_found', 404);
        $p = File::dir() . '/' . basename($m['file']); if (!is_file($p)) fail('not_found', 404);
        header('Content-Type: ' . str_replace('video/', 'audio/', (string)(new finfo(FILEINFO_MIME_TYPE))->file($p))); header('Content-Length: ' . filesize($p)); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, max-age=600'); readfile($p); exit;
    }
    /** Eski ovozlar belgilangan kundan keyin o'chadi */
    public static function clean(): int {
        $n = 0; foreach (Db::all('SELECT id,file FROM radio WHERE at<? LIMIT 200', [now(-86400 * max(1, (int)Settings::num('radio_days')))]) as $m) { @unlink(File::dir() . '/' . basename($m['file'])); Db::run('DELETE FROM radio WHERE id=?', [$m['id']]); $n++; } return $n;
    }
}
