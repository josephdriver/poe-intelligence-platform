<?php

namespace App\Economy;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

final class CreatorDiscovery
{
    public function discover(string $repository): int
    {
        if (! preg_match('~^[a-zA-Z0-9_.-]+/[a-zA-Z0-9_.-]+$~D', $repository)) {
            throw new UnexpectedValueException('Invalid GitHub creator repository.');
        }
        $key = 'creator:'.hash('sha256', $repository);
        if (! Cache::add($key, true, 3600)) {
            return 0;
        }
        $response = Http::acceptJson()->timeout(15)->get("https://api.github.com/repos/$repository/releases", ['per_page' => 10]);
        if ($response->status() === 429 || ($response->status() === 403 && $response->header('X-RateLimit-Remaining') === '0')) {
            Cache::put($key, true, max(3600, (int) $response->header('Retry-After'), (int) $response->header('X-RateLimit-Reset') - time()));
        }
        $count = 0;
        foreach ($response->throw()->json() as $release) {
            if ($release['draft'] || ! $release['published_at']) {
                continue;
            }
            $url = $release['html_url'];
            if (! str_starts_with(strtolower($url), strtolower("https://github.com/$repository/releases/tag/"))) {
                throw new UnexpectedValueException('Unexpected source link.');
            }
            $count += DB::table('source_content')->insertOrIgnore(['creator' => $repository, 'fingerprint' => hash('sha256', $url), 'url' => $url, 'title' => mb_substr($release['name'] ?: $release['tag_name'], 0, 255), 'body' => mb_substr($release['body'] ?? '', 0, 12000), 'published_at' => CarbonImmutable::parse($release['published_at'])->utc(), 'discovered_at' => now()]);
        }

        return $count;
    }
}
