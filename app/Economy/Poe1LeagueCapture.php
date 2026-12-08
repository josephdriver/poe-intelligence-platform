<?php

namespace App\Economy;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class Poe1LeagueCapture
{
    public const SOURCE = 'https://poe.ninja/poe1/api/economy/leagues';

    public function capture(): array
    {
        $table = DB::table('companion_league_captures')->where('game', 'poe1');
        $previous = $table->first();
        if ($previous && now('UTC')->subMinutes(5)->lt($previous->retrieved_at)) {
            return json_decode($previous->leagues, true, flags: JSON_THROW_ON_ERROR);
        }
        $request = Http::acceptJson()->withUserAgent('PoeIntelligencePlatform/1.0 (+https://github.com/josephdriver/poe-intelligence-platform)')
            ->withoutRedirecting()->timeout(10);
        if ($previous?->etag) {
            $request = $request->withHeaders(['If-None-Match' => $previous->etag]);
        }
        $response = $request->get(self::SOURCE);
        if ($response->status() === 304 && $previous) {
            $table->update(['retrieved_at' => now('UTC')]);

            return json_decode($previous->leagues, true, flags: JSON_THROW_ON_ERROR);
        }
        $rows = $response->throw()->json();
        if (! is_array($rows) || ! array_is_list($rows) || ! $rows) {
            throw new RuntimeException('Invalid PoE 1 league list.');
        }
        $leagues = [];
        foreach ($rows as $row) {
            if (! is_string($row['id'] ?? null) || ! is_string($row['name'] ?? null) || trim($row['id']) === '' || trim($row['name']) === '') {
                throw new RuntimeException('Incomplete PoE 1 league entry.');
            }
            $leagues[] = ['id' => $row['id'], 'name' => $row['name']];
        }
        DB::table('companion_league_captures')->updateOrInsert(['game' => 'poe1'], [
            'source' => self::SOURCE, 'leagues' => json_encode($leagues, JSON_THROW_ON_ERROR),
            'etag' => $response->header('ETag'), 'retrieved_at' => now('UTC'),
        ]);

        return $leagues;
    }
}
