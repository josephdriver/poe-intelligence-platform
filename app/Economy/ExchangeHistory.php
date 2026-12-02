<?php

namespace App\Economy;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

final class ExchangeHistory
{
    public const URL = 'https://web.poecdn.com/api/currency-exchange/poe2';

    public function replay(int $start, int $hours, string $league, string $reference, string $contact): int
    {
        if ($hours < 1 || $hours > 48 || $start <= 0 || $start % 3600 !== 0 || $start + $hours * 3600 > now('UTC')->startOfHour()->timestamp) {
            throw new InvalidArgumentException('Select 1–48 completed UTC hours starting at an hourly Unix timestamp.');
        }

        $count = 0;
        for ($index = 0; $index < $hours; $index++) {
            $cursor = $start + $index * 3600;
            $page = Cache::store('file')->remember("ggg-history:$cursor", now()->addWeek(), function () use ($cursor, $contact) {
                if (Cache::has('exchange:backoff')) {
                    throw new RuntimeException('GGG cooldown active. Retry later.');
                }
                $response = Http::withUserAgent("WraeclastObservatory/0.2 ($contact)")->timeout(25)->get(self::URL."/$cursor");
                if ($response->status() === 429) {
                    Cache::put('exchange:backoff', true, max(3600, (int) $response->header('Retry-After')));
                }
                $page = $response->throw()->json();
                if (($page['next_change_id'] ?? null) !== $cursor + 3600 || ! is_array($page['markets'] ?? null)) {
                    throw new RuntimeException('The requested hourly digest is unavailable.');
                }
                if (! app()->runningUnitTests()) {
                    sleep(5);
                }

                return $page;
            });
            $count += DB::transaction(function () use ($page, $cursor, $league, $reference) {
                $inserted = app(ExchangeDigest::class)->store($page, $cursor, $league, $reference);
                app(ObservedAnalysis::class)->ingestHour($league, $reference, CarbonImmutable::createFromTimestampUTC($cursor + 3600));

                return $inserted;
            });
        }

        return $count;
    }
}
