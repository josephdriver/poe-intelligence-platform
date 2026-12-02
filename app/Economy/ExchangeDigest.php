<?php

namespace App\Economy;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

final class ExchangeDigest
{
    public function store(array $payload, int $cursor, string $league, string $reference): int
    {
        if (! is_int($payload['next_change_id'] ?? null) || ! is_array($payload['markets'] ?? null)) {
            throw new UnexpectedValueException('Exchange digest schema changed.');
        }
        $next = $payload['next_change_id'];
        if ($next === $cursor) {
            return 0;
        }
        if ($next !== $cursor + 3600) {
            throw new UnexpectedValueException('Non-hourly cursor advance. Inspect history before continuing.');
        }

        return DB::transaction(function () use ($payload, $cursor, $league, $reference) {
            app(ConversionAnalysis::class)->capture($payload['markets'],$league,CarbonImmutable::createFromTimestampUTC($cursor+3600)->toDateTimeString());
            $count = 0;
            foreach ($payload['markets'] as $market) {
                if (($market['league'] ?? null) !== $league) {
                    continue;
                }
                $pair = $market['market_pair'] ?? null;
                if (! is_array($pair) || count($pair) !== 2) {
                    throw new UnexpectedValueException('Missing currency pair.');
                }
                if (! in_array($reference, $pair, true)) {
                    continue;
                }
                $item = $pair[0] === $reference ? $pair[1] : $pair[0];
                $volume = $market['volume_traded'][$item] ?? null;
                $paid = $market['volume_traded'][$reference] ?? null;
                if (! is_int($volume) || ! is_int($paid) || min($volume, $paid) < 0) {
                    throw new UnexpectedValueException('Invalid traded quantities.');
                }
                if ($volume === 0 || $paid === 0) {
                    // Stock can exist in a market with no completed exchange in this hour.
                    continue;
                }
                $count += DB::table('quotes')->insertOrIgnore(['source' => 'ggg-hourly', 'league' => $league, 'item' => $item, 'category' => 'Exchange commodity', 'denomination' => $reference, 'observed_at' => CarbonImmutable::createFromTimestampUTC($cursor + 3600), 'price' => $paid / $volume, 'volume' => $volume]);
            }

            return $count;
        });
    }
}
