<?php

namespace App\Economy;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class PaperEvaluator
{
    private const HORIZONS = [1, 6, 24, 72, 168];

    public function run(string $source, CarbonImmutable $asOf): int
    {
        $signals = DB::table('signals')->join('quotes', 'quotes.id', '=', 'quote_id')
            ->where('source', $source)->where('observed_at', '<=', $asOf)
            ->orderBy('league')->orderBy('denomination')->orderBy('item')->orderBy('observed_at')->orderBy('signals.id')
            ->select('signals.id', 'league', 'denomination', 'item', 'observed_at', 'price', 'target', 'detected_at');
        $group = null;
        $count = 0;
        $batch = [];
        foreach ($signals->cursor() as $signal) {
            $timestamp = strtotime($signal->observed_at.' UTC');
            $key = [$signal->league, $signal->denomination, $signal->item, intdiv($timestamp, 604800)];
            if ($batch && $key !== $group) {
                $count += $this->evaluateWeek($source, $batch, $asOf);
                $batch = [];
            }
            $batch[] = $signal;
            $group = $key;
        }

        return $count + ($batch ? $this->evaluateWeek($source, $batch, $asOf) : 0);
    }

    /** A week of predictions for one series shares the same bounded price path. */
    private function evaluateWeek(string $source, array $signals, CarbonImmutable $asOf): int
    {
        $first = $signals[0];
        $times = [];
        foreach ($signals as $signal) {
            $start = strtotime($signal->observed_at.' UTC');
            if ($signal->detected_at && $signal->detected_at > $signal->observed_at) {
                $detected = strtotime($signal->detected_at.' UTC');
                $start = (intdiv($detected + 3599, 3600) + 1) * 3600;
            }
            if ($start + 3600 <= $asOf->timestamp) {
                $times[$signal->id] = $start;
            }
        }
        if (! $times) {
            return 0;
        }
        $series = DB::table('quotes')->where(['source' => $source, 'league' => $first->league, 'denomination' => $first->denomination, 'item' => $first->item]);
        $prices = [];
        foreach ($series->whereBetween('observed_at', [gmdate('Y-m-d H:i:s', min($times)), gmdate('Y-m-d H:i:s', min($asOf->timestamp, max($times) + 168 * 3600))])->get(['price', 'observed_at']) as $quote) {
            $prices[strtotime($quote->observed_at.' UTC')] = (float) $quote->price;
        }
        if (! $prices) {
            return 0;
        }
        $done = [];
        foreach (DB::table('evaluations')->whereIntegerInRaw('signal_id', array_keys($times))->get(['signal_id', 'hours']) as $evaluation) {
            $done[$evaluation->signal_id][$evaluation->hours] = true;
        }
        $written = 0;
        $rows = [];
        foreach ($signals as $signal) {
            $start = $times[$signal->id] ?? null;
            $entry = $prices[$start] ?? null;
            if (! $entry || count($done[$signal->id] ?? []) === count(self::HORIZONS)) {
                continue;
            }
            $high = $low = $entry;
            $targetSeen = false;
            for ($hour = 1; $hour <= 168; $hour++) {
                $price = $prices[$start + $hour * 3600] ?? null;
                if ($price === null) {
                    break;
                }
                $high = max($high, $price);
                $low = min($low, $price);
                $targetSeen = $targetSeen || $price >= (float) $signal->target;
                if (! in_array($hour, self::HORIZONS, true) || isset($done[$signal->id][$hour])) {
                    continue;
                }
                $rows[] = ['signal_id' => $signal->id, 'hours' => $hour, 'entry_time' => gmdate('Y-m-d H:i:s', $start),
                    'entry_price' => $entry, 'within_entry_limit' => $entry <= (float) $signal->price,
                    'movement' => 100 * ($price / $entry - 1), 'favourable' => 100 * ($high / $entry - 1), 'adverse' => 100 * ($low / $entry - 1),
                    'target_seen' => $targetSeen];
                if (count($rows) >= 80) {
                    $written += DB::table('evaluations')->insertOrIgnore($rows);
                    $rows = [];
                }
            }
        }

        return $written + ($rows ? DB::table('evaluations')->insertOrIgnore($rows) : 0);
    }
}
