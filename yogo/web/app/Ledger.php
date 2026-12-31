<?php
declare(strict_types=1);
/** Yagona pul daftari. Balans faqat shu yerda o'zgaradi; $idem bir xil harakat ikki marta yozilmasligini kafolatlaydi. */
final class Ledger {
    public static function balance(string $owner, int $id, string $acc = 'money'): int { return (int)Db::val('SELECT amount FROM balances WHERE owner=? AND owner_id=? AND account=?', [$owner, $id, $acc]); }
    /** @param ?int $floor hisob shu qiymatdan pastga tushmasin (null — cheklovsiz) */
    public static function add(string $owner, int $id, int $sum, string $kind, ?string $idem = null, ?int $ride = null, string $acc = 'money', string $note = '', ?int $floor = null): bool {
        if ($sum === 0) return false;
        return Db::tx(function () use ($owner, $id, $sum, $kind, $idem, $ride, $acc, $note, $floor) {
            Db::run('INSERT IGNORE INTO balances (owner, owner_id, account) VALUES (?,?,?)', [$owner, $id, $acc]);
            $cur = (int)Db::val('SELECT amount FROM balances WHERE owner=? AND owner_id=? AND account=? FOR UPDATE', [$owner, $id, $acc]);
            if ($idem !== null && Db::val('SELECT 1 FROM ledger WHERE idem=?', [$idem])) return false;
            if ($floor !== null && $cur + $sum < $floor) fail('no_money');
            Db::insert('ledger', ['owner' => $owner, 'owner_id' => $id, 'account' => $acc, 'amount' => $sum, 'after_amount' => $cur + $sum, 'kind' => $kind, 'ride_id' => $ride, 'note' => $note, 'idem' => $idem]);
            Db::run('UPDATE balances SET amount=amount+? WHERE owner=? AND owner_id=? AND account=?', [$sum, $owner, $id, $acc]);
            return true;
        });
    }
    public static function history(string $owner, int $id, int $n = 50): array { return Db::all("SELECT id,account,amount,after_amount,kind,ride_id,note,at FROM ledger WHERE owner=? AND owner_id=? ORDER BY id DESC LIMIT $n", [$owner, $id]); }
}
