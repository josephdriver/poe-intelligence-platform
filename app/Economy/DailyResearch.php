<?php

namespace App\Economy;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class DailyResearch
{
    /** Screen for sustained activity in two half-days ending at the latest observed hour. */
    public function commodities(string $league, string $unit, float $budget): array
    {
        $series = DB::table('quotes')->where(['league' => $league, 'denomination' => $unit, 'source' => 'ggg-hourly']);
        $end = (clone $series)->max('observed_at');
        if (! $end) {
            return ['end' => null, 'rows' => []];
        }
        $clock = CarbonImmutable::parse($end, 'UTC');
        $midpoint = $clock->subHours(12)->toDateTimeString();
        $groups = $series->whereBetween('observed_at', [$clock->subHours(23), $clock])->orderBy('observed_at')
            ->get(['item', 'price', 'volume', 'observed_at'])->groupBy('item');
        $rows = [];
        foreach ($groups as $item => $quotes) {
            $recent = $quotes->last();
            if ($recent->observed_at !== $end || $recent->price > $budget) {
                continue;
            }
            [$early,$late] = $quotes->partition(fn ($q) => $q->observed_at <= $midpoint);
            if (min($early->count(), $late->count()) < 8) {
                continue;
            }
            $prices = $quotes->pluck('price')->sort()->values();
            $lower = (float) $prices[(int) floor(($prices->count() - 1) * 0.25)];
            $upper = (float) $prices[(int) floor(($prices->count() - 1) * 0.75)];
            if ($lower <= 0 || $upper <= $lower) {
                continue;
            }
            $turnover = min($early->sum(fn ($q) => $q->price * $q->volume), $late->sum(fn ($q) => $q->price * $q->volume));
            $rows[] = ['item' => $item, 'last' => (float) $recent->price, 'low' => $lower, 'high' => $upper, 'early' => $early->sum('volume'),
                'late' => $late->sum('volume'), 'hours' => $quotes->count(), 'turnover' => $turnover];
        }

        return ['end' => $end, 'rows' => collect($rows)->sortByDesc('turnover')->take(20)->values()->all()];
    }

    public function uniques(string $league, string $unit, ?float $budget): array
    {
        $base = DB::table('quotes')->where(['source' => 'ninja-unique', 'league' => $league, 'denomination' => $unit]);
        $latest = (clone $base)->select('category')->selectRaw('MAX(observed_at) AS latest')->groupBy('category');
        $current = (clone $base)->joinSub($latest, 'snap', fn ($join) => $join->on('snap.category', '=', 'quotes.category')->on('snap.latest', '=', 'quotes.observed_at'))
            ->where('observed_at', '>=', now()->subHours(12))->where('listing_count', '>=', 5)
            ->when($budget !== null, fn ($q) => $q->where('price', '<=', $budget))
            ->orderByDesc('price')->get(['item', 'price', 'listing_count', 'observed_at', 'quotes.category']);
        $previous = (clone $base)->whereBetween('observed_at', [now()->subHours(42), now()->subHours(18)])
            ->orderByDesc('observed_at')->get(['item', 'price', 'listing_count', 'observed_at'])->groupBy('item');
        $reviews = [];
        foreach ($current as $row) {
            $end = CarbonImmutable::parse($row->observed_at, 'UTC');
            $prior = ($previous[$row->item] ?? collect())->first(fn ($q) => $q->observed_at <= $end->subHours(18)->toDateTimeString() && $q->observed_at >= $end->subHours(30)->toDateTimeString());
            if (! $prior || $prior->listing_count < 5 || $prior->price <= 0) {
                continue;
            }
            $drop = 100 * (1 - $row->price / $prior->price);
            if ($drop < 15) {
                continue;
            }
            $reviews[] = ['item' => $row->item, 'drop' => $drop, 'was' => $prior->price, 'now' => $row->price, 'before_count' => $prior->listing_count, 'count' => $row->listing_count, 'from' => $prior->observed_at, 'to' => $row->observed_at];
        }

        return ['prices' => $current->take(20), 'reviews' => collect($reviews)->sortByDesc('drop')->take(10)];
    }

    public function roundTrip(float $buy, float $sell, int $units, float $costs): array
    {
        $capital = $buy * $units;

        return ['capital' => $capital, 'proceeds' => $sell * $units, 'net' => ($sell - $buy) * $units - $costs, 'break_even' => $buy + $costs / $units];
    }
}
