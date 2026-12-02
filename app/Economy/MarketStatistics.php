<?php

namespace App\Economy;

final class MarketStatistics
{
    /** Descriptive statistics over equally spaced price observations, oldest first. */
    public static function window(array $prices): array
    {
        if (count($prices) < 2 || min($prices) <= 0) {
            return ['change' => null, 'mean' => null, 'volatility' => null];
        }
        $changes = [];
        for ($i = 1; $i < count($prices); $i++) {
            $changes[] = 100 * log($prices[$i] / $prices[$i - 1]);
        }
        $meanChange = array_sum($changes) / count($changes);
        $variance = array_sum(array_map(fn ($v) => ($v - $meanChange) ** 2, $changes)) / count($changes);

        return ['change' => 100 * (end($prices) / $prices[0] - 1), 'mean' => array_sum($prices) / count($prices), 'volatility' => sqrt($variance)];
    }
}
