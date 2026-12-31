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

    public static function activePlan(int $userId): array
    {
        $p = Db::get('SELECT * FROM user_plans WHERE user_id = ? AND until > ?', $userId, Util::now());
        return $p ? ['plan' => $p['plan'], 'until' => $p['until'], 'top_credits' => (int) $p['top_credits']] : ['plan' => 'free', 'until' => null, 'top_credits' => 0];
    }

    const PROVIDER_IDS = ['click', 'payme', 'dev', 'balance', 'admin'];
    const MANUAL_PURPOSES = ['inspection', 'badge', 'store'];
    const TIERS = ['vip', 'gold', 'premium'];

    public static function chargeCurrency(string $provider, ?string $userCurrency): string
    {
        if ($provider === 'click' || $provider === 'payme') return 'UZS';
        return $userCurrency ?: 'USD';
    }

    public static function priceIn($usd, string $currency)
    {
        return Money::roundNice(Money::fromUsd($usd, $currency), $currency);
    }

    // o: purpose, refId, meta, usd, amount, currency, provider
    public static function create(array $user, array $o): array
    {
        $purpose = $o['purpose'];
        $provider = $o['provider'] ?? null;
        $site = Cfg::get('siteUrl');
        if ($provider === 'admin') {
            if (!in_array($purpose, self::MANUAL_PURPOSES, true)) ApiError::fail(422, 'err.not_configured', ['provider' => $provider]);
            $cur = ($o['currency'] ?? null) ?: ($user['currency'] ?: 'USD');
            $sum = array_key_exists('amount', $o) ? $o['amount'] : self::priceIn($o['usd'], $cur);
            $id = Db::insert('payments', ['user_id' => $user['id'], 'purpose' => $purpose, 'ref_id' => $o['refId'] ?? null, 'meta' => ($o['meta'] ?? []) + ['usd' => $o['usd'] ?? null], 'amount' => $sum, 'currency' => $cur, 'provider' => $provider]);
            return ['id' => $id, 'amount' => $sum, 'currency' => $cur, 'provider' => $provider, 'status' => 'pending', 'pay_url' => "$site/payments/$id"];
        }
        if (!in_array($provider, array_column(self::providers(), 'id'), true)) ApiError::fail(422, 'err.not_configured', ['provider' => $provider]);
        $cur = self::chargeCurrency($provider, ($o['currency'] ?? null) ?: $user['currency']);
        $sum = array_key_exists('amount', $o)
            ? ($cur === ($o['currency'] ?? null) ? $o['amount'] : Money::roundNice(Money::convert($o['amount'], $o['currency'], $cur), $cur))
            : self::priceIn($o['usd'], $cur);
        $meta = $o['meta'] ?? null;
        if ($provider === 'balance') {
            if ($purpose === 'topup') ApiError::fail(422, 'err.validation', ['provider' => 'invalid']);
            $id = Db::tx(function () use ($user, $purpose, $o, $meta, $sum, $cur, $provider) {
                $pid = Db::insert('payments', ['user_id' => $user['id'], 'purpose' => $purpose, 'ref_id' => $o['refId'] ?? null, 'meta' => $meta, 'amount' => $sum, 'currency' => $cur, 'provider' => $provider]);
                Wallet::change((int) $user['id'], -Money::toUsd($sum, $cur), 'spend', ['paymentId' => $pid, 'note' => "#$pid · $purpose", 'amount' => $sum, 'currency' => $cur, 'silent' => true]);
                return $pid;
            });
            self::markPaid($id, "wallet-$id");
            return ['id' => $id, 'amount' => $sum, 'currency' => $cur, 'provider' => $provider, 'status' => 'paid', 'pay_url' => "$site/payments/$id"];
        }
        $id = Db::insert('payments', ['user_id' => $user['id'], 'purpose' => $purpose, 'ref_id' => $o['refId'] ?? null, 'meta' => $meta, 'amount' => $sum, 'currency' => $cur, 'provider' => $provider]);
        return ['id' => $id, 'amount' => $sum, 'currency' => $cur, 'provider' => $provider, 'pay_url' => self::payUrl($id, $provider, (float) $sum)];
    }

    public static function payUrl(int $id, string $provider, float $amount): string
    {
        $back = Cfg::get('siteUrl') . "/payments/$id";
        if ($provider === 'click') {
            $q = ['service_id' => Cfg::get('click.serviceId'), 'merchant_id' => Cfg::get('click.merchantId'), 'amount' => number_format($amount, 2, '.', ''), 'transaction_param' => (string) $id, 'return_url' => $back];
            if (Cfg::get('click.merchantUserId')) $q['merchant_user_id'] = Cfg::get('click.merchantUserId');
            return 'https://my.click.uz/services/pay?' . http_build_query($q);
        }
        if ($provider === 'payme') {
            $params = 'm=' . Cfg::get('payme.merchantId') . ";ac.payment_id=$id;a=" . (int) Money::jsRound($amount * 100) . ";c=$back";
            $checkout = Cfg::get('payme.testMode') ? 'https://checkout.test.paycom.uz' : Cfg::get('payme.checkoutUrl');
            return "$checkout/" . base64_encode($params);
        }
        return $back;
    }

    public static function markPaid(int $paymentId, ?string $providerTx = null): ?array
    {
        $p = Db::get('SELECT * FROM payments WHERE id = ?', $paymentId);
        if (!$p || $p['status'] === 'paid') return $p;
        Db::tx(function () use ($p, $providerTx) {
            Db::run("UPDATE payments SET status = 'paid', paid_at = ?, provider_tx = COALESCE(?, provider_tx) WHERE id = ?", Util::now(), $providerTx, $p['id']);
            self::fulfill($p);
        });
        Notify::notify((int) $p['user_id'], 'payment_paid', ['purpose_key' => "pp.{$p['purpose']}", 'price_amount' => Util::num($p['amount']), 'price_currency' => $p['currency'], 'payment_id' => (int) $p['id']], "/payments/{$p['id']}");
        return Db::get('SELECT * FROM payments WHERE id = ?', $p['id']);
    }

    public static function fulfill(array $p): void
    {
        $meta = Http::parseJson($p['meta'], []) ?: [];
        $uid = (int) $p['user_id'];
        if ($p['purpose'] === 'promo') self::applyPromotion((int) $p['ref_id'], $meta['package'] ?? null, (int) $p['id']);
        if ($p['purpose'] === 'plan') self::applyPlan($uid, $meta['plan'] ?? 'business', (int) (($meta['months'] ?? null) ?: 1));
        if ($p['purpose'] === 'badge') self::applyBadge($uid, (int) (($meta['months'] ?? null) ?: 1));
        if ($p['purpose'] === 'store') Store::apply($uid, ($meta['months'] ?? null) ?: 1);
        if ($p['purpose'] === 'topup') Wallet::change($uid, Money::toUsd(Util::num($p['amount']), $p['currency']), 'topup', ['paymentId' => (int) $p['id'], 'note' => "#{$p['id']}", 'amount' => Util::num($p['amount']), 'currency' => $p['currency']]);
        if ($p['purpose'] === 'escrow') {
            $o = Db::get('SELECT * FROM orders WHERE id = ?', $p['ref_id']);
            if ($o) {
                Db::run("UPDATE orders SET escrow_status = 'held', payment_id = ? WHERE id = ?", $p['id'], $o['id']);
                Db::insert('order_events', ['order_id' => $o['id'], 'status' => $o['status'], 'actor_id' => $uid, 'note' => 'escrow:held']);
                Notify::notify((int) $o['seller_id'], 'escrow', ['number' => $o['number'], 'status_key' => 'es.held', 'order_id' => (int) $o['id']], '/my/orders?tab=sales');
            }
        }
        if ($p['purpose'] === 'inspection') {
            $i = Db::get('SELECT * FROM inspections WHERE id = ?', $p['ref_id']);
            if ($i) {
                Db::run("UPDATE inspections SET status = 'paid', payment_id = ? WHERE id = ?", $p['id'], $i['id']);
                foreach (Db::all("SELECT id FROM users WHERE role = 'admin'") as $a) {
                    Notify::notify((int) $a['id'], 'inspection_status', ['title' => Db::val('SELECT title FROM listings WHERE id = ?', $i['listing_id']), 'status_key' => 'is.paid'], '/admin');
                }
            }
        }
    }

    public static function applyTier(int $listingId, string $tier, int $days, ?int $paymentId = null): void
    {
        Db::insert('promotions', ['listing_id' => $listingId, 'package' => $tier, 'payment_id' => $paymentId, 'ends_at' => Util::now("+$days days")]);
        $l = Db::get('SELECT tier, tier_until FROM listings WHERE id = ?', $listingId);
        $base = $l && $l['tier'] === $tier && ($l['tier_until'] ?? '') > Util::now() ? $l['tier_until'] : null;
        Db::run('UPDATE listings SET tier_until = ?, tier = ?, bumped_at = ? WHERE id = ?', Util::extend($base, "+$days days"), $tier, Util::now(), $listingId);
    }

    public static function applyPromotion(int $listingId, ?string $pkg, ?int $paymentId = null): void
    {
        if (in_array($pkg, self::TIERS, true)) { self::applyTier($listingId, $pkg, (int) Cfg::get("prices.tierDays.$pkg"), $paymentId); return; }
        $days = (int) Cfg::get('prices.promoDays');
        Db::insert('promotions', ['listing_id' => $listingId, 'package' => $pkg, 'payment_id' => $paymentId, 'ends_at' => Util::now("+$days days")]);
        $l = Db::get('SELECT promoted_until, highlighted_until FROM listings WHERE id = ?', $listingId);
        if ($pkg === 'top' || $pkg === 'combo') Db::run('UPDATE listings SET promoted_until = ?, bumped_at = ? WHERE id = ?', Util::extend($l['promoted_until'] ?? null, "+$days days"), Util::now(), $listingId);
        if ($pkg === 'highlight' || $pkg === 'combo') Db::run('UPDATE listings SET highlighted_until = ? WHERE id = ?', Util::extend($l['highlighted_until'] ?? null, "+$days days"), $listingId);
    }

    public static function applyPlan(int $userId, string $plan, int $months): void
    {
        $cur = Db::get('SELECT * FROM user_plans WHERE user_id = ?', $userId);
        $until = Util::extend($cur['until'] ?? null, "+$months months");
        $credits = Cfg::get('businessTopCredits') * $months;
        if ($cur) Db::run('UPDATE user_plans SET plan = ?, until = ?, top_credits = top_credits + ? WHERE user_id = ?', $plan, $until, $credits, $userId);
        else Db::insert('user_plans', ['user_id' => $userId, 'plan' => $plan, 'until' => $until, 'top_credits' => $credits]);
    }

    public static function applyBadge(int $userId, int $months): void
    {
        $b = Db::val('SELECT badge_until FROM users WHERE id = ?', $userId);
        Db::run('UPDATE users SET badge_until = ? WHERE id = ?', Util::extend($b, '+' . ($months ?: 1) . ' months'), $userId);
    }

    public static function clickSign(array $b, $prepareId = ''): string
    {
        $g = fn ($k) => Util::jsString($b[$k] ?? '');
        return md5($g('click_trans_id') . $g('service_id') . Cfg::get('click.secretKey') . $g('merchant_trans_id') . $prepareId . $g('amount') . $g('action') . $g('sign_time'));
    }
}
