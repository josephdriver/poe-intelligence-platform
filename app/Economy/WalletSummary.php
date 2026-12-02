<?php

namespace App\Economy;

use Illuminate\Support\Facades\DB;

final class WalletSummary
{
    public function forMarket(object $market, object $account): array
    {
        $positions = DB::table('signals')->join('quotes as q', 'q.id', '=', 'signals.quote_id')
            ->where(['q.league' => $market->league, 'q.source' => $market->source, 'q.denomination' => $market->denomination]);
        $reserved = (float) (clone $positions)->where('status', 'Queued')->sum('q.price');
        $invested = (float) (clone $positions)->join('trades', 'signal_id', '=', 'signals.id')->where(['status' => 'Executed', 'side' => 'buy'])->sum('amount');
        $limit = max(0, min($account->max_entry, $account->cash * $account->position_percent / 100, $account->cash - $reserved, $account->max_committed - $reserved - $invested));

        $scope = ['q.league' => $market->league, 'q.source' => $market->source, 'q.denomination' => $market->denomination];
        $lots = DB::table('stash_lots')->join('quotes as q', 'q.id', '=', 'stash_lots.quote_id')->where($scope);
        $sales = (clone $lots)->join('stash_sales', 'lot_id', '=', 'stash_lots.id');
        $knownSales = (clone $sales)->whereNotNull('unit_cost')->selectRaw('COALESCE(SUM(proceeds - stash_sales.quantity * unit_cost),0) as profit')->value('profit');
        $closed = (clone $positions)->join('trades', 'signal_id', '=', 'signals.id')->where('status', 'Closed')
            ->selectRaw("COALESCE(SUM(CASE WHEN side='sell' THEN amount ELSE -amount END),0) as profit")->value('profit');
        $units = (clone $lots)->where('remaining', '>', 0)->selectRaw('q.item as item, SUM(remaining) as units')->groupBy('q.item')->pluck('units', 'item')->all();
        foreach ((clone $positions)->where('status', 'Executed')->pluck('q.item') as $item) {
            $units[$item] = ($units[$item] ?? 0) + 1;
        }
        $holdings = 0;
        foreach ($units as $item => $quantity) {
            $latest = DB::table('quotes as q')->where($scope)->where('q.item', $item)->orderByDesc('observed_at')->value('price');
            $holdings += $quantity * $latest;
        }

        return ['rank_by' => $account->rank_by, 'minimum_units'=>$account->minimum_units, 'require_source'=>(bool)$account->require_source, 'reserved' => $reserved, 'invested' => $invested, 'entry_limit' => $limit, 'portfolio' => $account->cash + $holdings, 'known_realised' => $closed + $knownSales, 'unknown_cost_sales' => (clone $sales)->whereNull('unit_cost')->count()];
    }
}
