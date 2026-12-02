<?php

namespace App\Economy;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

final class ScoutArchive
{
    public const REVISION = 'b8272d027648599d2df2267ab7b37af33eade6de';

    public const URL = 'https://raw.githubusercontent.com/Ifan24/poe2-market-arbitrage-desk/'.self::REVISION.'/public/poe-ninja-data.json';

    public function download(): int
    {
        $raw = Http::timeout(20)->get(self::URL)->throw()->body();
        if (hash('sha256', $raw) !== '8997d4b9b8510e5168d97870e1d94992f93734aa37e15f6330794fcca3193f17') {
            throw new UnexpectedValueException('Archive digest mismatch.');
        }

        return $this->store(json_decode($raw, true, flags: JSON_THROW_ON_ERROR));
    }

    public function store(array $data): int
    {
        if (($data['source'] ?? null) !== 'poe2scout' || ! is_int($data['snapshotEpoch'] ?? null) || empty($data['league'])) {
            throw new UnexpectedValueException('Unknown archive header.');
        }
        $time = CarbonImmutable::createFromTimestampUTC($data['snapshotEpoch']);
        $items = collect($data['state']['items'])->keyBy('id');

        return DB::transaction(function () use ($data, $time, $items) {
            $count = 0;
            foreach ($data['state']['targets'] as $row) {
                $prices = $row['priceExaltedByCurrency'];
                $primary = $prices['cur-exalted-orb'] ?? null;
                if (! is_numeric($primary) || $primary <= 0) {
                    continue;
                }
                $item = $items->get($row['itemId']);
                if (! $item) {
                    throw new UnexpectedValueException('Unknown archive item.');
                }
                $key = ['item' => $item['id'], 'source' => 'scout-archive', 'league' => $data['league'], 'denomination' => 'Ex', 'observed_at' => $time->toDateTimeString()];
                $count += DB::table('quotes')->insertOrIgnore($key + ['category' => $row['tag'], 'price' => $primary, 'volume' => null]);
                $alternative = $prices['cur-divine-orb'] ?? null;
                if (! is_numeric($alternative) || $alternative < $primary * 1.15) {
                    continue;
                }
                $quote = DB::table('quotes')->where($key)->value('id');
                $identity = ['quote_id' => $quote, 'strategy' => 'Cross-market valuation gap', 'version' => '1'];
                DB::table('signals')->insertOrIgnore($identity + ['target' => $alternative, 'review_at' => $time->addHour(), 'status' => 'Expired']);
                DB::table('signal_evidence')->insertOrIgnore(['signal_id' => DB::table('signals')->where($identity)->value('id'), 'url' => self::URL, 'reason' => "The archive reports $primary Ex in the Exalted market and $alternative Ex equivalent in the Divine market.", 'risk' => 'Historical average ratios. Spread, gold, size and fills are unknown.']);
            }

            return $count;
        });
    }
}
