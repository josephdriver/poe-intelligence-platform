<?php

namespace App\Economy;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class BuildCompanion
{
    public function command(string $text): ?string
    {
        $text = trim($text, " \t\r\n.!?");
        $gamePattern = '(?:poe|path of exile)\s*([12])';
        $start = preg_match('/\b(?:starter builds?|(?:pick|choose) (?:me )?a build|builds? (?:to start|for a new character))\b/i', $text) === 1;
        if (!$start && preg_match('/\b(?:poe|path of exile)\s*1\b/i', $text)) {
            $start = (bool) preg_match('/\b(?:what|which|recommend|suggest|looking for|help me find)\b.*\b(?:play|starter|builds?|roll)\b/i', $text)
                && !preg_match('/\b(?:upgrade|level|gear|boss|popular)\b/i', $text);
        }
        $choice = preg_match('/^use (.{1,80}) for ([a-z0-9_-]{1,32}) in '.$gamePattern.'$/iD', $text, $pick) === 1;
        $upgrade = preg_match('/^what should ([a-z0-9_-]{1,32}) upgrade in '.$gamePattern.' at level (\d{1,3}) act (\d{1,2})$/iD', $text, $progress) === 1;
        if (! $start && ! $choice && ! $upgrade) {
            return null;
        }

        preg_match_all('/\b'.$gamePattern.'\b/i', $text, $gameMatches);
        if (count(array_unique($gameMatches[1])) !== 1) {
            return 'Which game, PoE 1 or PoE 2? I keep their builds separate.';
        }
        $game = 'poe'.($choice ? $pick[3] : ($upgrade ? $progress[2] : $gameMatches[1][0]));
        $label = 'PoE '.substr($game, -1);
        $edition = config("build_companion.$game");
        if ($edition && $start && $game !== 'poe1') {
            app(Poe1PlaySession::class)->focus($game, $edition['league']);
        }
        if (! $edition || now('UTC')->greaterThanOrEqualTo(CarbonImmutable::parse($edition['review_before']))) {
            return "I don’t have a current, verified starter list for {$label}. I won’t reuse an older league or patch’s guide.";
        }
        $scope = ['game' => $game, 'league' => $edition['league']];
        $header = $label.' · '.($edition['label'] ?? $edition['league']).' · '.$edition['patch'];
        $guides = $game === 'poe1' ? PoeVaultGuideFinder::catalogue($edition) : $edition['guides'];

        if ($choice) {
            foreach ($guides as $name => $guide) {
                if (strcasecmp($name, $pick[1]) !== 0) {
                    continue;
                }
                $profile = DB::table('companion_character_builds')->where($scope + ['character_key' => strtolower($pick[2])]);
                if ($game === 'poe1' && $profile->value('build') !== $name) {
                    $profile->update(['target_status' => null]);
                }
                DB::table('companion_character_builds')->upsert([
                    $scope + ['character_key' => strtolower($pick[2]), 'character_name' => $pick[2], 'build' => $name, 'updated_at' => now()],
                ], ['game', 'league', 'character_key'], ['character_name', 'build', 'updated_at']);

                $session = app(Poe1PlaySession::class);
                $session->focus($game, $edition['league'], $name, $pick[2]);
                if ($game === 'poe1') {
                    return "{$header}\nSaved {$name} for {$pick[2]}.\n".$session->overview($name, $guide)."\nTell me your act, level and current skill.";
                }
                return "{$header}\nSaved {$name} for {$pick[2]}.\n{$guide['start']}\n{$guide['source']}";
            }

            return "{$header}\nThat build name isn’t in my checked guide list. Ask for starter builds for {$label} and use one of the names shown.";
        }

        if ($upgrade) {
            $profile = DB::table('companion_character_builds')->where($scope + ['character_key' => strtolower($progress[1])])->first();
            $guide = $profile ? $guides[$profile->build] ?? null : null;
            $level = (int) $progress[3];
            $act = (int) $progress[4];
            if (! $guide) {
                $nearest = DB::table('companion_character_builds')->where($scope)->orderByDesc('updated_at')->limit(20)->pluck('character_name')
                    ->mapWithKeys(fn ($name) => [$name => levenshtein(strtolower($name), strtolower($progress[1]))])->sort();
                $best = $nearest->first();
                if ($best !== null && $best <= 2 && $nearest->filter(fn ($distance) => $distance === $best)->count() === 1) {
                    return "{$header}\nDid you mean {$nearest->keys()->first()}? Repeat the question using that character name.";
                }

                return "{$header}\nNo checked build is saved for {$progress[1]}. Tell me which starter you want to use for that character.";
            }
            if ($level < 1 || $level > 100 || $act < 1 || $act > ($game === 'poe1' ? 10 : 4)) {
                return "{$header}\nCheck the level and act. This guide slice covers numbered campaign acts in the current patch.";
            }
            if ($game === 'poe1') {
                $session = app(Poe1PlaySession::class);
                $session->focus($game, $edition['league'], $profile->build, $profile->character_name);
                return $session->command("Act {$act}, level {$level}");
            }
            $next = $act === 1 && $level <= 13
                ? $guide['start']
                : 'I haven’t checked a specific gear step for that level and act yet. Open the matching campaign section in the guide.';
            return "{$header}\n{$profile->character_name}, level {$level}, act {$act} · {$profile->build}\n{$next}\nI haven’t seen your gear or vendor inventory.\n{$guide['source']}";
        }

        app(Poe1PlaySession::class)->focus($game, $edition['league']);
        $lines = [$header, 'Two guide-backed starters, not a popularity ranking:'];
        foreach (array_slice($guides, 0, 2, true) as $name => $guide) {
            $lines[] = "{$name}: {$guide['pitch']}\n{$guide['source']}";
        }
        if ($game === 'poe1') {
            $lines[] = 'RF needs enough regeneration to sustain the skill and uses Fire Trap on bosses. Cyclone needs a suitable weapon for single-target damage. No checked popularity sample for this league.';
            $lines[] = 'Tell me what sounds fun, or say “Pick RF Chieftain” or “Pick Cyclone Slayer”.';
        }
        $first = array_key_first($guides);
        $lines[] = "To pick one, say “Use {$first} for CharacterName in {$label}.”";

        return implode("\n\n", $lines);
    }
}
