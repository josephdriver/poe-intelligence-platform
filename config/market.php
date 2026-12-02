<?php

use App\Economy\DiscountWithTurnover;

return [
    'owner_hash' => env('OWNER_PASSWORD_HASH'),
    'ai_remote' => env('AI_REMOTE_ENABLED', false),
    'ai_model' => env('AI_MODEL'),
    'ai_endpoint' => env('AI_CHAT_ENDPOINT'),
    'ai_key' => env('AI_API_KEY'),
    'ai_daily_usd' => env('AI_DAILY_BUDGET_USD', 0),
    'ai_input_rate' => env('AI_INPUT_USD_PER_MILLION', 0),
    'ai_output_rate' => env('AI_OUTPUT_USD_PER_MILLION', 0),
    'local_model' => env('LOCAL_EXTRACTION_MODEL'),
    'quiet_start' => env('TELEGRAM_QUIET_START_UTC'),
    'quiet_end' => env('TELEGRAM_QUIET_END_UTC'),
    'telegram_scheduled' => env('TELEGRAM_SCHEDULED', false),
    'telegram_digest' => env('TELEGRAM_DAILY_DIGEST', false),
    'telegram_token' => env('TELEGRAM_BOT_TOKEN'),
    'telegram_chat' => env('TELEGRAM_OWNER_CHAT'),
    'telegram_secret' => env('TELEGRAM_WEBHOOK_SECRET'),
    'aliases' => json_decode(env('MARKET_ITEM_ALIASES', '{}') ?: '{}', true, flags: JSON_THROW_ON_ERROR),
    'youtube_key' => env('YOUTUBE_API_KEY'),
    'youtube_channels' => array_filter(array_map('trim', explode(',', env('YOUTUBE_CHANNELS', '') ?: ''))),
    'creators' => array_filter(array_map('trim', explode(',', env('COMMUNITY_CREATORS', 'PathOfBuildingCommunity/PathOfBuilding-PoE2')))),
    'ninja_enabled' => env('NINJA_ENABLED', false),
    'strategies' => [DiscountWithTurnover::class],
    'discount' => 0.15,
    'turnover' => 120,
    'enabled' => env('MARKET_ENABLED', false),
    'league' => env('MARKET_LEAGUE'),
    'reference' => env('MARKET_REFERENCE'),
    'contact' => env('MARKET_CONTACT'),
];
