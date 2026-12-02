<?php

namespace App\Economy;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class Operations
{
    public static function heartbeat(string $component): void
    {
        Cache::put("health:$component", now()->timestamp, now()->addDays(2));
    }

    public function snapshot(): array
    {
        $components = [];
        foreach (['scheduler', 'worker'] as $component) {
            $seen = Cache::get("health:$component");
            $components[$component] = ['status' => $seen === null ? 'Unobserved' : (now()->timestamp - $seen <= 180 ? 'Recent heartbeat' : 'Stale heartbeat'), 'last' => $seen ? gmdate('Y-m-d H:i:s', $seen) : null];
        }
        $usage = DB::table('ai_extractions')->where('day', now('UTC')->toDateString())->selectRaw('COUNT(*) as attempts, COALESCE(SUM(input_tokens),0) as input_tokens, COALESCE(SUM(output_tokens),0) as output_tokens, COALESCE(SUM(allocated_microusd),0) as allocated')->first();

        return ['components' => $components, 'usage' => $usage, 'runs' => DB::table('provider_runs')->latest('id')->limit(12)->get(),
            'remote' => config('market.ai_remote'), 'budget' => config('market.ai_daily_usd'), 'failed_jobs' => DB::table('failed_jobs')->count()];
    }
}
