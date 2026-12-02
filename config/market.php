<?php

use App\Economy\DiscountWithTurnover;

return [
    'strategies' => [DiscountWithTurnover::class],
    'discount' => 0.15,
    'turnover' => 120,
    'enabled' => env('MARKET_ENABLED', false),
    'league' => env('MARKET_LEAGUE'),
    'reference' => env('MARKET_REFERENCE'),
    'contact' => env('MARKET_CONTACT'),
];
