<?php

namespace App\Economy;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class OrderedExchangeOutcome
{
    /** Completed GGG hours carry average exchange ratios. Each comparison models one unit. */
    public function forSignal(object $signal, CarbonImmutable $asOf): array
    {
        if ($signal->source !== 'ggg-hourly' || ! $signal->detected_at) {
            return [];
        }

        $decision = CarbonImmutable::parse($signal->detected_at, 'UTC');
        // An hour that straddles detection includes trades from before the decision.
        $first = $decision->ceilHour()->addHour();
        $last = $decision->addHours(72)->min($asOf)->floorHour();
        $prices = DB::table('quotes')->where([
            'league' => $signal->league, 'source' => $signal->source,
            'item' => $signal->item, 'denomination' => $signal->denomination,
        ])->whereBetween('observed_at', [$first, $last])->pluck('price', 'observed_at');
        $limit = $signal->entry_budget === null ? (float) $signal->price : min($signal->entry_budget, $signal->price);
        $expiry = CarbonImmutable::parse($signal->review_at, 'UTC');
        $results = [];
        foreach ([24, 72] as $hours) {
            $end = $decision->addHours($hours);
            $status = 'Pending horizon';
            $entry = $exit = $mark = null;
            if ($end->lte($asOf)) {
                $status = 'No qualifying entry before expiry';
                for ($hour = $first; $hour->lte($end); $hour = $hour->addHour()) {
                    $time = $hour->toDateTimeString();
                    $price = $prices->get($time);
                    if ($price === null) {
                        $status = 'Unknown · missing hourly observations';
                        break;
                    }
                    if ($entry === null && $hour->lt($expiry) && $price <= $limit) {
                        $entry = ['time' => $time, 'price' => (float) $price];
                        $status = 'Entry observed without a later target';
                    } elseif ($entry !== null && $price >= $signal->target) {
                        $exit = ['time' => $time, 'price' => (float) $price];
                        $status = 'Entry followed by target';
                        break;
                    }
                }
                if ($status === 'Entry observed without a later target') {
                    $mark = (float) $prices->get($end->floorHour()->toDateTimeString());
                }
            }
            $results[$hours] = compact('status', 'entry', 'exit', 'mark');
        }

        return $results;
    }
}
