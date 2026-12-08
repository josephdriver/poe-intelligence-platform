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
        $proposal = app(Poe2LootPlan::class)->preview($scope + ['characters' => $characters], $stored['snapshot'] ?? null);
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
