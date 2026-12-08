<?php

namespace App\Economy;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

/** Explicit read-only snapshots. No web session, polling, token storage or PoE 2 fallback. */
final class Poe1StashReader
{
    private const BASE = 'https://api.pathofexile.com/stash';

    public function snapshot(string $league, array $tabIds, string $token, string $userAgent): array
    {
        $league = trim($league);
        if ($league === '' || strlen($league) > 100 || count($tabIds) < 1 || count($tabIds) > 4 || $token === '' || trim($userAgent) === '') {
            throw new InvalidArgumentException('Supply an authorised PoE 1 client, league and one to four top-level tab IDs.');
        }
        foreach ($tabIds as $id) {
            if (! is_string($id) || $id === '' || strlen($id) > 128) {
                throw new InvalidArgumentException('Invalid PoE 1 stash tab ID.');
            }
        }

        $client = Http::acceptJson()->withToken($token)->withUserAgent($userAgent)->timeout(8)
            ->withOptions(['allow_redirects' => false]);
        $url = self::BASE.'/'.rawurlencode($league);
        $listing = $this->payload($client->get($url), 'stashes');
        $available = [];
        foreach ($listing as $tab) {
            if (is_array($tab) && is_string($tab['id'] ?? null)) {
                $available[$tab['id']] = $tab;
            }
        }

        $tabs = [];
        $missing = [];
        foreach (array_unique($tabIds) as $id) {
            if (! isset($available[$id]) || ($available[$id]['type'] ?? '') === 'Folder') {
                $missing[] = $id;
                continue;
            }
            $response = $client->get($url.'/'.rawurlencode($id));
            if ($response->status() === 404) {
                $missing[] = $id;
                continue;
            }
            $tab = $this->payload($response, 'stash');
            if (($tab['id'] ?? null) !== $id || ! is_array($tab['items'] ?? null)) {
                $missing[] = $id;
                continue;
            }
            $tabs[] = [
                'id' => $id,
                'name' => $available[$id]['name'] ?? $id,
                'items' => $tab['items'],
                'retrieved_at' => now('UTC')->toIso8601String(),
            ];
        }

        return ['game' => 'poe1', 'league' => $league, 'tabs' => $tabs, 'missing_tab_ids' => $missing, 'coverage' => 'selected_top_level_tabs'];
    }

    private function payload(Response $response, string $key): array
    {
        if ($response->status() === 429) {
            throw new RuntimeException('PoE 1 stash read rate-limited. Stop and honour Retry-After before trying again.');
        }
        if ($response->status() === 401 || $response->status() === 403) {
            throw new RuntimeException('PoE 1 private stash permission is unavailable for this client.');
        }
        $value = $response->successful() ? $response->json($key) : null;
        if (! is_array($value)) {
            throw new RuntimeException('PoE 1 stash snapshot did not return the expected data.');
        }

        return $value;
    }
}
