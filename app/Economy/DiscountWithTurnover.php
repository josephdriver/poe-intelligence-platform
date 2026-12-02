<?php

namespace App\Economy;

final class DiscountWithTurnover implements Strategy
{
    public function detect(array $priorPrices, float $price, float $volume): ?array
    {
        if (count($priorPrices) < 24) {
            return null;
        }
        $baseline = array_sum(array_slice($priorPrices, -24)) / 24;
        if ($price >= (1 - config('market.discount')) * $baseline || $volume < config('market.turnover')) {
            return null;
        }

        return ['strategy' => 'Discount with turnover', 'version' => '1', 'target' => $baseline];
    }
}
