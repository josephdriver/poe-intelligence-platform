<?php

namespace App\Economy;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class TownCompanion
{
    private const URL = 'https://poe.ninja/poe1/api/economy/exchange/current/overview';

    /** Operator-initiated. Never called by a webhook or scheduler. */
    public function capture(string $league, string $kind): int
    {
        if ($league !== config('build_companion.poe1.league') || ! in_array($kind, ['Currency','Essence'], true)) {
            throw new RuntimeException('Select the configured PoE 1 league and Currency or Essence.');
        }
        $source = self::URL.'?'.http_build_query(compact('league') + ['type' => $kind]);
        $response = Http::acceptJson()->withoutRedirecting()->timeout(6)->get($source)->throw();
        $primary = $response->json('core.primary');
        if ($primary !== 'chaos' || ! is_array($response->json('items')) || ! is_array($response->json('lines'))) {
            throw new RuntimeException('Unrecognised public market data or denomination.');
        }
        $rows = [];
        $names = collect($response->json('items'))->pluck('name','id');
        $at = now('UTC')->startOfMinute()->subSeconds(max(0, (int) $response->header('Age')));
        foreach ($response->json('lines') as $line) {
            $name = $names[$line['id'] ?? ''] ?? null;
            if (! is_string($name) || ! preg_match("/^[a-zA-Z0-9 '’()-]{1,100}$/uD", $name)
                || ! is_numeric($line['primaryValue'] ?? null) || $line['primaryValue'] <= 0
                || ! is_numeric($line['volumePrimaryValue'] ?? null) || $line['volumePrimaryValue'] < 0) {
                continue;
            }
            $rows[] = ['game' => 'poe1', 'league' => $league, 'kind' => $kind, 'item' => $name,
                'source' => $source, 'denomination' => $primary, 'price' => $line['primaryValue'],
                'volume_value' => $line['volumePrimaryValue'], 'observed_at' => $at];
        }
        if (! $rows) {
            throw new RuntimeException('No attributable observations found.');
        }
        return DB::transaction(function () use ($rows) {
            $inserted = 0;
            foreach (array_chunk($rows, 50) as $chunk) {
                $inserted += DB::table('companion_market_observations')->insertOrIgnore($chunk);
            }
            return $inserted;
        });
    }

    public function currencyWatches(array $scope): array
    {
        $query = DB::table('companion_market_observations')->where($scope + ['kind' => 'Currency', 'denomination' => 'chaos']);
        $latest = (clone $query)->max('observed_at');
        if (! $latest || CarbonImmutable::parse($latest, 'UTC')->lt(now()->subHours(2))) {
            return [];
        }
        $eligible = [];
        $history = (clone $query)->whereBetween('observed_at', [now()->subHours(30), $latest])->orderBy('observed_at')->get()->groupBy('item');
        foreach ($history as $name => $rows) {
            $last = $rows->last();
            $middle = $rows->filter(fn ($r) => $r->observed_at <= CarbonImmutable::parse($latest, 'UTC')->subHour()->toDateTimeString())->last();
            $first = $rows->filter(fn ($r) => $r->observed_at <= CarbonImmutable::parse($latest, 'UTC')->subHours(12)->toDateTimeString())->last();
            if ($last->observed_at === $latest && $middle && $first && $first->observed_at < $middle->observed_at
                && $last->source === $first->source && $middle->source === $last->source
                && $middle->price >= 1.2 * $first->price && $last->price >= $middle->price
                && min($first->volume_value / $first->price, $middle->volume_value / $middle->price, $last->volume_value / $last->price) >= 20) {
                $eligible[] = $name;
            }
        }
        sort($eligible);
        return array_slice($eligible, 0, 8);
    }

    public function reply(string $text): ?string
    {
        $text = trim($text, " \t\n\r.!?");
        $itemPattern = "([a-z0-9][a-z0-9 '’()-]{1,78})";
        $holding = preg_match("/^(?:i (?:now )?have|my stash has) (\\d{1,7}) (?:x )?$itemPattern$/iuD", $text, $m);
        $inspect = preg_match("/^(?:price.check|should i (?:craft|upgrade|sell|hold)|what can i do with) (?:my )?$itemPattern$/iuD", $text, $q);
        $watch = preg_match("/^(watch|stop watching) (?:the base )?$itemPattern (?:for me|in my filter)$/iuD", $text, $w);
        if (! $holding && ! $inspect && ! $watch) {
            return null;
        }
        $profile = DB::table('companion_play_sessions')->where('owner', 'telegram')->first();
        if (! $profile?->character_key) {
            return 'Select a named character first so I use the right game and league.';
        }
        $scope = ['game' => $profile->game, 'league' => $profile->league];
        if ($watch) {
            $key = $scope + ['character_key' => $profile->character_key, 'base' => trim($w[2])];
            if (strtolower($w[1]) === 'watch') {
                DB::table('companion_watch_bases')->insertOrIgnore($key);
                return "Watching exact base {$key['base']} for {$profile->character_key}. Ask what changed in your filter.";
            }
            DB::table('companion_watch_bases')->where($key)->delete();
            return "Removed {$key['base']} from this character’s personal watchlist.";
        }
        $item = strtolower(trim($holding ? $m[2] : $q[1]));
        $holdings = DB::table('companion_holdings')->where($scope + ['item' => $item]);
        if ($holding) {
            DB::table('companion_holdings')->updateOrInsert($scope + compact('item'), ['quantity' => (int) $m[1], 'reported_at' => now('UTC')]);
            return "Recorded {$m[1]} × $item · {$profile->game} · {$profile->league}, based on your message. Ask “price-check {$item}”.";
        }
        $known = $holdings->first();
        $header = "{$profile->game} · {$profile->league} · $item".($known ? " · {$known->quantity} reported {$known->reported_at} UTC" : ' · quantity unknown');
        $quotes = DB::table('companion_market_observations')->where($scope)->whereRaw('lower(item) = ?', [$item])->orderByDesc('observed_at');
        $mark = (clone $quotes)->first();
        if (! $mark) {
            return $header."\nNo matching market observation. Hold for a manual price check.";
        }
        $evidence = "\n{$mark->price} {$mark->denomination} each · traded value {$mark->volume_value} {$mark->denomination} · observed {$mark->observed_at} UTC\n{$mark->source}";
        if (CarbonImmutable::parse($mark->observed_at, 'UTC')->lt(now()->subHours(2)) || $mark->volume_value < $mark->price * 10) {
            return $header.$evidence."\nStale or thin evidence. Check a fresh comparable offer.";
        }
        $prior = (clone $quotes)->where('source', $mark->source)->where('denomination', $mark->denomination)
            ->whereBetween('observed_at', [now()->subHours(30), now()->subHours(18)])->first();
        if ($prior) {
            $evidence .= "\nEarlier reference {$prior->price} {$prior->denomination} at {$prior->observed_at} UTC.";
        }
        if (! $known || $known->quantity < 3 || CarbonImmutable::parse($known->reported_at, 'UTC')->lt(now()->subDay()) || $profile->game !== 'poe1' || ! str_starts_with($item, 'shrieking essence of ')) {
            return $header.$evidence."\nReference only. Confirm stock and a current offer before trading.";
        }
        $upgrade = preg_replace('/^shrieking/', 'deafening', $item);
        $out = DB::table('companion_market_observations')->where($scope + ['source' => $mark->source, 'kind' => 'Essence',
            'denomination' => $mark->denomination, 'observed_at' => $mark->observed_at])->whereRaw('lower(item) = ?', [$upgrade])->first();
        if (! $out || $out->volume_value < $out->price * 10) {
            return $header.$evidence."\nNo liquid matching output quote for the three-for-one recipe.";
        }
        $cost = round(3 * $mark->price, 3);
        $choice = $cost < $out->price ? 'The recipe has the lower reference cost.' : 'Buying the result has the lower or equal reference cost.';
        return $header.$evidence."\nThree inputs cost $cost {$mark->denomination} in foregone sales. One $upgrade is quoted at {$out->price} {$out->denomination} in the same observation. $choice\nThe three-identical-essence vendor recipe has a fixed output. Check the vendor preview and live offers before acting. https://www.poewiki.net/wiki/Essence";
    }
}
