<?php

namespace App\Economy;

use Carbon\CarbonImmutable;

final class PracticeRouteReview
{
    public function sessions(string $league): ?array
    {
        $case = json_decode(file_get_contents(database_path('fixtures/practice-route.json')), true, flags: JSON_THROW_ON_ERROR);
        if ($case['league'] !== $league) {
            return null;
        }

        $anchor = CarbonImmutable::parse($case['observed_at'], 'UTC');
        $now = CarbonImmutable::now('UTC');
        $rows = [];
        foreach ([-2, -1, 0, 1, 2, 3] as $day) {
            $hour = $anchor->addDays($day);
            $at = $hour->toDateTimeString();
            $direct = $middle = $out = null;
            $status = 'Pending';
            if ($hour->lte($now)) {
                $item = $case['item'];
                $via = $case['via'];
                $end = PracticeStash::EXALT;
                $edges = HourlyExchange::edges($league, $at, [$item, $via, $end]);
                $direct = HourlyExchange::received($case['units'], $edges[$item][$end] ?? null);
                $middle = HourlyExchange::received($case['units'], $edges[$item][$via] ?? null);
                if ($middle !== null) {
                    $out = $middle === 0 ? 0 : HourlyExchange::received($middle, $edges[$via][$end] ?? null);
                }
                $status = isset($direct, $out) ? 'Observed' : 'Insufficient pair data';
            }
            $rows[] = ['at' => $at, 'day' => $day, 'status' => $status, 'direct' => $direct, 'middle' => $middle,
                'out' => $out, 'extra' => isset($direct, $out) ? $out - $direct : null];
        }

        return ['case' => $case, 'rows' => $rows];
    }
}
