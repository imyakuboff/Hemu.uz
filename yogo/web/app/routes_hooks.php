<?php
declare(strict_types=1);
// Tashqi xizmatlar (Telegram, WhatsApp, SMS, Payme, Click) va Go xizmati. Javoblar shu xizmatlar kutgan ko'rinishda.
$raw = function (array $d): never { Http::json($d); exit; };
$inner = function (): void { if (strlen(env('INTERNAL_SECRET')) < 32 || !hash_equals(env('INTERNAL_SECRET'), $_SERVER['HTTP_X_INTERNAL'] ?? '')) fail('no_access', 403); };
Http::on('POST', '/api/hook/telegram', function () { $s = Settings::get('tg_secret'); if ($s === '' || !hash_equals($s, $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '')) fail('no_access', 403); Bot::telegram(Http::body()); return true; });
Http::on('GET', '/api/hook/whatsapp', function () { $v = Settings::get('wa_verify'); if ($v === '' || !hash_equals($v, (string)($_GET['hub_verify_token'] ?? ''))) fail('no_access', 403); header('Content-Type: text/plain'); echo preg_replace('/\D/', '', (string)($_GET['hub_challenge'] ?? '')); exit; });
Http::on('POST', '/api/hook/whatsapp', function () { $k = Settings::get('wa_app_secret'); if ($k === '' || !hash_equals('sha256=' . hash_hmac('sha256', Http::raw(), $k), $_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '')) fail('no_access', 403); Bot::whatsapp(Http::body()); return true; });
Http::on('POST', '/api/hook/sms', function () { $k = Settings::get('sms_in_secret'); if ($k === '' || !hash_equals($k, (string)($_GET['key'] ?? ''))) fail('no_access', 403); $p = Http::phone(Http::str('from', 30, true)); Http::limit("smsin:$p", 20, 3600); Bot::handle('sms', $p, Http::str('text', 500), $p); return true; });
Http::on('POST', '/api/hook/payme', fn() => $raw(Pay::payme()));
Http::on('POST', '/api/hook/click', fn() => $raw(Pay::click()));
Http::on('POST', '/api/internal/cron', function () use ($inner) { $inner(); return Cron::run(); });
