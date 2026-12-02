<?php

namespace App\Economy;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class HoldingReview
{
    /** A sale review requires both a premium and expanding traded volume. */
    public function assess(object $lot): ?array
    {
        if ($lot->source !== 'ggg-hourly' || $lot->remaining <= 0) {
            return null;
        }
        $series = DB::table('quotes')->where([
            'source' => $lot->source, 'league' => $lot->league, 'denomination' => $lot->denomination, 'item' => $lot->item,
        ]);
        $last = (clone $series)->latest('observed_at')->first();
        if (! $last || now('UTC')->subHours(2)->gt($last->observed_at)) {
            return null;
        }
        $hour = CarbonImmutable::parse($last->observed_at, 'UTC');
        $prior = $series->whereBetween('observed_at', [$hour->subHours(24), $hour->subHour()])->whereNotNull('volume')->get(['price', 'volume']);
        if ($prior->count() < 18) {
            return null;
        }
        $medianPrice = $prior->median('price');
        $medianVolume = $prior->median('volume');
        if ($medianVolume <= 0 || $last->price < 1.15 * $medianPrice || $last->volume < 1.5 * $medianVolume) {
            return null;
        }

        return ['premium' => 100 * ($last->price / $medianPrice - 1), 'turnover' => $last->volume / $medianVolume, 'at' => $last->observed_at];
    }
}
