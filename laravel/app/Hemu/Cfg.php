<?php

namespace App\Hemu;

// src/config.js ning PHP nusxasi — bir xil muhit o'zgaruvchilari
class Cfg
{
    const DEV_SECRET = 'dev-secret-change-me';

    private static ?array $c = null;

    public static function env(string $k, $def = null)
    {
        $v = getenv($k);
        if ($v === false) $v = $_ENV[$k] ?? $_SERVER[$k] ?? null;
        return ($v === null || $v === false) ? $def : $v;
    }

    public static function all(): array
    {
        if (self::$c !== null) return self::$c;
        $e = fn ($k, $d = null) => self::env($k, $d);
        $nodeEnv = $e('NODE_ENV', 'development');
        $isDev = $nodeEnv !== 'production';
        $port = $e('PORT', '4700');
        $secret = $e('APP_SECRET', self::DEV_SECRET);
        if ($nodeEnv === 'production' && ($secret === self::DEV_SECRET || strlen($secret) < 32)) {
            throw new \RuntimeException('APP_SECRET kamida 32 belgili bo\'lishi shart');
        }
        $c = [
            'env' => $nodeEnv,
            'isTest' => $nodeEnv === 'test',
            'isProd' => $nodeEnv === 'production',
            'uploadDir' => $e('UPLOAD_DIR', base_path('../data/uploads')),
            'publicUrl' => rtrim((string) $e('PUBLIC_URL', ''), '/'),
            'secret' => $secret,
            'legacySecret' => self::DEV_SECRET,
            'otpDevEcho' => $e('OTP_DEV_ECHO') !== null ? $e('OTP_DEV_ECHO') === '1' : $isDev,
            'otpTestRegistration' => $e('OTP_TEST_REGISTRATION') === '1',
            'otpTtlSec' => 300,
            'sessionTtlDays' => (int) $e('SESSION_TTL_DAYS', 60),
            'staffSessionTtlDays' => (int) $e('STAFF_SESSION_TTL_DAYS', 7),
            'defaultLang' => $e('DEFAULT_LANG', 'uz'),
            'defaultCountry' => $e('DEFAULT_COUNTRY', 'UZ'),
            'autoApproveVerified' => $e('AUTO_APPROVE_VERIFIED') !== '0',
            'listingModeration' => $e('LISTING_MODERATION') === '1',
            'smsProvider' => $e('SMS_PROVIDER', 'log'),
            'eskiz' => ['email' => $e('ESKIZ_EMAIL', ''), 'password' => $e('ESKIZ_PASSWORD', ''), 'from' => $e('ESKIZ_FROM', '4546')],
            'siteUrl' => rtrim((string) ($e('SITE_URL') ?: $e('PUBLIC_URL') ?: "http://localhost:$port"), '/'),
            'paymentsDev' => $nodeEnv === 'test' ? true : ($e('PAYMENTS_DEV') !== null ? $e('PAYMENTS_DEV') === '1' : $isDev),
            'click' => ['serviceId' => $e('CLICK_SERVICE_ID', ''), 'merchantId' => $e('CLICK_MERCHANT_ID', ''), 'merchantUserId' => $e('CLICK_MERCHANT_USER_ID', ''), 'secretKey' => $e('CLICK_SECRET_KEY', '')],
            'payme' => ['merchantId' => $e('PAYME_MERCHANT_ID', ''), 'key' => $e('PAYME_KEY', ''), 'checkoutUrl' => $e('PAYME_CHECKOUT_URL', 'https://checkout.paycom.uz')],
            'prices' => [
                'promo' => ['top' => (float) $e('PRICE_TOP_USD', 5), 'highlight' => (float) $e('PRICE_HIGHLIGHT_USD', 3), 'combo' => (float) $e('PRICE_COMBO_USD', 7)],
                'promoDays' => (int) $e('PROMO_DAYS', 7),
                'plan' => ['business' => (float) $e('PRICE_BUSINESS_USD', 49)],
                'inspection' => (float) $e('PRICE_INSPECTION_USD', 25),
                'badge' => (float) $e('PRICE_BADGE_USD', 15),
                'store' => (float) $e('PRICE_STORE_USD', 25),
            ],
            'freeListingLimit' => (int) $e('FREE_LISTING_LIMIT', 10),
            'businessTopCredits' => (int) $e('BUSINESS_TOP_CREDITS', 3),
            'promoTop' => $e('PROMO_TOP') === '1',
            'escrowFeePct' => (float) $e('ESCROW_FEE_PCT', 1.5),
            'telegramToken' => $e('TELEGRAM_BOT_TOKEN', ''),
            'ratesUrl' => $e('RATES_URL', 'https://cbu.uz/uz/arkhiv-kursov-valyut/json/'),
            // settings.js standartlari
            'registrationOpen' => true,
            'requireCompanyDocs' => true,
            'announcement' => '',
            'announcementType' => 'info',
            'supportPhone' => '+998918041224',
            'mapProvider' => $e('MAP_PROVIDER', 'yandex'),
            'yandexMapsKey' => $e('YANDEX_MAPS_KEY', ''),
            'supportEmail' => '',
            'legalName' => '',
            'welcomeBonus' => ['enabled' => $e('WELCOME_BONUS') !== '0', 'amount' => (float) $e('WELCOME_BONUS_AMOUNT', 50000), 'currency' => $e('WELCOME_BONUS_CURRENCY', 'UZS')],
            'legalTin' => '',
            'legalAddress' => '',
            'adminTwoFactor' => $e('ADMIN_TWO_FACTOR') === '1',
            'backupTelegram' => $e('BACKUP_TELEGRAM') !== '0',
            'mailProvider' => $e('MAIL_PROVIDER') ?: ($e('SMTP_USER') ? 'smtp' : 'off'),
            'smtp' => ['host' => $e('SMTP_HOST', 'smtp.gmail.com'), 'port' => (int) $e('SMTP_PORT', 465), 'user' => $e('SMTP_USER', ''), 'pass' => $e('SMTP_PASS', ''), 'from' => $e('SMTP_FROM', 'HEMU.UZ')],
            'supportTelegram' => '',
            'manualPay' => ['card' => $e('MANUAL_PAY_CARD', ''), 'holder' => $e('MANUAL_PAY_HOLDER', ''), 'info' => ''],
            'googleVerification' => $e('GOOGLE_SITE_VERIFICATION', ''),
            'yandexVerification' => $e('YANDEX_VERIFICATION', ''),
        ];
        $c['payme']['testMode'] = $e('PAYME_TEST') === '1';
        $c['prices']['tier'] = ['vip' => 15, 'gold' => 10, 'premium' => 5];
        $c['prices']['promoCurrency'] = $e('PROMO_CURRENCY', 'USD');
        $c['prices']['tierDays'] = ['vip' => 7, 'gold' => 7, 'premium' => 7];
        self::$c = $c;
        Settings::overlay(self::$c);
        // Testlar: Node jarayonidagi config o'zgarishlari (test/_server.js setConfig) shu faylga yoziladi
        $tf = $nodeEnv === 'test' ? $e('HEMU_TEST_CFG') : null;
        if ($tf && is_file($tf)) foreach ((array) json_decode((string) file_get_contents($tf), true) as $k => $v) self::set($k, $v);
        return self::$c;
    }

    public static function set(string $key, $value): void
    {
        self::all();
        $ref = &self::$c;
        foreach (explode('.', $key) as $p) {
            if (!isset($ref[$p]) || !is_array($ref[$p])) $ref[$p] = $ref[$p] ?? [];
            $ref = &$ref[$p];
        }
        $ref = $value;
    }

    public static function reset(): void
    {
        self::$c = null;
    }

    public static function get(string $key, $def = null)
    {
        $v = self::all();
        foreach (explode('.', $key) as $p) {
            if (!is_array($v) || !array_key_exists($p, $v)) return $def;
            $v = $v[$p];
        }
        return $v;
    }
}
