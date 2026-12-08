<?php

namespace App\Economy;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

/** A one-shot authorised read, with no persistence or polling. */
final class CharacterSnapshotReader
{
    private const BASE = 'https://api.pathofexile.com/character';

    public function snapshot(string $game, string $league, string $name, string $token, string $userAgent): array
    {
        if (! in_array($game, ['poe1', 'poe2'], true) || trim($league) === '' || strlen($league) > 100
            || ! preg_match('/\A[\p{L}\p{N}_-]{1,32}\z/u', $name) || $token === '' || trim($userAgent) === '') {
            throw new InvalidArgumentException('Supply PoE 1 or PoE 2, an exact league and character, and authorised client access.');
        }

        $path = ($game === 'poe2' ? '/poe2' : '').'/'.rawurlencode($name);
        try {
            $response = Http::acceptJson()->withToken($token)->withUserAgent($userAgent)->timeout(8)
                ->withOptions(['allow_redirects' => false])->get(self::BASE.$path);
        } catch (ConnectionException) {
            throw new RuntimeException('The character endpoint could not be reached.');
        }

        if (in_array($response->status(), [401, 403], true)) {
            throw new RuntimeException('Character access is unavailable; check the authorised account:characters scope.');
        }
        if ($response->status() === 429) {
            $wait = (string) $response->header('Retry-After');
            throw new RuntimeException(preg_match('/\A[0-9]{1,6}\z/', $wait) ? "Character endpoint rate-limited; wait at least {$wait} seconds." : 'Character endpoint rate-limited; do not retry automatically.');
        }
        if ($response->status() === 404) {
            throw new RuntimeException('That character was not found for the selected game and account.');
        }

        $character = $response->successful() ? $response->json('character') : null;
        if ($character === null && $response->successful()) {
            throw new RuntimeException('No character was returned for the selected game and account.');
        }
        if (! is_array($character) || ! is_string($character['id'] ?? null) || $character['id'] === ''
            || ! is_string($character['name'] ?? null) || mb_strtolower($character['name']) !== mb_strtolower($name)
            || ($character['league'] ?? null) !== $league || ! empty($character['expired']) || ! empty($character['deleted'])) {
            throw new RuntimeException('Character snapshot did not match the requested game, league and character.');
        }
        $equipment = self::items($character, 'equipment');
        // The Get Character summary is generic. GGG's detailed Character type
        // marks inventory and rucksack as PoE 1 only, and skills as PoE 2 only.
        $bag = $game === 'poe1' ? self::items($character, 'inventory') : null;

        return [
            'game' => $game,
            'league' => $league,
            'character_id' => $character['id'],
            'name' => $character['name'],
            'level' => is_int($character['level'] ?? null) ? $character['level'] : null,
            'retrieved_at' => now('UTC')->toIso8601String(),
            'provider_observed_at' => null,
            'equipment' => $equipment,
            'skills' => $game === 'poe2' ? self::items($character, 'skills') : null,
            'bag' => $bag,
            'bag_status' => $game === 'poe2' ? 'not_exposed' : ($bag === null ? 'unavailable' : 'returned'),
        ];
    }

    /**
     * Counts for a controlled item movement test, not a pickup detector.
     * Null means the provider did not give enough comparable evidence.
     */
    public function bagDelta(array $before, array $after): ?array
    {
        if (($before['game'] ?? null) !== 'poe1' || ($after['game'] ?? null) !== 'poe1'
            || ! isset($before['character_id'], $before['league'])
            || $before['character_id'] !== ($after['character_id'] ?? null) || $before['league'] !== ($after['league'] ?? null)
            || ($before['bag_status'] ?? null) !== 'returned' || ($after['bag_status'] ?? null) !== 'returned'
            || ! is_array($before['bag'] ?? null) || ! is_array($after['bag'] ?? null)) {
            return null;
        }

        $old = self::quantities($before['bag']);
        $new = self::quantities($after['bag']);
        if ($old === null || $new === null) {
            return null;
        }

        $added = 0;
        $removed = 0;
        foreach (array_unique(array_merge(array_keys($old), array_keys($new))) as $id) {
            $change = ($new[$id] ?? 0) - ($old[$id] ?? 0);
            $added += max(0, $change);
            $removed += max(0, -$change);
        }

        return ['added_units' => $added, 'removed_units' => $removed];
    }

    private static function items(array $character, string $key): ?array
    {
        $items = $character[$key] ?? null;

        return is_array($items) && array_is_list($items) && count(array_filter($items, 'is_array')) === count($items) ? $items : null;
    }

    private static function quantities(array $items): ?array
    {
        $counts = [];
        foreach ($items as $item) {
            $id = $item['id'] ?? null;
            $count = $item['stackSize'] ?? 1;
            if (! is_string($id) || $id === '' || isset($counts[$id]) || ! is_int($count) || $count < 1) {
                return null;
            }
            $counts[$id] = $count;
        }

        return $counts;
    }
}
