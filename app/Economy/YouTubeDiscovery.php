<?php

namespace App\Economy;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

final class YouTubeDiscovery
{
    public function poll(string $channel, string $key): int
    {
        if (! preg_match('/^UC[A-Za-z0-9_-]{22}$/D', $channel)) {
            throw new UnexpectedValueException('Invalid YouTube channel ID.');
        }
        if (! Cache::add("youtube:$channel:poll", true, 21600)) {
            return 0;
        }
        $client = Http::timeout(15)->withHeaders(['X-Goog-Api-Key' => $key]);
        $base = 'https://www.googleapis.com/youtube/v3/';
        $playlist = Cache::remember("youtube:$channel:uploads", 86400, fn () => $client->get($base.'channels', ['part' => 'contentDetails', 'id' => $channel])->throw()->json('items.0.contentDetails.relatedPlaylists.uploads'));
        if (! is_string($playlist) || ! $playlist) {
            throw new UnexpectedValueException('Channel uploads playlist unavailable.');
        }
        $response = $client->get($base.'playlistItems', ['part' => 'contentDetails', 'playlistId' => $playlist, 'maxResults' => 10])->throw();
        $ids = collect($response->json('items'))->pluck('contentDetails.videoId')->filter(fn ($id) => is_string($id) && preg_match('/^[\w-]{11}$/D', $id))->all();
        if (! $ids) {
            return 0;
        }
        $videos = $client->get($base.'videos', ['part' => 'snippet,statistics', 'id' => implode(',', $ids)])->throw()->json('items');
        $count = 0;
        foreach ($videos as $video) {
            $s = $video['snippet'];
            if ($s['channelId'] !== $channel || ! in_array($video['id'], $ids, true)) {
                continue;
            }
            $url = 'https://www.youtube.com/watch?v='.$video['id'];
            $identity = ['fingerprint' => hash('sha256', $url)];
            $metadata = ['creator' => "youtube:$channel", 'url' => $url, 'title' => mb_substr($s['title'], 0, 255), 'body' => mb_substr($s['description'], 0, 2500), 'published_at' => CarbonImmutable::parse($s['publishedAt'])->utc()];
            $number = filter_var($video['statistics']['viewCount'] ?? null, FILTER_VALIDATE_INT);
            // Keep public metadata briefly. A subsequent fetch refreshes or removes old observations.
            $published = CarbonImmutable::parse($s['publishedAt']);
            if ($published->lt(now()->subDays(28))) {
                continue;
            }
            $count += DB::table('source_content')->insertOrIgnore($identity + $metadata + ['discovered_at' => now()]);
            DB::table('source_content')->where($identity)->update($metadata);
            if ($number !== false) {
                Cache::put('youtube:views:'.$video['id'], ['views' => $number, 'observed_at' => now()->toIso8601String(), 'age_minutes' => (int) $published->diffInMinutes(now())], 21600);
            }
        }

        return $count;
    }
}
