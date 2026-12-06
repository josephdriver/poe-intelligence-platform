<?php

namespace App\Economy;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

final class YouTubeDiscovery
{
    public function poll(string $channel, ?string $key): int
    {
        if (! preg_match('/^UC[A-Za-z0-9_-]{22}$/D', $channel)) {
            throw new UnexpectedValueException('Invalid YouTube channel ID.');
        }
        if (! Cache::add("youtube:$channel:poll", true, 21600)) {
            return 0;
        }
        $videos = $key ? $this->apiVideos($channel, $key) : $this->feedVideos($channel);
        $count = 0;
        foreach ($videos as $video) {
            $s = $video['snippet'];
            if ($s['channelId'] !== $channel || ! preg_match('/^[A-Za-z0-9_-]{11}$/D', $video['id']) || ! $s['title'] || ! $s['publishedAt']) {
                continue;
            }
            $url = 'https://www.youtube.com/watch?v='.$video['id'];
            $identity = ['fingerprint' => hash('sha256', $url)];
            $metadata = ['creator' => "youtube:$channel", 'url' => $url, 'title' => mb_substr($s['title'], 0, 255), 'body' => mb_substr($s['description'], 0, 5000), 'published_at' => CarbonImmutable::parse($s['publishedAt'])->utc()];
            $number = filter_var($video['statistics']['viewCount'] ?? null, FILTER_VALIDATE_INT);
            // Keep public metadata briefly. A subsequent fetch refreshes or removes old observations.
            $published = CarbonImmutable::parse($s['publishedAt']);
            if ($published->isFuture() || $published->lt(now()->subDays(28))) {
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

    private function apiVideos(string $channel, string $key): array
    {
        $client = Http::timeout(15)->withHeaders(['X-Goog-Api-Key' => $key]);
        $base = 'https://www.googleapis.com/youtube/v3/';
        $playlist = Cache::remember("youtube:$channel:uploads", 86400, fn () => $client->get($base.'channels', ['part' => 'contentDetails', 'id' => $channel])->throw()->json('items.0.contentDetails.relatedPlaylists.uploads'));
        if (! is_string($playlist) || ! $playlist) {
            throw new UnexpectedValueException('Channel uploads playlist unavailable.');
        }
        $response = $client->get($base.'playlistItems', ['part' => 'contentDetails', 'playlistId' => $playlist, 'maxResults' => 10])->throw();
        $ids = collect($response->json('items'))->pluck('contentDetails.videoId')->filter(fn ($id) => is_string($id) && preg_match('/^[\w-]{11}$/D', $id))->all();
        if (! $ids) {
            return [];
        }
        $videos = $client->get($base.'videos', ['part' => 'snippet,statistics', 'id' => implode(',', $ids)])->throw()->json('items');
        return array_filter($videos, fn ($video) => in_array($video['id'], $ids, true));
    }

    private function feedVideos(string $channel): array
    {
        $response = Http::timeout(15)->withoutRedirecting()->withOptions(['stream' => true])
            ->get('https://www.youtube.com/feeds/videos.xml', ['channel_id' => $channel])->throw();
        $stream = $response->toPsrResponse()->getBody();
        $xml = '';
        while (! $stream->eof() && strlen($xml) <= 1048576) {
            $part = $stream->read(8192);
            if ($part === '') {
                break;
            }
            $xml .= $part;
        }
        $doc = new \DOMDocument;
        if (strlen($xml) > 1048576 || stripos($xml, '<!DOCTYPE') !== false || ! @$doc->loadXML($xml, LIBXML_NONET)) {
            throw new UnexpectedValueException('Invalid channel feed.');
        }
        $path = new \DOMXPath($doc);
        $path->registerNamespace('atom', 'http://www.w3.org/2005/Atom');
        $path->registerNamespace('yt', 'http://www.youtube.com/xml/schemas/2015');
        $path->registerNamespace('media', 'http://search.yahoo.com/mrss/');
        if (! in_array($path->evaluate('string(/atom:feed/yt:channelId)'), [$channel, substr($channel, 2)], true)) {
            throw new UnexpectedValueException('Unexpected channel feed.');
        }
        $videos = [];
        foreach ($path->query('/atom:feed/atom:entry') as $entry) {
            $field = fn ($name) => trim($path->evaluate("string($name)", $entry));
            $videos[] = ['id' => $field('yt:videoId'), 'snippet' => ['channelId' => $field('yt:channelId'),
                'title' => $field('atom:title'), 'publishedAt' => $field('atom:published'), 'description' => $field('media:group/media:description')]];
        }

        return $videos;
    }
}
