<?php

namespace App\Economy;

use Illuminate\Support\Facades\DB;

final class PracticeStash
{
    public const EXALT = 'Metadata/Items/Currency/CurrencyAddModToRare';

    public function evaluate(): array
    {
        $profile = json_decode(file_get_contents(database_path('fixtures/practice-stash.json')), true, flags: JSON_THROW_ON_ERROR);
        $league = config('market.league');
        $lots = [];
        $names = app(MarketNames::class)->all();
        foreach ($profile['lots'] as $lot) {
            $free = $lot['owned'] - $lot['keep'];
            $quote = $lot['key'] && $league ? DB::table('quotes')->where([
                'league' => $league, 'source' => 'ggg-hourly', 'denomination' => self::EXALT,
                'item' => 'Metadata/Items/Currency/'.$lot['key'],
            ])->latest('observed_at')->first() : null;
            $plan = $quote ? app(DropPlanner::class)->compare($quote, $free, $profile['bench']) : null;
            $minimum = $profile['minimum_extra_for_another_step'];
            $action = match (true) {
                $free === 0 => 'Keep for your next session.',
                ! $lot['key'] => 'Compare the rolls with your equipped bow and similar listings before pricing.',
                ! $plan => 'No observed Exalted Orb price for this item and league.',
                ! $plan['fresh'] => 'Wait for a fresh market observation.',
                ($plan['routes'][0]['extra'] ?? 0) >= $minimum => 'Check both exchange legs, whole quantities and gold before considering a swap.',
                ($plan['reforge']['gain'] ?? 0) >= $minimum => 'Check the output bid and bench recipe before using your surplus.',
                $plan['value'] < $minimum => 'Keep the surplus together for a later session. Its gross value is below your effort threshold.',
                default => 'Check the in-game bid and gold cost for the surplus stack.',
            };
            $route = $plan['routes'][0] ?? null;
            if ($route) {
                $route['via_name'] = $names[$route['via']] ?? $route['via'];
            }
            $lots[] = $lot + ['free' => $free, 'action' => $action, 'quote_id' => $quote?->id,
                'observed_at' => $plan['mark']->observed_at ?? null, 'surplus_mark' => $plan['value'] ?? null,
                'historical_direct' => $plan['direct'] ?? null, 'route' => $route,
                'reforge' => $plan['reforge'] ?? null, 'fresh' => $plan['fresh'] ?? false];
        }
        unset($profile['lots']);
        return ['profile' => $profile, 'league' => $league, 'source' => 'ggg-hourly',
            'route_review' => app(PracticeRouteReview::class)->sessions((string) $league),
            'available' => $profile['cash'] - $profile['upgrade_reserve'],
            'max_entry' => min($profile['entry_limit'], $profile['cash'] - $profile['upgrade_reserve']),
            'lots' => collect($lots)->sortByDesc(fn ($lot) => $lot['fresh'] ? $lot['surplus_mark'] : -1)->values()->all()];
    }
}
