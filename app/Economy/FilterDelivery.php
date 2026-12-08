<?php

namespace App\Economy;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

final class FilterDelivery
{
    public function poe2(string $text): ?string
    {
        if (! in_array(strtolower(trim($text, ' .!?')), ['what changed in my filter','show my loot filter','preview my filter','give me the updated filter','accept my filter','roll back my filter'], true)) {
            return null;
        }
        $s = DB::table('companion_play_sessions')->where('owner','telegram')->first();
        if ($s?->game !== 'poe2') {
            return null;
        }
        $scope = ['game' => 'poe2', 'league' => $s->league, 'patch' => config('build_companion.poe2.patch')];
        $history = DB::table('companion_filter_versions')->where($scope)->orderByDesc('id');
        $current = (clone $history)->first();
        $stored = $current ? json_decode($current->targets, true, flags: JSON_THROW_ON_ERROR) : [];
        $characters = [];
        $watches = DB::table('companion_watch_bases')->where(['game' => 'poe2','league' => $s->league])->orderBy('character_key')->orderBy('base')->get()->groupBy('character_key');
        if ($watches->count() > 12 || $watches->contains(fn ($items) => $items->count() > 12)) {
            return 'The preview supports twelve characters and twelve exact bases per character. Remove an old watch before exporting.';
        }
        foreach ($watches as $name => $items) {
            $characters[] = ['name' => $name, 'build' => 'Owner watchlist', 'level' => 1,
                'targets' => $items->map(fn ($row) => ['base' => $row->base])->values()->all()];
        }
        try {
            $proposal = app(Poe2LootPlan::class)->preview($scope + ['characters' => $characters, 'market' => $this->market($scope)], $stored['snapshot'] ?? null);
        } catch (\InvalidArgumentException $exception) {
            return 'Could not build this filter preview. '.$exception->getMessage();
        }
        $content = ['snapshot' => $proposal['snapshot'], 'prefix' => $proposal['filter_prefix']];
        if (str_starts_with(strtolower($text), 'roll back')) {
            $prior = (clone $history)->skip(1)->first();
            if (! $prior) {
                return 'No earlier accepted PoE 2 preview.';
            }
            $content = json_decode($prior->targets, true, flags: JSON_THROW_ON_ERROR);
        } elseif (! preg_match('/^(give|accept)/i', $text)) {
            return "PoE 2 · {$s->league} · {$scope['patch']} preview.\n".implode("\n", $proposal['refresh_reasons'] ?: ['No changes since the last review.'])
                ."\n".implode(', ', array_column($proposal['highlights'], 'base'))."\nCurrent-client import still needs verification.";
        }
        if ($stored !== $content) {
            $history->insert($scope + ['targets' => json_encode($content, JSON_THROW_ON_ERROR), 'created_at' => now('UTC')]);
        }
        return "Saved PoE 2 review for {$s->league} · {$scope['patch']}. Patch validation is required before installation.";
    }

    private function market(array $scope): ?array
    {
        if ($scope['league'] !== config('build_companion.poe2.league') || now()->gte(config('build_companion.poe2.review_before'))) {
            return null;
        }
        $names = app(MarketNames::class)->all();
        $divine = array_keys($names, 'Divine Orb', true);
        $series = DB::table('quotes')->where(['league' => $scope['league'], 'source' => 'ggg-hourly', 'category' => 'Exchange commodity'])
            ->whereIn('denomination', array_merge(['divine'], $divine))->whereBetween('observed_at', [now()->subHours(30), now()]);
        $last = (clone $series)->max('observed_at');
        if (! $last || now()->subHours(2)->gt($last)) {
            return null;
        }
        $items = [];
        $groups = $series->orderBy('observed_at')->get()->groupBy(fn ($row) => $row->denomination.'|'.$row->item);
        foreach ($groups as $rows) {
            $latest = $rows->last();
            $base = $names[$latest->item] ?? null;
            $hour = \Carbon\CarbonImmutable::parse($last, 'UTC');
            $middle = $rows->last(fn ($r) => $hour->subHour()->gte($r->observed_at));
            $first = $rows->last(fn ($r) => $hour->subHours(12)->gte($r->observed_at));
            if (! in_array($base, ['Mirror of Kalandra', 'Divine Orb', 'Exalted Orb', 'Chaos Orb', 'Orb of Annulment', 'Orb of Chance', 'Vaal Orb'], true) || $latest->observed_at !== $last || ! $middle || ! $first || $first->observed_at >= $middle->observed_at
                || min($first->price, $middle->price, $latest->price) <= 0 || min($first->volume, $middle->volume, $latest->volume) < 10) {
                continue;
            }
            // Use the middle observation as the reference unless it confirms the earlier move.
            $prior = $middle->price >= 1.2 * $first->price && $latest->price >= $middle->price ? $first->price : $latest->price;
            $items[$base] = ['kind' => 'currency', 'base' => $base, 'current' => (float) $latest->price, 'prior' => (float) $prior, 'units' => min(100000000, (int) $latest->volume)];
        }
        uasort($items, fn ($a, $b) => $b['current'] <=> $a['current'] ?: strcmp($a['base'], $b['base']));
        return $scope + ['source' => 'ggg-hourly', 'origin' => 'observed', 'denomination' => 'divine',
            'observed_at' => \Carbon\CarbonImmutable::parse($last, 'UTC')->toIso8601ZuluString(), 'items' => array_slice(array_values($items), 0, 48)];
    }

    public function file(string $owner): string
    {
        $s = DB::table('companion_play_sessions')->where('owner','telegram')->first();
        if (! $s || ! in_array($s->game, ['poe1','poe2'], true)) {
            return 'Select a game and character first.';
        }
        $patch = config("build_companion.{$s->game}.patch");
        if ($s->game === 'poe2') {
            return 'PoE 2 exports remain in preview until current-client rules are verified. Ask “preview my filter” for the watchlist.';
        }
        $row = DB::table('companion_filter_versions')->where(['game' => $s->game, 'league' => $s->league, 'patch' => $patch])->latest('id')->first();
        if (! $row) {
            return 'Ask what changed in your filter, then accept the version you want.';
        }
        $prefix = app(PlayFilter::class)->render(json_decode($row->targets, true, flags: JSON_THROW_ON_ERROR));
        if ($prefix === '') {
            return 'The reviewed prefix is empty. Use your everyday filter.';
        }
        try {
            $response = Http::withoutRedirecting()->timeout(6)->attach('document', $prefix."\n", "companion-{$s->game}-v{$row->id}.filter")
                ->post('https://api.telegram.org/bot'.config('market.telegram_token').'/sendDocument', [
                    'chat_id' => $owner, 'caption' => "Show-only prefix v{$row->id}. Prepend to a copy of your everyday filter. Select and reload the copy manually.",
                ]);
            if ($response->ok() && $response->json('ok') === true) {
                return "Delivered filter v{$row->id}.";
            }
        } catch (\Illuminate\Http\Client\ConnectionException) {
        }
        return 'Delivery could not be confirmed. Check the chat for the file before trying again.';
    }
}
