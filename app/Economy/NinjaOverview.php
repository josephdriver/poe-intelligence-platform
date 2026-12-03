<?php

namespace App\Economy;

use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

final class NinjaOverview
{
    public const URL = 'https://poe.ninja/poe2/api/economy/exchange/current/overview';

    public function poll(string $league, string $category, string $contact): int
    {
        $key = 'ninja:'.hash('sha256', $league.'|'.$category);
        $polling = app(NinjaPolling::class);
        try {
            $response = $polling->get($key, 'ninja-overview', self::URL, ['league' => $league, 'type' => $category], $contact, 600);
            if (! $response) {
                return 0;
            }
            $body = $response->json();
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
            $polling->committed($key, $response);

            return $count;
        } catch (\Throwable $error) {
            DB::table('provider_runs')->insert(['provider' => 'ninja-overview', 'result' => 'Failed', 'checked_at' => now()]);
            throw $error;
        }
    }
}
