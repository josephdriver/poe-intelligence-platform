<?php

namespace App\Economy;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

final class NinjaOverview
{
    public const URL = 'https://poe.ninja/poe2/api/economy/exchange/current/overview';

    public function poll(string $league, string $category, string $contact): int
    {
        $key = 'ninja:'.hash('sha256', $league.'|'.$category);
        if (! Cache::add("$key:cooldown", true, 3600)) {
            return 0;
        }
        try {
            $request = Http::withUserAgent("WraeclastObservatory/0.2 ($contact)")->timeout(20);
            if ($etag = Cache::get("$key:etag")) {
                $request = $request->withHeaders(['If-None-Match' => $etag]);
            }
            $response = $request->get(self::URL, ['league' => $league, 'type' => $category]);
            if ($response->status() === 304) {
                return 0;
            }
            if ($response->status() === 429) {
                Cache::put("$key:cooldown", true, max(3600, (int) $response->header('Retry-After')));
            }
            $body = $response->throw()->json();
            $reference = $body['core']['primary'] ?? null;
            if (! is_string($reference) || ! $reference || ! is_array($body['lines'] ?? null)) {
                throw new UnexpectedValueException('Unknown economy response shape.');
            }
            // Poll time is the observation time. Upstream market interval is unknown.
            $time = now('UTC')->toImmutable();
            $count = DB::transaction(function () use ($body, $reference, $time, $league, $category) {
                $count = 0;
                foreach ($body['lines'] as $row) {
                    $price = $row['primaryValue'] ?? null;
                    if (! is_string($row['id'] ?? null) || ! is_numeric($price) || $price <= 0) {
                        throw new UnexpectedValueException('Invalid currency observation.');
                    }
                    $count += DB::table('quotes')->insertOrIgnore(['source' => 'ninja-overview', 'league' => $league, 'category' => $category, 'item' => $row['id'], 'denomination' => $reference, 'price' => $price, 'volume' => null, 'observed_at' => $time]);
                }
                DB::table('provider_runs')->insert(['provider' => 'ninja-overview', 'result' => 'OK', 'inserted' => $count, 'checked_at' => now()]);

                return $count;
            });
            if ($etag = $response->header('ETag')) {
                Cache::put("$key:etag", $etag, 604800);
            }

            return $count;
        } catch (\Throwable $error) {
            DB::table('provider_runs')->insert(['provider' => 'ninja-overview', 'result' => 'Failed', 'checked_at' => now()]);
            throw $error;
        }
    }
}
