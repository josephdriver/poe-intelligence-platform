<?php

namespace App\Economy;

use DOMDocument;
use DOMXPath;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

final class PoeVaultGuideFinder
{
    public const INDEX = 'https://www.poe-vault.com/guides/builds-for-path-of-exile';

    // Vocabulary describes mechanics and publisher tags, never individual guide URLs.
    private const FACETS = [
        'totems?|ballistas?|turrets?' => 'totems?|ballistas?',
        'bows?|archer(?:y|s)?|arrows?' => 'bows?|arrows?|archery',
        'minions?|summon(?:er|ing|s)?|pets?' => 'summon|summoner|minions?|spectres?|golems?|skeletons?|zombies?|animate weapon',
        'cheap|budget|affordable' => 'low budget',
        'ranged|distance' => 'ranged',
        'boss(?:es|ing)?' => 'boss killer',
        'mapping|maps|clear speed' => 'mapper',
    ];

    /** Search up to three live index pages and confirm the finalists on their own pages. */
    public function find(string $request, array $edition): ?array
    {
        $candidates = [];
        $url = self::INDEX;
        $deadline = microtime(true) + 7;
        for ($page = 1; $page <= 3; $page++) {
            $index = $this->fetch($url, $deadline);
            if (! $index) {
                break;
            }
            foreach ($index->query('//table//tr/th[a[@href]]') as $cell) {
                $anchor = $index->query('./a[@href]', $cell)->item(0);
                $source = $anchor->getAttribute('href');
                if (str_starts_with($source, '/guides/')) {
                    $source = 'https://www.poe-vault.com'.$source;
                }
                if (! preg_match('~^https://www\.poe-vault\.com/guides/[a-z0-9-]+$~D', $source)) {
                    continue;
                }
                $title = $this->clean($anchor->textContent);
                $tags = [];
                foreach ($index->query('.//li/a', $cell) as $tag) {
                    $tags[] = $this->clean($tag->textContent);
                }
                if (! str_contains($title, $edition['label']) || in_array('Out Of Date', $tags, true)) {
                    continue;
                }
                $match = $this->match($request, $title, $tags);
                if ($match) {
                    $candidates[$source] = compact('source', 'title', 'tags') + $match;
                }
            }
            $next = self::INDEX.'?page='.($page + 1);
            if (! $index->query('//a[@rel="next" and @href="'.$next.'"]')->length) {
                break;
            }
            $url = $next;
        }
        uasort($candidates, fn ($a, $b) => $b['score'] <=> $a['score']);
        foreach (array_slice($candidates, 0, 3) as $candidate) {
            $doc = $this->fetch($candidate['source'], $deadline);
            $title = $this->clean($doc?->evaluate('string(//h1[1])') ?? '');
            $suffix = '(PoE '.$edition['label'].' '.$edition['patch'].')';
            $name = trim(explode('(PoE ', $candidate['title'])[0]);
            if ($name === '' || ! str_contains($title, $name) || ! str_contains($title, $suffix)) {
                continue;
            }
            $name = preg_replace('/\s+(?:Build )?Guide$/i', '', $name);
            $fit = 'Matched '.implode(' and ', $candidate['evidence']).' in the publisher’s title or tags.';
            if (preg_match('/\bballista\b/i', $name)) {
                $fit .= ' Ballistas are stationary totems: you place them, then move while they attack.';
            }
            if ($candidate['tags']) {
                $fit .= ' PoE Vault lists it under '.implode(', ', array_slice($candidate['tags'], 0, 5)).'.';
            }

            Cache::put($this->stageKey($candidate['source'], $edition), $this->readStages($doc, $edition, $candidate['source'], $deadline), now()->addHours(12));
            return ['name' => mb_strimwidth($name, 0, 80), 'source' => $candidate['source'], 'pitch' => $fit];
        }

        return null;
    }

    private function stageKey(string $url, array $edition): string
    {
        return 'guide-stages-v3:'.hash('sha256', $edition['league'].'|'.$edition['patch'].'|'.$url);
    }

    public function stages(string $url, array $edition): array
    {
        if (! preg_match('~^https://www\.poe-vault\.com/guides/[a-z0-9-]+$~D', $url)) {
            return [];
        }
        return Cache::remember($this->stageKey($url, $edition), now()->addHours(12), function () use ($url, $edition) {
            $doc = $this->fetch($url, microtime(true) + 3);
            if (! $doc || ! str_contains($doc->evaluate('string(//h1[1])'), '(PoE '.$edition['label'].' '.$edition['patch'].')')) {
                return [];
            }
            return $this->readStages($doc, $edition, $url, microtime(true) + 4);
        });
    }

    private function readStages(DOMXPath $doc, array $edition, string $url, float $deadline): array
    {
        $stages = app(GuideProgression::class)->stages($doc);
        $source = $doc;
        $link = $doc->query('//article//a[starts-with(@href,"https://pobb.in/")]')->item(0);
        if (! $link && ! $stages) {
            foreach ($doc->query('//article//a[@href]') as $a) {
                $href = $a->getAttribute('href');
                if (! preg_match('~^https://www\.poe-vault\.com/guides/[a-z0-9-]+$~D', $href)
                    || ! str_starts_with($href, preg_replace('/(?:-build)?-guide$/', '', $url).'-')
                    || ! preg_match('/progression|passive tree|skill gems/i', $a->textContent)) {
                    continue;
                }
                $chapter = $this->fetch($href, $deadline);
                if ($chapter && str_contains($chapter->evaluate('string(//h1[1])'), $edition['label'])) {
                    $source = $chapter;
                    $link = $source->query('//article//a[starts-with(@href,"https://pobb.in/")]')->item(0);
                }
                break;
            }
        }
        if ($link) {
            $url = rtrim($link->getAttribute('href'), '/');
            $sets = app(PublishedBuildSets::class)->read($url, $edition['patch'], $deadline);
            if ($sets) {
                $stages[] = ['type' => 'pob', 'title' => 'Author’s linked PoB checkpoints', 'sets' => $sets,
                    'source' => $url, 'first' => 0, 'last' => 0, 'maps' => false, 'lines' => []];
            }
        }
        return $stages;
    }

    private function match(string $request, string $title, array $tags): ?array
    {
        $query = strtolower($request);
        $description = strtolower($title.' '.implode(' ', $tags));
        $evidence = [];
        foreach (self::FACETS as $terms => $matches) {
            if (! preg_match('/\b(?:'.$terms.')\b/', $query)) {
                continue;
            }
            $hit = preg_match('/\b(?:'.$matches.')\b/i', $description, $m);
            if (preg_match("/\\b(?:no|without|avoid|not|don't want) (?:any )?(?:".$terms.')\\b/', $query)) {
                if ($hit) {
                    return null;
                }

                continue;
            }
            if (! $hit && ! str_contains($query, ' or ')) {
                return null;
            }
            if ($hit) {
                $evidence[] = $m[0];
            }
        }
        // Let an unseen skill, class or mechanic match directly without registering it.
        $stop = 'a an the to for like play playing feel feeling would rather some something want find current poe path of exile guide guides builds build league one neither sounds fun prefer using try character with that does from instead please should fresh start and or any me i my what recommend check about more interested looking into as is in at do it not without but can you';
        $words = array_diff(preg_split('/[^a-z0-9]+/', $query), explode(' ', $stop));
        foreach (array_unique($words) as $word) {
            if (strlen($word) >= 3 && preg_match('/\b'.preg_quote($word, '/').'\b/i', $description)) {
                $evidence[] = $word;
            }
        }
        $evidence = array_values(array_unique($evidence));
        if (! $evidence) {
            return null;
        }

        return ['evidence' => $evidence, 'score' => count($evidence) * 5 + (int) in_array('League Starter', $tags, true)];
    }

    private function clean(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    private function fetch(string $url, float $deadline): ?DOMXPath
    {
        $remaining = $deadline - microtime(true);
        if ($remaining < 0.2) {
            return null;
        }
        try {
            $response = Http::withoutRedirecting()->withOptions(['timeout' => min(3, $remaining), 'connect_timeout' => min(2, $remaining)])
                ->withUserAgent('PoEIntelligencePlatform/1.0 (+https://github.com/josephdriver/poe-intelligence-platform)')->get($url);
        } catch (ConnectionException) {
            return null;
        }
        if (! $response->ok() || $response->body() === '' || strlen($response->body()) > 2500000) {
            return null;
        }
        $doc = new DOMDocument;
        if (! @$doc->loadHTML($response->body(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            return null;
        }

        return new DOMXPath($doc);
    }

    public static function catalogue(array $edition): array
    {
        $guides = $edition['guides'];
        foreach (DB::table('companion_found_guides')->where(['league' => $edition['league'], 'patch' => $edition['patch']])->get() as $row) {
            $guides[$row->name] ??= ['discovered' => true, 'pitch' => $row->pitch, 'source' => $row->source];
        }

        return $guides;
    }
}
