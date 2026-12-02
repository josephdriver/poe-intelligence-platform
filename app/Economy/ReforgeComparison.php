<?php

namespace App\Economy;

use Illuminate\Support\Facades\DB;

final class ReforgeComparison
{
    public function forMarket(object $market): array
    {
        if ($market->source !== 'ggg-hourly') {
            return [];
        }
        $series = DB::table('quotes')->where((array) $market);
        $hour = (clone $series)->max('observed_at');
        $prefix = 'Metadata/Items/Currency/DistilledEmotion';
        $prices = (clone $series)->where('observed_at', $hour)->whereIn('item', array_map(fn ($n) => $prefix.$n, range(1, 10)))->pluck('price', 'item');
        $rows = [];
        for ($tier = 1; $tier < 10; $tier++) {
            $input = $prefix.$tier;
            $output = $prefix.($tier + 1);
            if (! $prices->has($input) || ! $prices->has($output)) {
                continue;
            }
            $model = app(ResearchModels::class)->craft(3 * $prices[$input], [[1, $prices[$output]]]);
            $rows[] = ['input' => $input, 'output' => $output, 'at' => $hour, 'cost' => $model['cost'], 'value' => $model['gross'], 'margin' => $model['net']];
        }

        return collect($rows)->sortByDesc('margin')->values()->all();
    }
}
