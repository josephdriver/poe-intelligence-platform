<?php

namespace App\Economy;

use Illuminate\Support\Facades\DB;

final class GearDecision
{
    public function reply(string $text): ?string
    {
        if (!preg_match('/^(?:compare (?:these|my) items|would you equip this(?: or save it for my alt)?)[?:.!]?\s*\n(.*)$/isD', trim($text), $m)) {
            return null;
        }
        $session = DB::table('companion_play_sessions')->where('owner','telegram')->first();
        if (! $session?->character_key) {
            return 'Which character and game should I compare these for?';
        }
        $items = preg_split('/(?=^Item Class:)/m', trim(str_replace("\r", '', $m[1])), -1, PREG_SPLIT_NO_EMPTY);
        if (count($items) !== 2 || strlen($text) > 14000) {
            return 'Paste the equipped item first, then the candidate, each starting with Item Class. For a single item use /vendor.';
        }
        [$equipped, $candidate] = array_map(fn ($item) => $this->read($item), $items);
        if (! $equipped || ! $candidate || $equipped['class'] !== $candidate['class']) {
            return 'I need two identified items for the same gear slot to compare the pasted details.';
        }
        $lines = ["{$session->character_key} · {$session->game} · {$session->league}", "Equipped {$equipped['base']} → candidate {$candidate['base']}."];
        if ($session->game === 'poe1') {
            $lines[] = "Largest linked group from the paste: {$equipped['links']} → {$candidate['links']}.";
        }
        foreach (['maximum Life','Fire Resistance','Cold Resistance','Lightning Resistance'] as $mod) {
            $a = $equipped['mods'][$mod] ?? 0;
            $b = $candidate['mods'][$mod] ?? 0;
            if ($a !== $b) {
                $lines[] = "Explicit single-stat $mod on these items: $a → $b.";
            }
        }
        $alts = DB::table('companion_watch_bases')->where(['game' => $session->game, 'league' => $session->league, 'base' => $candidate['base']])
            ->where('character_key', '!=', $session->character_key)->pluck('character_key')->all();
        if ($alts) {
            $lines[] = 'Keep for inspection by '.implode(', ', $alts).'; this base is on their watchlist.';
        }
        $lines[] = $session->game === 'poe1' && $candidate['links'] < $equipped['links']
            ? 'Keep your equipped item until you can preserve the links your skill uses.'
            : 'Check requirements and other rolls before equipping. Use a private PoB export for the whole-build effect.';
        if ($session->build) {
            DB::table('companion_play_facts')->updateOrInsert(['game' => $session->game, 'league' => $session->league,
                'character_key' => $session->character_key, 'build' => $session->build, 'fact' => 'gear_choice'],
                ['value' => mb_substr($equipped['base'].' or '.$candidate['base'], 0, 160), 'reported_at' => now('UTC')]);
        }
        return implode("\n", $lines);
    }

    private function read(string $item): ?array
    {
        $header = preg_split('/\n-{4,}\n/', trim($item), 2)[0];
        $names = explode("\n", $header);
        if (count($names) < 3 || ! preg_match('/^Item Class: (.{1,50})$/', $names[0], $class)
            || preg_match('/^Unidentified$/m', $item)) {
            return null;
        }
        $links = 0;
        if (preg_match('/^Sockets: ([RGBWAD -]+)$/m', $item, $socket)) {
            foreach (explode(' ', trim($socket[1])) as $group) {
                $links = max($links, substr_count($group, '-') + 1);
            }
        }
        $mods = [];
        preg_match_all('/^\+(\d+)%? to (maximum Life|Fire Resistance|Cold Resistance|Lightning Resistance)(?: \(implicit\))?$/m', $item, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $mods[$match[2]] = ($mods[$match[2]] ?? 0) + (int) $match[1];
        }
        return ['class' => $class[1], 'base' => end($names), 'links' => $links, 'mods' => $mods];
    }
}
