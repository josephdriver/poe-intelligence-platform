<?php

namespace App\Economy;

use Illuminate\Support\Facades\DB;

final class ConversionAnalysis
{
    private const CURRENCIES = ['CurrencyAddModToRare', 'CurrencyCorrupt', 'CurrencyModValues', 'CurrencyRemoveMod', 'CurrencyRerollRare', 'CurrencyUpgradeMagicToRare', 'CurrencyUpgradeToRare'];

    public function capture(array $markets, string $league, string $end): void
    {
        $ids = array_map(fn ($name) => 'Metadata/Items/Currency/'.$name, self::CURRENCIES);
        $pairs = [];
        foreach ($markets as $m) {
            if (($m['league'] ?? null) !== $league) {
                continue;
            }
            $pair = $m['market_pair'] ?? [];
            if (count($pair) !== 2 || array_diff($pair, $ids)) {
                continue;
            }
            [$base,$quote] = $pair;
            $a = $m['volume_traded'][$base] ?? 0;
            $b = $m['volume_traded'][$quote] ?? 0;
            if (! is_int($a) || ! is_int($b) || min($a, $b) <= 0) {
                continue;
            }
            $pairs[] = ['league' => $league, 'observed_at' => $end, 'base' => $base, 'quote' => $quote, 'base_units' => $a, 'quote_units' => $b];
        }
        if ($pairs) {
            DB::table('exchange_pairs')->insertOrIgnore($pairs);
        }
    }

    public function compare(object $market, int $capital, float $slippage): array
    {
        if ($market->source !== 'ggg-hourly') {
            return [];
        }
        $hour = DB::table('quotes')->where((array) $market)->max('observed_at');
        $edges = [];
        foreach (DB::table('exchange_pairs')->where(['league' => $market->league, 'observed_at' => $hour])->get() as $pair) {
            $edges[] = ['from' => $pair->base, 'to' => $pair->quote, 'rate' => $pair->quote_units / $pair->base_units, 'capacity' => $pair->base_units, 'slippage' => $slippage];
            $edges[] = ['from' => $pair->quote, 'to' => $pair->base, 'rate' => $pair->base_units / $pair->quote_units, 'capacity' => $pair->quote_units, 'slippage' => $slippage];
        }
        $routes = app(ResearchModels::class)->cycles($edges, $market->denomination, $capital, true);

        return collect($routes)->sortByDesc('gross_after_slippage')->take(8)->values()->all();
    }
}
