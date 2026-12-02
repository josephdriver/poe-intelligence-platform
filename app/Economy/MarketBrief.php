<?php

namespace App\Economy;

use Illuminate\Support\Facades\DB;

final class MarketBrief
{
    /** Current research queue. Prefer the most recent observation per item and strategy. */
    public function candidates(object $market, ?array $wallet, int $limit = 12): array
    {
        $quotes = DB::table('quotes')->where((array) $market);
        $latestHour = (clone $quotes)->max('observed_at');
        if (! $latestHour || now('UTC')->subHours(2)->gt($latestHour)) {
            return [];
        }
        $current = (clone $quotes)->where('observed_at', $latestHour)->pluck('price', 'item');
        $candidates = DB::table('signals')->join('quotes', 'quotes.id', '=', 'quote_id')->where((array) $market)
            ->whereIn('status', ['Available', 'Under validation'])->where('review_at', '>', now())
            ->where('observed_at', '>=', now('UTC')->subHours(2))->orderByDesc('observed_at')->orderByDesc('signals.id')
            ->get(['signals.id', 'quote_id', 'item', 'price', 'target', 'strategy', 'review_at', 'volume', 'observed_at', 'origin']);
        $rows = [];
        foreach ($candidates as $s) {
            $key = $s->strategy.'|'.$s->item;
            if (isset($rows[$key]) || ! $current->has($s->item) || $current[$s->item] > $s->price) {
                continue;
            }
            $rows[$key] = ['id' => $s->id, 'item' => $s->item, 'price' => (float) $s->price, 'target' => (float) $s->target, 'strategy' => $s->strategy, 'volume' => (float) $s->volume,
                'at' => $s->observed_at, 'expiry' => $s->review_at, 'gap' => 100 * ($s->target / $s->price - 1), 'affordable' => $wallet === null ? null : $s->price <= $wallet['entry_limit']];
        }

        return collect($rows)->sortBy([['affordable', 'desc'], ['gap', 'desc'], ['volume', 'desc']])->take($limit)->values()->all();
    }
}
