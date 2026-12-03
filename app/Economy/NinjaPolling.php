<?php

namespace App\Economy;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

final class NinjaPolling
{
    public function get(string $key, string $provider, string $url, array $params, string $contact, int $interval): ?Response
    {
        if (Cache::has('ninja:backoff') || Cache::has('ninja-uniques:backoff') || ! Cache::add("$key:cooldown", true, $interval)) {
            return null;
        }
        $request = Http::withUserAgent("WraeclastObservatory/0.2 ($contact)")->timeout(20);
        if ($etag = Cache::get("$key:etag")) {
            $request = $request->withHeaders(['If-None-Match' => $etag]);
        }
        $response = $request->get($url, $params);
        if ($response->status() === 429) {
            $retry = (string) $response->header('Retry-After');
            $seconds = ctype_digit($retry) ? (int) $retry : (strtotime($retry) ?: 0) - time();
            Cache::put('ninja:backoff', true, max(3600, $seconds));
        }
        if (preg_match('/(?:^|,)\s*max-age\s*=\s*"?(\d+)/i', (string) $response->header('Cache-Control'), $match)) {
            $remaining = (int) $match[1] - (int) $response->header('Age');
            if ($remaining > $interval) {
                Cache::put("$key:cooldown", true, $remaining);
            }
        }
        $response->throw();
        if ($response->status() === 304 || ($response->successful() && Cache::get("$key:body") === hash('sha256', $response->body()))) {
            if ($response->successful()) {
                $this->committed($key,$response);
            } elseif ($tag=$response->header('ETag')) {
                Cache::put("$key:etag",$tag,now()->addWeek());
            }
            DB::table('provider_runs')->insert(['provider' => $provider, 'result' => 'Unchanged', 'inserted' => 0, 'checked_at' => now()]);

            return null;
        }

        return $response;
    }

    /** Save validators only after normalisation and persistence succeed. */
    public function committed(string $key, Response $response): void
    {
        Cache::put("$key:body", hash('sha256', $response->body()), now()->addWeek());
        if ($etag = $response->header('ETag')) {
            Cache::put("$key:etag", $etag, now()->addWeek());
        } else {
            Cache::forget("$key:etag");
        }
    }
}
