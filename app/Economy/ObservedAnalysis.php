<?php

namespace App\Economy;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class ObservedAnalysis
{
    public function ingestHour(string $league, string $reference, CarbonImmutable $end, bool $live = false): void
    {
        $series = DB::table('quotes')->where(['source' => 'ggg-hourly', 'league' => $league, 'denomination' => $reference]);
        $decisionTime = $live ? now()->toImmutable() : $end;
        $budget = null;
        if ($live) {
            $market = (object) ['source' => 'ggg-hourly', 'league' => $league, 'denomination' => $reference];
            $wallet = DB::table('accounts')->where('league', PositionBook::accountKey($market))->lockForUpdate()->first();
            $budget = $wallet ? app(WalletSummary::class)->forMarket($market, $wallet)['entry_limit'] : 0;
        }
        foreach ((clone $series)->where('observed_at', $end)->get() as $q) {
            $prior = (clone $series)->where('item', $q->item)->where('observed_at', '>=', $end->subHours(24))->where('observed_at', '<', $end)->orderBy('observed_at')->pluck('price')->all();
            foreach (config('market.strategies') as $strategy) {
                $candidate = app($strategy)->detect($prior, $q->price, $q->volume);
                if (! $candidate) {
                    continue;
                }
                $expiry = $end->addHours(6);
                DB::table('signals')->insertOrIgnore($candidate + ['origin' => $live ? 'observed' : 'retrospective', 'detected_at' => $decisionTime, 'entry_budget' => $budget, 'quote_id' => $q->id, 'review_at' => $expiry, 'status' => $expiry->isPast() ? 'Expired' : 'Under validation']);
            }
        }
    }
}
