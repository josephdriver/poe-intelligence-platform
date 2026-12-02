<?php

namespace App\Economy;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class PaperEvaluator
{
    public function run(string $source, CarbonImmutable $asOf): int
    {
        $count = 0;
        $last = DB::table('quotes')->where('source', $source)->where('observed_at', '<=', $asOf)->max('observed_at');
        if (! $last) {
            return 0;
        }
        $asOf = CarbonImmutable::parse($last, 'UTC');
        $signals = DB::table('signals')->join('quotes', 'quotes.id', '=', 'quote_id')->where('source', $source)->select('quotes.*', 'signals.id as signal_id', 'target', 'detected_at', 'origin')->orderBy('signals.id');
        foreach ($signals->cursor() as $s) {
            $start = CarbonImmutable::parse($s->observed_at, 'UTC');
            $series = DB::table('quotes')->where(['source' => $source, 'league' => $s->league, 'denomination' => $s->denomination, 'item' => $s->item]);
            $entryPrice = $s->price;
            if ($s->detected_at && $start->lt($s->detected_at)) {
                $decision = CarbonImmutable::parse($s->detected_at, 'UTC');
                $firstOpen = $decision->startOfHour();
                if ($firstOpen->lt($decision)) {
                    $firstOpen = $firstOpen->addHour();
                }
                $start = $firstOpen->addHour();
                if ($start->gt($asOf)) {
                    continue;
                }
                $entryPrice = (clone $series)->where('observed_at', $start)->value('price');
                if (! $entryPrice) {
                    continue;
                }
            }
            $done = DB::table('evaluations')->where('signal_id', $s->signal_id)->pluck('hours')->all();
            foreach (array_diff([1, 6, 24, 72, 168], $done) as $hours) {
                $end = $start->addHours($hours);
                if ($end->gt($asOf)) {
                    continue;
                }
                $quotes = (clone $series)->where('observed_at', '>', $start)->where('observed_at', '<=', $end)->orderBy('observed_at')->pluck('price', 'observed_at');
                if ($quotes->count() !== $hours) {
                    continue;
                }
                for ($i = 1; $i <= $hours; $i++) {
                    if (! $quotes->has($start->addHours($i)->toDateTimeString())) {
                        continue 2;
                    }
                }
                $change = fn ($p) => 100 * ($p / $entryPrice - 1);
                $count += DB::table('evaluations')->insertOrIgnore(['entry_time' => $start, 'entry_price' => $entryPrice, 'within_entry_limit' => $entryPrice <= $s->price, 'signal_id' => $s->signal_id, 'hours' => $hours, 'movement' => $change($quotes->last()), 'favourable' => max(0, $change($quotes->max())), 'adverse' => min(0, $change($quotes->min())), 'target_seen' => $quotes->max() >= $s->target]);
            }
        }

        return $count;
    }
}
