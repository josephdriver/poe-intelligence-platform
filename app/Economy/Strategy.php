<?php

namespace App\Economy;

interface Strategy
{
    /** Return a one-unit review candidate or null. Prior quotes exclude the current hour. */
    public function detect(array $priorPrices, float $price, float $volume): ?array;
}
