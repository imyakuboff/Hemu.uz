<?php

namespace App\Hemu;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http as H;

// src/lib/sms.js — SMS (Eskiz.uz yoki jurnal)
class Sms
{
    const ESKIZ = 'https://notify.eskiz.uz/api';

    private static function credKey(): string
    {
        return sha1(Cfg::get('eskiz.email') . "\n" . Cfg::get('eskiz.password'));
    }

    private static function login(): string
    {
        $e = Cfg::get('eskiz');
        if (!$e['email'] || !$e['password']) throw new \RuntimeException('Eskiz: email yoki parol kiritilmagan');
        $r = H::timeout(15)->asMultipart()->post(self::ESKIZ . '/auth/login', ['email' => $e['email'], 'password' => $e['password']]);
        $tk = $r->json('data.token');
        if (!$r->successful() || !$tk) throw new \RuntimeException('Eskiz login: ' . ($r->json('message') ?: $r->status()));
        Cache::put('eskiz:token:' . self::credKey(), $tk, 86400 * 25);
        return $tk;
    }

    private static function eskiz(string $method, string $path, array $data = []): array
    {
        $tk = Cache::get('eskiz:token:' . self::credKey()) ?: self::login();
        $go = fn ($t) => $method === 'GET'
            ? H::timeout(15)->withToken($t)->get(self::ESKIZ . $path)
            : H::timeout(15)->withToken($t)->asMultipart()->post(self::ESKIZ . $path, $data);
        $r = $go($tk);
        if ($r->status() === 401) $r = $go(self::login());
        $j = $r->json() ?? [];
        if (!$r->successful() || ($j['status'] ?? null) === 'error') throw new \RuntimeException('Eskiz: ' . (($j['message'] ?? null) ?: $r->status()));
        return $j;
    }

    private static function hemuTemplate(string $text): string
    {
        if (!preg_match('/\b\d{4,6}\b/', $text, $m)) return $text;
        return "HEMU.UZ saytiga kirish uchun tasdiqlash kodi: {$m[0]} Kodni hech kimga bermang!";
    }

    private static function fallbackTemplate(string $text): string
    {
        if (!preg_match('/\b\d{4,6}\b/', $text, $m)) return $text;
        if (preg_match('/[а-яё]/iu', $text)) return "Код подтверждения для входа в Movex GO: {$m[0]} Никому не сообщайте.";
        return "Movex GO ilovasiga kirish uchun tasdiqlash kodi: {$m[0]} Kodni hech kimga bermang!";
    }

    private static function eskizSend(string $phone, string $text): array
    {
        $digits = preg_replace('/\D/', '', $phone);
        if (!preg_match('/^998\d{9}$/', $digits)) throw new \RuntimeException('Eskiz: faqat +998 raqamlarga yuboradi');
        $send = fn ($msg) => self::eskiz('POST', '/message/sms/send', ['mobile_phone' => $digits, 'message' => $msg, 'from' => Cfg::get('eskiz.from') ?: '4546']);
        try {
            $j = $send(self::hemuTemplate($text));
            return ['ok' => true, 'provider' => 'eskiz', 'id' => $j['id'] ?? null];
        } catch (\RuntimeException $e) {
            $m = $e->getMessage();
            if (str_contains($m, 'модерац') || str_contains($m, 'moderats')) {
                $j = $send(self::fallbackTemplate($text));
                return ['ok' => true, 'provider' => 'eskiz', 'id' => $j['id'] ?? null, 'fallback' => true];
            }
            throw $e;
        }
    }

    public static function balance()
    {
        $j = self::eskiz('GET', '/user/get-limit');
        return $j['data']['balance'] ?? $j['balance'] ?? null;
    }

    private static function log(string $phone, string $provider, bool $ok, ?string $error = null): void
    {
        try {
            Db::insert('sms_log', ['phone' => preg_replace('/(\d{3})\d{4}(\d{2})$/', '$1****$2', $phone), 'provider' => $provider, 'ok' => $ok ? 1 : 0, 'error' => $error ? mb_substr($error, 0, 300) : null]);
        } catch (\Throwable $e) {}
    }

    public static function send(string $phone, string $text): array
    {
        $provider = Cfg::get('isTest') ? 'log' : Cfg::get('smsProvider');
        if ($provider === 'log') {
            if (!Cfg::get('isTest')) logger()->info("[sms] $phone: $text");
            self::log($phone, 'log', true);
            return ['ok' => true, 'provider' => 'log'];
        }
        try {
            if ($provider !== 'eskiz') throw new \RuntimeException("SMS provayder sozlanmagan: $provider");
            $r = self::eskizSend($phone, $text);
            self::log($phone, $provider, true);
            return $r;
        } catch (\Throwable $e) {
            self::log($phone, $provider, false, $e->getMessage());
            if (Cache::add('sms:alert', 1, 6 * 3600)) {
                foreach (Db::all("SELECT id FROM users WHERE role = 'admin' AND blocked = 0") as $a) {
                    Notify::notify((int) $a['id'], 'system_alert', ['text' => 'SMS: ' . mb_substr($e->getMessage(), 0, 200)], '/admin/integrations');
                }
            }
            throw $e;
        }
    }
}
