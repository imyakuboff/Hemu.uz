<?php
declare(strict_types=1);
/** Hisobni to'ldirish: Payme (Merchant API) va Click (SHOP API) */
final class Pay {
    public static function start(string $owner, int $id, string $gw, int $sum): array {
        $ok = $gw === 'payme' ? Settings::get('payme_id') : Settings::get('click_service'); if ($ok === '') fail('pay_off');
        $p = Db::insert('payments', ['owner' => $owner, 'owner_id' => $id, 'gateway' => $gw, 'amount' => $sum]);
        $url = $gw === 'payme' ? 'https://checkout.paycom.uz/' . base64_encode('m=' . Settings::get('payme_id') . ";ac.order_id=$p;a=" . $sum * 100)
            : 'https://my.click.uz/services/pay?' . http_build_query(['service_id' => Settings::get('click_service'), 'merchant_id' => Settings::get('click_merchant'), 'amount' => $sum, 'transaction_param' => $p]);
        return ['id' => $p, 'url' => $url];
    }
    private static function paid(array $p): void { Ledger::add($p['owner'], (int)$p['owner_id'], (int)$p['amount'], 'topup', "pay:{$p['id']}", null, 'money', $p['gateway']); if ($p['owner'] === 'user') Notify::user((int)$p['owner_id'], 'Hisob to\'ldirildi', som((int)$p['amount'])); }
    public static function payme(): array {
        $b = json_decode(Http::raw(), true) ?: []; $id = $b['id'] ?? null; $pr = $b['params'] ?? [];
        $err = fn(int $c, string $m) => ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $c, 'message' => ['uz' => $m, 'ru' => $m, 'en' => $m]]];
        $key = Settings::get('payme_key'); $h = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if ($key === '' || !hash_equals('Basic ' . base64_encode("Paycom:$key"), $h)) return $err(-32504, 'Ruxsat yo\'q');
        return Db::tx(function () use ($b, $pr, $id, $err) {
            $ok = fn(array $r) => ['jsonrpc' => '2.0', 'id' => $id, 'result' => $r]; $ms = (int)(microtime(true) * 1000);
            $order = function () use ($pr) { return Db::one("SELECT * FROM payments WHERE id=? AND gateway='payme' FOR UPDATE", [(int)($pr['account']['order_id'] ?? 0)]); };
            $tx = fn() => Db::one("SELECT * FROM payments WHERE gateway='payme' AND ext_id=? FOR UPDATE", [(string)($pr['id'] ?? '')]);
            $state = fn($p) => $p['status'] === 'paid' ? 2 : ($p['status'] === 'cancelled' ? ($p['perform_ms'] ? -2 : -1) : 1);
            switch ($b['method'] ?? '') {
                case 'CheckPerformTransaction': $p = $order(); if (!$p || $p['status'] !== 'new') return $err(-31050, 'Buyurtma topilmadi'); if ((int)($pr['amount'] ?? 0) !== $p['amount'] * 100) return $err(-31001, 'Summa noto\'g\'ri'); return $ok(['allow' => true]);
                case 'CreateTransaction':
                    if ($p = $tx()) { if ($p['status'] !== 'pending') return $err(-31008, 'Bajarib bo\'lmaydi'); return $ok(['create_time' => $p['create_ms'], 'transaction' => (string)$p['id'], 'state' => 1]); }
                    $p = $order(); if (!$p || $p['status'] !== 'new') return $err(-31050, 'Buyurtma topilmadi'); if ((int)($pr['amount'] ?? 0) !== $p['amount'] * 100) return $err(-31001, 'Summa noto\'g\'ri');
                    Db::update('payments', ['status' => 'pending', 'ext_id' => (string)$pr['id'], 'create_ms' => $ms], 'id=?', [$p['id']]); return $ok(['create_time' => $ms, 'transaction' => (string)$p['id'], 'state' => 1]);
                case 'PerformTransaction': $p = $tx(); if (!$p) return $err(-31003, 'Tranzaksiya topilmadi'); if ($p['status'] === 'cancelled') return $err(-31008, 'Bekor qilingan');
                    if ($p['status'] === 'pending') { if ($ms - $p['create_ms'] > 43200000) { Db::update('payments', ['status' => 'cancelled', 'cancel_ms' => $ms, 'reason' => 4], 'id=?', [$p['id']]); return $err(-31008, 'Muddati o\'tgan'); } Db::update('payments', ['status' => 'paid', 'perform_ms' => $ms], 'id=?', [$p['id']]); $p['perform_ms'] = $ms; self::paid($p); }
                    return $ok(['transaction' => (string)$p['id'], 'perform_time' => $p['perform_ms'], 'state' => 2]);
                case 'CancelTransaction': $p = $tx(); if (!$p) return $err(-31003, 'Tranzaksiya topilmadi');
                    if ($p['status'] === 'paid') { if (Ledger::balance($p['owner'], (int)$p['owner_id']) < $p['amount']) return $err(-31007, 'Pul ishlatilgan, qaytarib bo\'lmaydi'); Ledger::add($p['owner'], (int)$p['owner_id'], -(int)$p['amount'], 'refund', "payback:{$p['id']}"); }
                    if ($p['status'] !== 'cancelled') { Db::update('payments', ['status' => 'cancelled', 'cancel_ms' => $ms, 'reason' => (int)($pr['reason'] ?? 0)], 'id=?', [$p['id']]); $p['cancel_ms'] = $ms; $p['status'] = 'cancelled'; }
                    return $ok(['transaction' => (string)$p['id'], 'cancel_time' => $p['cancel_ms'], 'state' => $state($p)]);
                case 'CheckTransaction': $p = $tx(); if (!$p) return $err(-31003, 'Tranzaksiya topilmadi'); return $ok(['create_time' => $p['create_ms'], 'perform_time' => $p['perform_ms'], 'cancel_time' => $p['cancel_ms'], 'transaction' => (string)$p['id'], 'state' => $state($p), 'reason' => $p['reason']]);
                case 'GetStatement': return $ok(['transactions' => array_map(fn($p) => ['id' => $p['ext_id'], 'time' => $p['create_ms'], 'amount' => $p['amount'] * 100, 'account' => ['order_id' => (string)$p['id']], 'create_time' => $p['create_ms'], 'perform_time' => $p['perform_ms'], 'cancel_time' => $p['cancel_ms'], 'transaction' => (string)$p['id'], 'state' => $state($p), 'reason' => $p['reason']], Db::all("SELECT * FROM payments WHERE gateway='payme' AND ext_id IS NOT NULL AND create_ms BETWEEN ? AND ?", [(int)($pr['from'] ?? 0), (int)($pr['to'] ?? 0)]))]);
            }
            return $err(-32601, 'Metod topilmadi');
        });
    }
    public static function click(): array {
        $b = $_POST; $g = fn($k) => (string)($b[$k] ?? ''); $act = $g('action');
        $sign = md5($g('click_trans_id') . $g('service_id') . Settings::get('click_key') . $g('merchant_trans_id') . ($act === '1' ? $g('merchant_prepare_id') : '') . $g('amount') . $act . $g('sign_time'));
        $out = fn(int $e, string $n, array $x = []) => ['click_trans_id' => $g('click_trans_id'), 'merchant_trans_id' => $g('merchant_trans_id'), 'error' => $e, 'error_note' => $n] + $x;
        if (Settings::get('click_key') === '' || !hash_equals($sign, $g('sign_string'))) return $out(-1, 'SIGN CHECK FAILED!');
        return Db::tx(function () use ($g, $act, $out) {
            $p = Db::one("SELECT * FROM payments WHERE id=? AND gateway='click' FOR UPDATE", [(int)$g('merchant_trans_id')]);
            if (!$p) return $out(-5, 'Order not found'); if (abs((float)$g('amount') - $p['amount']) > .01) return $out(-2, 'Incorrect amount');
            if ($p['status'] === 'paid') return $out(-4, 'Already paid'); if ($p['status'] === 'cancelled') return $out(-9, 'Cancelled');
            if ($act === '0') { Db::update('payments', ['status' => 'pending', 'ext_id' => $g('click_trans_id'), 'create_ms' => time() * 1000], 'id=?', [$p['id']]); return $out(0, 'Success', ['merchant_prepare_id' => $p['id']]); }
            if ($act !== '1') return $out(-3, 'Action not found'); if ($p['status'] !== 'pending' || (int)$g('merchant_prepare_id') !== (int)$p['id']) return $out(-6, 'Transaction not found');
            if ((int)$g('error') < 0) { Db::update('payments', ['status' => 'cancelled', 'cancel_ms' => time() * 1000], 'id=?', [$p['id']]); return $out(-9, 'Cancelled'); }
            Db::update('payments', ['status' => 'paid', 'perform_ms' => time() * 1000], 'id=?', [$p['id']]); self::paid($p); return $out(0, 'Success', ['merchant_confirm_id' => $p['id']]);
        });
    }
}
