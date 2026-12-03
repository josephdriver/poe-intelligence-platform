<?php

namespace App\Economy;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class StashSales
{
    public function record(int $id, array $sale): void
    {
        DB::transaction(function () use ($sale, $id) {
            $lot = DB::table('stash_lots')->where('id', $id)->lockForUpdate()->firstOrFail();
            if (DB::table('stash_sales')->where('receipt', $sale['receipt'])->exists()) {
                return;
            }
            if ($sale['quantity'] > $lot->remaining) {
                throw ValidationException::withMessages(['quantity' => 'Sale exceeds remaining units.']);
            }
            $quote = DB::table('quotes')->where('id', $lot->quote_id)->first();
            $wallet = PositionBook::accountKey($quote);
            DB::table('accounts')->insertOrIgnore(['league' => $wallet, 'cash' => 0, 'max_entry' => 0, 'max_committed' => 0, 'level' => 1]);
            DB::table('stash_sales')->insert($sale + ['lot_id' => $id, 'recorded_at' => now()]);
            DB::table('stash_lots')->where('id', $id)->decrement('remaining', $sale['quantity']);
            PositionBook::adjustCash($wallet, (float) $sale['proceeds']);
        });
    }
}
