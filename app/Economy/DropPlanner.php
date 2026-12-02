<?php

namespace App\Economy;

use Illuminate\Support\Facades\DB;

final class DropPlanner
{
    /** Compare disposal of the same unreserved units. Both paths must end in the same currency. */
    public function compare(object $quote, int $units, bool $bench): array
    {
        $scope = ['league' => $quote->league, 'source' => $quote->source, 'denomination' => $quote->denomination];
        $market = (object) $scope;
        $series = DB::table('quotes')->where($scope);
        $mark = (clone $series)->where('item', $quote->item)->latest('observed_at')->firstOrFail();
        $fresh = match ($quote->source) {
            'ggg-hourly', 'ninja-overview' => now()->subHours(2)->lte($mark->observed_at),
            'ninja-unique' => now()->subHours(12)->lte($mark->observed_at),
            default => false,
        };
        $plan = ['mark' => $mark, 'value' => $units * $mark->price, 'fresh' => $fresh, 'reforge' => null, 'routes' => [], 'direct' => null];
        if (! $units || ! $fresh || $quote->source !== 'ggg-hourly' || $mark->observed_at !== (clone $series)->max('observed_at')) {
            return $plan;
        }
        foreach (app(ReforgeComparison::class)->forMarket($market) as $recipe) {
            if ($recipe['input'] !== $quote->item) {
                continue;
            }
            $batches = intdiv($units, 3);
            $plan['reforge'] = ['bench' => $bench, 'batches' => $batches, 'left' => $units % 3, 'output' => $recipe['output'],
                'gain' => $batches * $recipe['margin'], 'break_even' => $recipe['cost']];
        }

        $edges = [];
        foreach (DB::table('exchange_pairs')->where(['league' => $quote->league, 'observed_at' => $mark->observed_at])->get() as $p) {
            $edges[$p->base][$p->quote] = [$p->base_units, $p->quote_units];
            $edges[$p->quote][$p->base] = [$p->quote_units, $p->base_units];
        }
        $start = $quote->item;
        $end = $quote->denomination;
        $direct = $this->received($units, $edges[$start][$end] ?? null);
        $plan['direct'] = $direct;
        if (! $direct) {
            return $plan;
        }
        foreach ($edges[$start] ?? [] as $via => $first) {
            if ($via === $end) {
                continue;
            }
            $middle = $this->received($units, $first);
            $out = $middle ? $this->received($middle, $edges[$via][$end] ?? null) : null;
            if ($out !== null && $out > $direct) {
                $plan['routes'][] = ['via' => $via, 'middle' => $middle, 'out' => $out, 'extra' => $out - $direct];
            }
        }
        $plan['routes'] = collect($plan['routes'])->sortByDesc('extra')->take(3)->values()->all();

        return $plan;
    }

    private function received(int $units, ?array $edge): ?int
    {
        if (! $edge || $units > $edge[0]) {
            return null;
        }

        return (int) floor($units * $edge[1] / $edge[0]);
    }
}
