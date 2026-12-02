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
            foreach (DB::table('signals')->join('quotes', 'quotes.id', '=', 'signals.quote_id')->where('source', 'fixture')->select('signals.id', 'quotes.*', 'signals.id as signal_id', 'target')->get() as $signal) {
                foreach ([1, 6, 24, 72, 168] as $hours) {
                    $end = CarbonImmutable::parse($signal->observed_at)->addHours($hours);
                    if ($end->gt(self::END)) {
                        continue;
                    }
                    $prices = DB::table('quotes')->where(['source' => $signal->source, 'league' => $signal->league, 'denomination' => $signal->denomination, 'item' => $signal->item])->where('observed_at', '>', $signal->observed_at)->where('observed_at', '<=', $end)->orderBy('observed_at')->pluck('price');
                    if ($prices->count() !== $hours) {
                        continue;
                    }
                    $change = fn ($p) => 100 * ($p / $signal->price - 1);
                    DB::table('evaluations')->insertOrIgnore(['signal_id' => $signal->signal_id, 'hours' => $hours, 'movement' => $change($prices->last()), 'favourable' => max(0, $change($prices->max())), 'adverse' => min(0, $change($prices->min())), 'target_seen' => $prices->max() >= $signal->target]);
                }
            }
        });
    }
}
