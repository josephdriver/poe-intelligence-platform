<?php

namespace App\Economy;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

final class CreatorDiscovery
{
    public function discover(string $repository, bool $mergedChanges = false): int
    {
        if (! preg_match('~^[a-zA-Z0-9_.-]+/[a-zA-Z0-9_.-]+$~D', $repository)) {
            throw new UnexpectedValueException('Invalid GitHub creator repository.');
        }
        $key = 'creator:'.hash('sha256', $repository.($mergedChanges?':pulls':':releases'));
        if (! Cache::add($key, true, 3600)) {
            return 0;
        }
        $endpoint=$mergedChanges?'pulls':'releases';
        $query=$mergedChanges?['state'=>'closed','sort'=>'updated','direction'=>'desc','per_page'=>20]:['per_page'=>10];
        $response = Http::acceptJson()->timeout(15)->get("https://api.github.com/repos/$repository/$endpoint",$query);
        if ($response->status() === 429 || ($response->status() === 403 && $response->header('X-RateLimit-Remaining') === '0')) {
            Cache::put($key, true, max(3600, (int) $response->header('Retry-After'), (int) $response->header('X-RateLimit-Reset') - time()));
        }
        $count = 0;
        foreach ($response->throw()->json() as $release) {
            $published=$mergedChanges?($release['merged_at']??null):($release['published_at']??null);
            if (!$published || ($release['draft']??false) || ($mergedChanges && CarbonImmutable::parse($published)->lt(now()->subDays(2)))) {
                continue;
            }
            $url = $release['html_url'];
            if (! str_starts_with(strtolower($url), strtolower("https://github.com/$repository/".($mergedChanges?'pull/':'releases/tag/')))) {
                throw new UnexpectedValueException('Unexpected source link.');
            }
            $count += DB::table('source_content')->insertOrIgnore(['creator' => $mergedChanges?$repository.' · planner change':$repository, 'fingerprint' => hash('sha256', $url), 'url' => $url, 'title' => mb_substr($mergedChanges?$release['title']:($release['name'] ?: $release['tag_name']), 0, 255), 'body' => mb_substr($release['body'] ?? '', 0, 12000), 'published_at' => CarbonImmutable::parse($published)->utc(), 'discovered_at' => now()]);
        }

        return $count;
    }
}
