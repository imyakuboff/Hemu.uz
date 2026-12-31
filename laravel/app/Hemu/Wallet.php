<?php

namespace App\Hemu;

// src/lib/wallet.js — ichki hamyon (USD da)
class Wallet
{
    const BONUS_PER_IP = 3;

    private static function round($n)
    {
        return Util::num(Money::jsRound($n * 10000) / 10000);
    }

    public static function balance(int $userId)
    {
        return Util::num(Db::val('SELECT balance_usd FROM users WHERE id = ?', $userId) ?: 0);
    }

    public static function change(int $userId, $amountUsd, string $kind, array $o = []): array
    {
        $usd = self::round($amountUsd);
        if (!$usd) ApiError::fail(422, 'err.validation', ['amount' => 'zero']);
        return Db::tx(function () use ($userId, $usd, $kind, $o) {
            $cur = self::balance($userId);
            $next = self::round($cur + $usd);
            if ($next < 0 && empty($o['allowNegative'])) ApiError::fail(402, 'err.insufficient_balance', ['balance_usd' => $cur]);
            Db::run('UPDATE users SET balance_usd = ? WHERE id = ?', $next, $userId);
            $id = Db::insert('wallet_tx', ['user_id' => $userId, 'amount_usd' => $usd, 'balance_after' => $next, 'kind' => $kind, 'note' => $o['note'] ?? null,
                'payment_id' => $o['paymentId'] ?? null, 'admin_id' => $o['adminId'] ?? null, 'amount' => $o['amount'] ?? null, 'currency' => $o['currency'] ?? null]);
            if (empty($o['silent'])) {
                $ucur = Db::val('SELECT currency FROM users WHERE id = ?', $userId) ?: 'USD';
                Notify::notify($userId, 'wallet', ['sign' => $usd > 0 ? '+' : '−', 'price_amount' => Money::roundNice(Money::fromUsd(abs($usd), $ucur), $ucur), 'price_currency' => $ucur, 'note' => $o['note'] ?? ''], '/payments');
            }
            return ['id' => $id, 'balance_usd' => $next];
        });
    }

    public static function welcomeBonus(int $userId, ?string $ip = null): ?array
    {
        $cfg = Cfg::get('welcomeBonus');
        if (empty($cfg['enabled']) || !($cfg['amount'] > 0)) return null;
        if (Db::get("SELECT 1 FROM wallet_tx WHERE user_id = ? AND kind = 'welcome'", $userId)) return null;
        if ($ip && !Cfg::get('isTest')) {
            $n = (int) Db::val("SELECT COUNT(DISTINCT w.user_id) FROM wallet_tx w WHERE w.kind = 'welcome' AND w.created_at > ? AND w.user_id IN (SELECT user_id FROM sessions WHERE ip = ?)", Util::now('-30 days'), $ip);
            if ($n >= self::BONUS_PER_IP) return null;
        }
        self::change($userId, Money::toUsd($cfg['amount'], $cfg['currency']), 'welcome', ['amount' => $cfg['amount'], 'currency' => $cfg['currency']]);
        return ['amount' => Util::num($cfg['amount']), 'currency' => $cfg['currency']];
    }

    public static function view(int $userId, string $currency, string $lang): array
    {
        $usd = self::balance($userId);
        $amount = Util::num(Money::jsRound(Money::fromUsd($usd, $currency) * 100) / 100);
        return ['balance_usd' => $usd, 'amount' => $amount, 'currency' => $currency, 'formatted' => Money::formatAmount($amount, $currency, $lang)];
    }

    public static function history(int $userId, int $limit = 50, int $offset = 0): array
    {
        return Db::all('SELECT * FROM wallet_tx WHERE user_id = ? ORDER BY id DESC LIMIT ? OFFSET ?', $userId, $limit, $offset);
    }
}
