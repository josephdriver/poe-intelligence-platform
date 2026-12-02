<?php

namespace App\Economy;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class RelativeMarket
{
    /** Use only completed same-hour pairs; never carry a conversion rate through a gap. */
    public function compare(object $quote, string $benchmark): array
    {
        $scope = ['league' => $quote->league, 'source' => $quote->source, 'denomination' => $quote->denomination];
        $end = CarbonImmutable::parse($quote->observed_at, 'UTC');
        $series = DB::table('quotes')->where($scope)->whereBetween('observed_at', [$end->subHours(168), $end]);
        $asset = (clone $series)->where('item', $quote->item)->orderBy('observed_at')->pluck('price', 'observed_at');
        $other = $series->where('item', $benchmark)->pluck('price', 'observed_at');
        $rows = $x = $y = [];
        $previous = null;
        foreach ($asset as $time => $a) {
            $b = $other[$time] ?? null;
            if ($b === null || $b <= 0 || $a <= 0) {
                continue;
            }
            $t = strtotime($time.' UTC');
            if ($previous && $t - $previous['ts'] === 3600) {
                $x[] = log($a / $previous['a']);
                $y[] = log($b / $previous['b']);
            }
            $rows[$time] = $a / $b;
            $previous = ['ts' => $t, 'a' => $a, 'b' => $b];
        }
        $last = $rows[$end->toDateTimeString()] ?? null;
        $dayAgo = $rows[$end->subDay()->toDateTimeString()] ?? null;
        $n = count($x);
        $correlation = null;
        if ($n >= 24) {
            $avgX = array_sum($x) / $n;
            $avgY = array_sum($y) / $n;
            $cov = $varX = $varY = 0.0;
            foreach ($x as $i => $v) {
                $dx = $v - $avgX;
                $dy = $y[$i] - $avgY;
                $cov += $dx * $dy;
                $varX += $dx * $dx;
                $varY += $dy * $dy;
            }
            if ($varX > 0 && $varY > 0) {
                $correlation = max(-1.0, min(1.0, $cov / sqrt($varX * $varY)));
            }
        }

        return ['current' => $last, 'change' => $last !== null && $dayAgo !== null ? 100 * ($last / $dayAgo - 1) : null,
            'correlation' => $correlation, 'pairs' => $n, 'observations' => count($rows)];
    }
}
