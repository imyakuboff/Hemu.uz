<?php

namespace App\Hemu;

// src/lib/settings.js: admin paneldan o'zgartiriladigan sozlamalar (settings jadvali)
class Settings
{
    const DEFS = [
        ['prices.promo.top', 'number', 0, 1e9], ['prices.promo.highlight', 'number', 0, 1e9], ['prices.promo.combo', 'number', 0, 1e9],
        ['prices.promoDays', 'int', 1, 90], ['prices.plan.business', 'number', 0, 100000], ['prices.inspection', 'number', 0, 100000],
        ['prices.badge', 'number', 0, 100000], ['prices.store', 'number', 0, 100000],
        ['manualPay.card', 'string', 0, 40], ['manualPay.holder', 'string', 0, 80], ['manualPay.info', 'string', 0, 300],
        ['freeListingLimit', 'int', 0, 100000], ['businessTopCredits', 'int', 0, 1000], ['escrowFeePct', 'number', 0, 20],
        ['listingModeration', 'bool'], ['promoTop', 'bool'], ['autoApproveVerified', 'bool'], ['registrationOpen', 'bool'], ['requireCompanyDocs', 'bool'],
        ['announcement', 'string', 0, 500], ['announcementType', 'enum', ['info', 'warning', 'success']],
        ['supportPhone', 'string', 0, 30], ['supportTelegram', 'string', 0, 60], ['supportEmail', 'string', 0, 120],
        ['welcomeBonus.enabled', 'bool'], ['welcomeBonus.amount', 'number', 0, 1e9],
        ['welcomeBonus.currency', 'enum', ['UZS', 'USD', 'KZT', 'KGS', 'TJS', 'TMT', 'AFN', 'AZN', 'RUB']],
        ['legalName', 'string', 0, 200], ['legalTin', 'string', 0, 30], ['legalAddress', 'string', 0, 300],
        ['prices.promoCurrency', 'enum', ['UZS', 'USD', 'KZT', 'KGS', 'TJS', 'TMT', 'AFN', 'AZN', 'RUB']],
        ['prices.tier.vip', 'number', 0, 1e9], ['prices.tier.gold', 'number', 0, 1e9], ['prices.tier.premium', 'number', 0, 1e9],
        ['prices.tierDays.vip', 'int', 1, 365], ['prices.tierDays.gold', 'int', 1, 365], ['prices.tierDays.premium', 'int', 1, 365],
        ['siteUrl', 'string', 0, 200], ['otpDevEcho', 'bool'], ['otpTestRegistration', 'bool'], ['adminTwoFactor', 'bool'], ['backupTelegram', 'bool'],
        ['smsProvider', 'enum', ['log', 'eskiz']], ['eskiz.email', 'string', 0, 120], ['eskiz.password', 'secret', 0, 300], ['eskiz.from', 'string', 0, 20],
        ['mailProvider', 'enum', ['off', 'smtp']], ['smtp.host', 'string', 0, 120], ['smtp.port', 'int', 1, 65535], ['smtp.user', 'string', 0, 120],
        ['smtp.pass', 'secret', 0, 300], ['smtp.from', 'string', 0, 80],
        ['paymentsDev', 'bool'], ['click.serviceId', 'string', 0, 30], ['click.merchantId', 'string', 0, 30], ['click.merchantUserId', 'string', 0, 30],
        ['click.secretKey', 'secret', 0, 300], ['payme.merchantId', 'string', 0, 60], ['payme.key', 'secret', 0, 300], ['payme.testMode', 'bool'],
        ['googleVerification', 'string', 0, 120], ['yandexVerification', 'string', 0, 120], ['mapProvider', 'enum', ['yandex', 'osm']], ['yandexMapsKey', 'string', 0, 100],
    ];

    const MODERATOR_KEYS = '/^prices\.(tier|promo)/';

    public static function def(string $key): ?array
    {
        foreach (self::DEFS as $d) if ($d[0] === $key) return $d;
        return null;
    }

    public static function coerce(array $def, $raw)
    {
        [$key, $type] = $def;
        $a = $def[2] ?? null;
        $b = $def[3] ?? null;
        if ($type === 'bool') return $raw === true || $raw === 1 || $raw === '1' || $raw === 'true';
        if ($type === 'enum') {
            if (!in_array($raw, $a, true)) ApiError::fail(422, 'err.validation', [$key => 'invalid']);
            return $raw;
        }
        if ($type === 'string' || $type === 'secret') {
            $s = trim(Util::jsString($raw ?? ''));
            if (mb_strlen($s) > $b) ApiError::fail(422, 'err.validation', [$key => 'too_long']);
            return $s;
        }
        if (is_bool($raw) || is_array($raw) || !is_numeric(is_string($raw) ? trim($raw) : $raw)) ApiError::fail(422, 'err.validation', [$key => 'invalid']);
        $n = Util::num($raw + 0);
        if ($n < $a || $n > $b || ($type === 'int' && !is_int($n))) ApiError::fail(422, 'err.validation', [$key => 'invalid']);
        return $n;
    }

    // Cfg ustiga bazadagi qiymatlar
    public static function overlay(array &$c): void
    {
        try {
            $rows = Db::all('SELECT ' . self::q('key') . ', value FROM settings');
        } catch (\Throwable $e) {
            return;
        }
        foreach ($rows as $row) {
            $def = self::def($row['key']);
            if (!$def) continue;
            try {
                $v = self::coerce($def, json_decode($row['value'], true));
            } catch (\Throwable $e) {
                continue;
            }
            $ref = &$c;
            foreach (explode('.', $row['key']) as $p) { if (!isset($ref[$p])) $ref[$p] = null; $ref = &$ref[$p]; }
            $ref = $v;
            unset($ref);
        }
    }

    // "key" MySQL'da zaxiralangan so'z
    public static function q(string $col): string
    {
        return Db::isMysql() ? "`$col`" : "\"$col\"";
    }

    private static function mask($v): string
    {
        return $v ? '••••' . mb_substr((string) $v, -4) : '';
    }

    public static function all(?string $re = null): array
    {
        $out = [];
        foreach (self::DEFS as $d) {
            [$key, $type] = $d;
            if ($re && !preg_match($re, $key)) continue;
            $v = Cfg::get($key);
            $row = ['key' => $key, 'type' => $type, 'value' => $type === 'secret' ? self::mask($v) : $v];
            if ($type === 'secret') $row['set'] = (bool) $v;
            if ($type === 'enum') $row['values'] = $d[2];
            else { $row['min'] = $d[2] ?? null; $row['max'] = $d[3] ?? null; }
            $out[] = $row;
        }
        return $out;
    }

    public static function update($values): array
    {
        $changed = [];
        Db::tx(function () use ($values, &$changed) {
            foreach ((array) $values as $key => $raw) {
                $def = self::def($key);
                if (!$def) ApiError::fail(422, 'err.validation', [$key => 'unknown']);
                if ($def[1] === 'secret' && ($raw === null && false || $raw === '' || ($raw !== null && str_starts_with((string) $raw, '••••')))) continue;
                $v = $def[1] === 'secret' && $raw === null ? '' : self::coerce($def, $raw);
                $cur = Cfg::get($key);
                if ($v === $cur) continue;
                Db::upsert('settings', ['key' => $key, 'value' => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'updated_at' => Util::now()], ['key']);
                $changed[$key] = $def[1] === 'secret' ? ['from' => self::mask($cur), 'to' => self::mask($v)] : ['from' => $cur, 'to' => $v];
                Cfg::set($key, $v);
            }
        });
        return $changed;
    }

    public static function getRaw(string $key)
    {
        $v = Db::val('SELECT value FROM settings WHERE ' . self::q('key') . ' = ?', $key);
        return $v === null ? null : json_decode($v, true);
    }

    public static function setRaw(string $key, $value): void
    {
        Db::upsert('settings', ['key' => $key, 'value' => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'updated_at' => Util::now()], ['key']);
    }
}
