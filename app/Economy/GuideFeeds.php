<?php

namespace App\Economy;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

final class GuideFeeds
{
    private const HOSTS = ['maxroll.gg', 'www.icy-veins.com', 'icy-veins.com', 'mobalytics.gg'];

    private const MAX_BYTES = 1048576;

    private function host(string $url): ?string
    {
        $parts = parse_url($url);
        if (($parts['scheme'] ?? '') !== 'https' || isset($parts['port']) || isset($parts['user']) || ! in_array($parts['host'] ?? '', self::HOSTS, true)) {
            return null;
        }

        return str_replace('www.', '', $parts['host']);
    }

    /** The configured URLs must be feeds the publisher permits this application to poll. */
    public function poll(string $url): int
    {
        $host = $this->host($url) ?? throw new UnexpectedValueException('Unsupported publisher feed URL.');
        $key = 'guide-feed:'.hash('sha256', $url);
        if (Cache::has('guide-backoff:'.$host) || ! Cache::add($key, true, 21600)) {
            return 0;
        }
        $http = Http::timeout(12)->withoutRedirecting()->withUserAgent('WraeclastObservatory/0.2 ('.config('market.contact').')');
        if ($etag = Cache::get($key.':etag')) {
            $http = $http->withHeaders(['If-None-Match' => $etag]);
        }
        $result = $http->withOptions(['stream' => true])->get($url);
        if ($result->status() === 304) {
            return 0;
        }
        if ($result->status() === 429) {
            Cache::put('guide-backoff:'.$host, true, max(21600, (int) $result->header('Retry-After'), strtotime((string) $result->header('Retry-After')) - time()));
        }
        if (! $result->successful()) {
            throw new UnexpectedValueException('Publisher returned HTTP '.$result->status());
        }
        $stream = $result->toPsrResponse()->getBody();
        $xml = '';
        while (! $stream->eof() && strlen($xml) <= self::MAX_BYTES) {
            $part = $stream->read(8192);
            if ($part === '') {
                break;
            }
            $xml .= $part;
        }
        if (strlen($xml) > self::MAX_BYTES || stripos($xml, '<!DOCTYPE') !== false) {
            throw new UnexpectedValueException('Unsupported feed document.');
        }
        $doc = new \DOMDocument;
        if (! @$doc->loadXML($xml, LIBXML_NONET)) {
            throw new UnexpectedValueException('Invalid XML feed.');
        }
        $xpath = new \DOMXPath($doc);
        $nodes = $xpath->query('/*[local-name()="rss"]/channel/item | /*[local-name()="feed"]/*[local-name()="entry"]');
        if (! in_array($doc->documentElement->localName, ['rss', 'feed'], true)) {
            throw new UnexpectedValueException('Expected RSS or Atom.');
        }
        $count = 0;
        foreach ($nodes as $index => $node) {
            if ($index >= 40) {
                break;
            }
            $field = fn ($expr) => trim($xpath->evaluate('string('.$expr.')', $node));
            $link = $field('./*[local-name()="link" and (not(@rel) or @rel="alternate")]/@href') ?: $field('./*[local-name()="link"]');
            if ($this->host($link) !== $host || ! preg_match('~^/(?:poe-?2|path-of-exile-2)/.+~i', parse_url($link, PHP_URL_PATH) ?? '')) {
                continue;
            }
            $date = $field('./*[local-name()="published" or local-name()="pubDate"]');
            $title = $field('./*[local-name()="title"]');
            if (! $title || ! $date) {
                continue;
            }
            try {
                $time = CarbonImmutable::parse($date)->utc();
            } catch (\Exception) {
                continue;
            }
            if ($time->isFuture() || $time->lt(now()->subDays(14))) {
                continue;
            }
            $body = mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags($field('./*[local-name()="summary" or local-name()="description"]')))), 0, 2000);
            $author = $field('./*[local-name()="author"]/*[local-name()="name"]') ?: $field('./*[local-name()="creator" or local-name()="author"]');
            $link = preg_split('/[?#]/', $link)[0];
            $record = ['creator' => 'guide-feed:'.$host, 'title' => mb_substr(strip_tags($title), 0, 255), 'url' => $link, 'published_at' => $time, 'body' => $body];
            $identity = ['fingerprint' => hash('sha256', $link)];
            $count += DB::table('source_content')->insertOrIgnore($identity + $record + ['discovered_at' => now()]);
            DB::table('source_content')->where($identity)->update($record);
            DB::transaction(function () use ($link, $title, $body, $author, $time) {
                DB::table('guide_dependencies')->where(['origin' => 'feed', 'url' => rtrim($link, '/'), 'league' => config('market.league')])->delete();
                $this->match($link, $title, $body, $author, $time);
            });
        }
        if ($tag = $result->header('ETag')) {
            Cache::put($key.':etag', $tag, now()->addWeek());
        }

        return $count;
    }

    private function match(string $url, string $title, string $body, string $author, CarbonImmutable $published): void
    {
        $league = (string) config('market.league');
        if (! $author || ! $league || stripos($title.' '.$body, $league) === false) {
            return;
        }
        $builds = array_values(array_filter(config('market.guide_builds', []), fn ($build) => stripos($title, $build) !== false));
        if (count($builds) !== 1) {
            return;
        }
        $labels = app(MarketNames::class)->all();
        $items = DB::table('quotes')->where('league', $league)->whereIn('source', ['ninja-unique', 'ggg-hourly'])->groupBy('item', 'source', 'denomination')->selectRaw('MAX(id) as id,item,source,denomination')->get();
        $shortNames = DB::table('guide_item_names')->get()->groupBy('name')->filter(fn ($g) => $g->count() === 1)
            ->mapWithKeys(fn ($g) => [$g->first()->item => $g->first()->name]);
        foreach ($items as $q) {
            $name = $labels[$q->item] ?? $shortNames->get($q->item) ?? $q->item;
            // Strict affirmative wording prevents optional upgrades and negative mentions from becoming investment evidence.
            $pattern = '~(?:^|[.!?]\s+)((?:This build requires|Required item:)\s+'.preg_quote($name, '~').'(?=[.!?]|$))~iu';
            if (! preg_match($pattern, $body, $hit)) {
                continue;
            }
            app(BuildResearch::class)->record(['quote_id' => $q->id, 'url' => $url, 'build' => $builds[0], 'creator' => $author, 'published_at' => $published, 'evidence' => $hit[1], 'role' => 'required'], true);
        }
    }
}
