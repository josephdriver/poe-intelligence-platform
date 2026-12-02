<?php

namespace App\Economy;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class DemoReplay
{
    public const END = '2026-01-09 00:00:00';

    public const ITEMS = ['Storm Rune' => ['Rune', 8], 'Greater Essence' => ['Essence', 15], 'Uncut Skill Gem' => ['Gem', 5], 'Iron Rune' => ['Rune', 3]];

    public function run(): void
    {
        DB::transaction(function () {
            foreach (self::ITEMS as $item => [$category, $base]) {
                $history = [];
                for ($hour = 0; $hour <= 192; $hour++) {
                    $time = CarbonImmutable::parse(self::END, 'UTC')->subHours(192 - $hour);
                    $discount = $hour % 48 === 0 && $item !== 'Iron Rune';
                    $price = round($base * ($discount ? 0.68 + $base / 150 : 1 + 0.04 * sin($hour)), 2);
                    $volume = $discount ? 180 : 80;
                    $keys = ['source' => 'fixture', 'league' => 'Demo', 'item' => $item, 'denomination' => 'Ex', 'observed_at' => $time->toDateTimeString()];
                    DB::table('quotes')->updateOrInsert($keys, compact('price', 'volume', 'category'));
                    foreach (config('market.strategies') as $class) {
                        $candidate = app($class)->detect($history, $price, $volume);
                        if ($candidate === null) {
                            continue;
                        }
                        $quote = DB::table('quotes')->where($keys)->value('id');
                        DB::table('signals')->insertOrIgnore($candidate + ['quote_id' => $quote, 'review_at' => $time->addHours(6), 'status' => $hour === 192 ? 'Available' : 'Expired']);
                    }
                    $history[] = $price;
                }
            }
            app(PaperEvaluator::class)->run('fixture', CarbonImmutable::parse(self::END, 'UTC'));
        });
    }
}
