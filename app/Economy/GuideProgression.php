<?php

namespace App\Economy;

use DOMElement;
use DOMXPath;

final class GuideProgression
{
    /** Read only explicit act headings. Other guides can still be linked safely. */
    public function stages(DOMXPath $doc): array
    {
        $stages = [];
        foreach ($doc->query('//h2|//h3|//h4|//h5') as $heading) {
            $title = $this->clean($heading->textContent);
            if (! preg_match('/^Acts?\s+(\d{1,2})(?:\s*[-–—]\s*(\d{1,2}))?\b/iu', $title, $m)) {
                continue;
            }
            $lines = [];
            for ($node = $heading->nextSibling; $node; $node = $node->nextSibling) {
                if (! $node instanceof DOMElement) {
                    continue;
                }
                if (preg_match('/^h[1-6]$/', $node->tagName)) {
                    break;
                }
                if (! in_array($node->tagName, ['p', 'ul', 'ol'], true)) {
                    continue;
                }
                $parts = preg_split('~<br\s*/?>|</li>~i', $doc->document->saveHTML($node));
                foreach ($parts as $part) {
                    $line = $this->clean(html_entity_decode(strip_tags($part), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    if ($line !== '' && mb_strlen($line) <= 500) {
                        $lines[] = $line;
                    }
                }
            }
            $stages[] = ['title' => $title, 'first' => (int) $m[1], 'last' => (int) ($m[2] ?? $m[1]),
                'maps' => (bool) preg_match('/early map/i', $title), 'lines' => array_slice($lines, 0, 100)];
        }
        return $stages;
    }

    public function advice(array $stages, ?int $act, bool $maps, string $topic, ?int $level = null): string
    {
        if ($act === null && ! $maps) {
            return $stages ? implode("\n", array_column($stages, 'title')) : 'No act-specific section was verified.';
        }
        $pob = '';
        foreach ($stages as $stage) {
            if (($stage['type'] ?? null) === 'pob') {
                $pob = app(PublishedBuildSets::class)->advice($stage['sets'], $act, $level, $maps, $topic);
            }
        }
        $sections = array_filter($stages, fn ($s) => $maps ? $s['maps'] : $act >= $s['first'] && $act <= $s['last']);
        if (! $sections) {
            return $pob ?: 'No matching stage was verified in the written guide. I can look for another campaign guide.';
        }
        $out = [];
        foreach ($sections as $section) {
            $out[] = $section['title'];
            $patterns = match ($topic) {
                'tree' => ['/keystone|notable|allocate/i'],
                'gear' => ['/wands?|sceptres?|quiver|socket|resistances/i'],
                'gems' => ['/\bsupport\b|main skill|swap .* for/i'],
                default => $maps ? ['/after completing the campaign|early maps/i', '/quiver|resistance/i']
                    : ['/quest|reaches level|main skill/i', '/\bsupport\b/i', '/multiple links|two wands/i'],
            };
            foreach ($patterns as $pattern) {
                $matches = array_filter(preg_grep($pattern, $section['lines']), fn ($line) => ! preg_match('/cheap|expensive|worth [0-9]|late red maps/i', $line));
                foreach (array_slice($matches, 0, $topic === 'overview' ? 2 : 4) as $line) {
                    $out[] = $line;
                }
            }
        }
        return mb_strimwidth(implode("\n", array_unique($out)), 0, 1900, '…').($pob ? "\n".$pob : '');
    }

    public function filterTargets(array $stages, object $character): array
    {
        $targets = [];
        foreach ($stages as $stage) {
            $matches = $character->early_maps ? $stage['maps'] : $character->act !== null
                && $character->act >= $stage['first'] && $character->act <= $stage['last'];
            if (! $matches) {
                continue;
            }
            $written = implode(' ', $stage['lines']);
            if (preg_match('/two sceptres or two wands/i', $written) && preg_match('/multiple links|linked sockets/i', $written)) {
                $targets[] = 'Three-linked levelling wand or sceptre';
            }
            if (preg_match('/4-link/i', $written) && preg_match('/bow/i', $written)
                && preg_match('/ballista|explosive arrow/i', (string) $character->active_skill)) {
                $targets[] = 'Four-linked bow';
            }
        }
        return $targets;
    }

    private function clean(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text));
    }
}
