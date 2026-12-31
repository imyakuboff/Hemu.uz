<?php

namespace App\Hemu;

// src/lib/payments.js (bosqichma-bosqich to'ldiriladi)
class Payments
{
    public static function clickReady(): bool
    {
        return (bool) (Cfg::get('click.serviceId') && Cfg::get('click.merchantId') && Cfg::get('click.secretKey'));
    }

    public static function paymeReady(): bool
    {
        return (bool) (Cfg::get('payme.merchantId') && Cfg::get('payme.key'));
    }

    public static function providers(array $opts = []): array
    {
        $out = [];
        if (self::clickReady()) $out[] = ['id' => 'click', 'name' => 'Click', 'currencies' => ['UZS']];
        if (self::paymeReady()) $out[] = ['id' => 'payme', 'name' => 'Payme', 'currencies' => ['UZS']];
        if (Cfg::get('paymentsDev')) $out[] = ['id' => 'dev', 'name' => 'Test', 'currencies' => ['*']];
        if (empty($opts['topup'])) array_unshift($out, ['id' => 'balance', 'name' => 'Balance', 'currencies' => ['*']]);
        if (!empty($opts['manual']) && Cfg::get('manualPay.card')) {
            $m = ['id' => 'admin', 'name' => 'Admin', 'currencies' => ['*']];
            if (self::clickReady() || self::paymeReady()) $out[] = $m; else array_unshift($out, $m);
        }
        return $out;
    }
}
