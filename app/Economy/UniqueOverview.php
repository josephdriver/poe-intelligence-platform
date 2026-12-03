<?php

namespace App\Economy;

use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

final class UniqueOverview
{
    public const TYPES = ['UniqueWeapons', 'UniqueArmours', 'UniqueAccessories', 'UniqueFlasks', 'UniqueCharms', 'UniqueJewels', 'UniqueSanctumRelics', 'UniqueTablets'];

    public const URL = 'https://poe.ninja/poe2/api/economy/stash/current/item/overview';

    public function poll(string $league, string $type, string $contact): int
    {
        if (! in_array($type, self::TYPES, true) || ! $league || ! $contact) {
            throw new UnexpectedValueException('League, supported unique category and contact required.');
        }
        $key = 'ninja-uniques:'.hash('sha256', $league.'|'.$type);
        $polling = app(NinjaPolling::class);
        try {
            $response = $polling->get($key, 'ninja-unique/'.$type, self::URL, ['league' => $league, 'type' => $type], $contact, 900);
            if (! $response) {
                return 0;
            }
            $body = $response->json();
            $unit = $body['core']['primary'] ?? null;
            if (! is_string($unit) || ! $unit || ! is_array($body['lines'] ?? null)) {
                throw new UnexpectedValueException('Unrecognised unique overview.');
            }
            $at = now('UTC')->toImmutable();

            $count = DB::transaction(function () use ($body, $unit, $at, $league, $type) {
                $rows = [];
                $names = [];
                foreach ($body['lines'] as $line) {
                    $price = $line['primaryValue'] ?? null;
                    if (! is_numeric($price) || $price <= 0) {
                        continue;
                    }
                    if (! is_string($line['itemId'] ?? null) || ! is_int($line['listingCount'] ?? null) || $line['listingCount'] < 0) {
                        throw new UnexpectedValueException('Missing item identity or listing count.');
                    }
                    $item = $line['itemId'].(! empty($line['variant']) ? ' · '.$line['variant'] : '').(! empty($line['corrupted']) ? ' · corrupted' : '');
                    if (empty($line['variant']) && empty($line['corrupted']) && is_string($line['name'] ?? null)) {
                        $names[$item] = ['item' => $item, 'name' => $line['name']];
                    }
                    $rows[] = ['item' => $item, 'league' => $league, 'source' => 'ninja-unique', 'denomination' => $unit, 'price' => $price,
                        'category' => $type, 'listing_count' => $line['listingCount'], 'observed_at' => $at];
                }
                foreach (array_chunk($names, 100) as $batch) {
                    DB::table('guide_item_names')->upsert($batch, ['item'], ['name']);
                }
                $count = 0;
                foreach (array_chunk($rows, 100) as $batch) {
                    $count += DB::table('quotes')->insertOrIgnore($batch);
                }
                DB::table('provider_runs')->insert(['provider' => 'ninja-unique/'.$type, 'result' => 'OK', 'inserted' => $count, 'checked_at' => $at]);

                return $count;
            });
            $polling->committed($key, $response);

            return $count;
        } catch (\Throwable $error) {
            DB::table('provider_runs')->insert(['provider' => 'ninja-unique/'.$type, 'result' => 'Failed', 'checked_at' => now()]);
            throw $error;
        }
    }
}
