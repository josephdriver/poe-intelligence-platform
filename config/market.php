<?php

use App\Economy\DiscountWithTurnover;

return [
    'owner_hash'=>env('OWNER_PASSWORD_HASH'),
    'local_model'=>env('LOCAL_EXTRACTION_MODEL'),
    'quiet_start'=>env('TELEGRAM_QUIET_START_UTC'),
    'quiet_end'=>env('TELEGRAM_QUIET_END_UTC'),
    'telegram_scheduled'=>env('TELEGRAM_SCHEDULED',false),
    'telegram_token'=>env('TELEGRAM_BOT_TOKEN'),
    'telegram_chat'=>env('TELEGRAM_OWNER_CHAT'),
    'telegram_secret'=>env('TELEGRAM_WEBHOOK_SECRET'),
    'creators'=>array_filter(array_map('trim',explode(',', env('COMMUNITY_CREATORS','PathOfBuildingCommunity/PathOfBuilding-PoE2')))),
    'strategies' => [DiscountWithTurnover::class],
    'discount' => 0.15,
    'turnover' => 120,
    'enabled' => env('MARKET_ENABLED', false),
    'league' => env('MARKET_LEAGUE'),
    'reference' => env('MARKET_REFERENCE'),
    'contact' => env('MARKET_CONTACT'),
];
