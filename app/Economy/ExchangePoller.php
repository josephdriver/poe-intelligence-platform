<?php

namespace App\Economy;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

final class ExchangePoller
{
    public function poll(string $league, string $reference, string $contact): int
    {
        $stream = hash('sha256', $league.'|'.$reference);
        if (Cache::has('exchange:backoff') || ! Cache::add('exchange:request', true, 3600)) {
            return 0;
        }
        $cursor = DB::table('exchange_cursors')->where('stream', $stream)->value('cursor') ?? now('UTC')->startOfHour()->subHour()->timestamp;
        $url = ExchangeHistory::URL;
        try {
            $response = Http::withUserAgent("WraeclastObservatory/0.2 ($contact)")->timeout(20)->get("$url/$cursor");
            if ($response->status() === 429) {
                Cache::put('exchange:backoff', true, max(3600, (int) $response->header('Retry-After')));
            }
            $data = $response->throw()->json();
            if (! is_int($data['next_change_id'] ?? null) || ! is_array($data['markets'] ?? null)) {
                throw new UnexpectedValueException('Invalid GGG digest.');
            }

            $inserted = DB::transaction(function () use ($data, $cursor, $stream, $league, $reference) {
                $count = 0;
                if ($cursor !== null && $cursor !== $data['next_change_id']) {
                    $count = app(ExchangeDigest::class)->store($data, (int) $cursor, $league, $reference);
                    app(ObservedAnalysis::class)->ingestHour($league, $reference, CarbonImmutable::createFromTimestampUTC($data['next_change_id']), true);
                }
                DB::table('exchange_cursors')->updateOrInsert(compact('stream'), ['cursor' => $data['next_change_id'], 'updated_at' => now()]);
                DB::table('provider_runs')->insert(['provider' => 'ggg-hourly', 'result' => 'OK', 'inserted' => $count, 'checked_at' => now()]);

                return $count;
            });
            $next = $data['next_change_id'];
            // Only shorten the cooldown when the feed advanced and another completed hour exists.
            if (($cursor === null || $next !== (int) $cursor) && $next < now('UTC')->startOfHour()->timestamp) {
                Cache::put('exchange:request', true, 300);
            } else {
                // Completed data is hourly. A late poll should not shift the next poll by another hour.
                Cache::put('exchange:request', true, now('UTC')->startOfHour()->addHour()->addMinutes(5));
            }

            return $inserted;
        } catch (\Throwable $e) {
            DB::table('provider_runs')->insert(['provider' => 'ggg-hourly', 'result' => 'Failed', 'checked_at' => now()]);
            throw $e;
        }
    }
}
