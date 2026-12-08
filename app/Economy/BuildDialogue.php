<?php

namespace App\Economy;

use Illuminate\Support\Facades\DB;

final class BuildDialogue
{
    public function reply(string $text, object $session, array $guides): ?string
    {
        if (strlen($text) > 480 || str_contains($text, "\n") || str_starts_with($text, '/')
            || preg_match('/\b(?:poe|path of exile)\s*[12]\b|\b(?:mute|undo|skip|show fewer|vendor|stash|price|filter|equipped|starter builds?|switch to character)\b/i', $text)) {
            return null;
        }
        $words = strtolower(str_replace('’', "'", $text));
        $play = app(Poe1PlaySession::class);
        if (! $session->build && ! $session->lookup_request) {
            $names = array_keys($guides);
            if (preg_match("/^(?:(?:ok|okay|yeah)[, ]+)?(?:let's (?:go with|play|try)|i'll (?:go with|play|try)|pick) (?:the )?(rf|righteous fire|chieftain|cyclone|slayer)(?: one| build)?$/i", $words, $pick)) {
                return $play->command('Pick '.(in_array($pick[1], ['cyclone', 'slayer'], true) ? 'Cyclone Slayer' : 'RF Chieftain'));
            }
            // A reference to "that one" requires an actual recommendation in this shortlist.
            if (preg_match("/^(?:(?:ok|okay|yeah|yep|sure)[, ]+)?(?:let's (?:go with|do|try)|i'll (?:take|play|try)|i choose|sold on) (?:the )?(first|second|other|that|this)(?: one| option| build)?(?: please)?$/i", $words, $choice)) {
                $selected = match ($choice[1]) {
                    'first' => $names[0], 'second' => $names[1],
                    'other' => $session->suggested_build ? ($session->suggested_build === $names[0] ? $names[1] : $names[0]) : null,
                    default => $session->suggested_build,
                };

                return $selected ? $play->command("Pick $selected") : 'Which one sounds right to you, RF Chieftain or Cyclone Slayer?';
            }
        }
        if ($session->build && ! $session->character_key) {
            if (preg_match('/^[A-Za-z][A-Za-z0-9_-]{1,31}$/D', $text) && ! preg_match('/^(?:ok|okay|sure|yes|no|maybe|help|thanks|overview|roadmap|progression|why|what|wait|cancel)$/i', $text)) {
                return $play->command('My character is '.$text);
            }
            if (preg_match('/^(?:call (?:me|them|him|her|my character) |(?:my |the )?name(?: is|[’\x27]s) )([a-z0-9_-]{1,32})$/i', $text, $m)) {
                return $play->command('My character is '.$m[1]);
            }
        }
        // Existing exact commands, lookup consent and supplied item text have their own handlers.
        if (preg_match('/^(?:pick |use |my character is |act |level |still using |using |what should .+ upgrade in |keeping for later|my progress|what[’\x27]s next$|overview$|roadmap$)/iu', $text)
            || ($session->lookup_request && preg_match('/^(?:yes|look further|find a guide|any update)/i', $text))) {
            return null;
        }
        if ($session->character_key && ! str_contains($text, '?') && preg_match("/^(?:i'm|i am|i just|just hit|just reached|currently|made it to)\\b/i", $words)
            && ! preg_match('/\b(?:if|might|will|would|should|could|maybe|almost|nearly|not|friend|alt)\b|\?/i', $text)) {
            $parts = [];
            if (preg_match('/\bact\s*(\d{1,2})\b/i', $text, $act)) {
                $parts[] = 'Act '.$act[1];
            }
            if (preg_match('/\b(?:level|lvl|lv)\.?\s*(\d{1,3})\b/i', $text, $level)) {
                $parts[] = 'level '.$level[1];
            }
            if ($parts) {
                if (preg_match('/\b(?:using|running)\s+([\w -]{1,60})$/iu', $text, $skill)) {
                    $parts[] = 'using '.trim($skill[1]);
                }

                return $play->command(implode(', ', $parts));
            }
        }

        $topics = config('build_topics');
        if (! $session->character_key) {
            unset($topics['progress']);
        }
        $topic = app(BuildIntentMatcher::class)->topic($text, $topics);
        $named = [];
        foreach (['RF Chieftain' => '/\b(?:rf|chieftain|righteous fire)\b/i', 'Cyclone Slayer' => '/\b(?:cyclone|slayer)\b/i', 'Poison SRS Necromancer' => '/\b(?:srs|raging spirits?)\b/i'] as $build => $pattern) {
            if (preg_match($pattern, $text)) {
                $named[] = $build;
            }
        }
        $compare = count($named) === 2 || preg_match('/\b(?:both|compare|each|between|which one|which build|the two|they)\b/i', $text);
        $subject = $compare ? null : ($named[0] ?? $session->suggested_build ?? $session->build);
        $relevant = isset($guides[$subject ?? '']) ? [$subject => $guides[$subject]] : array_slice($guides, 0, 2, true);
        if (in_array($topic, ['relaxed', 'spinning'], true) && ! $session->build && ! $session->lookup_request) {
            if (preg_match("/\\b(?:not|don't|hate|avoid|dislike|without|never)\\b/i", $words)) {
                return 'What would you enjoy more instead: burning packs as you walk, spinning in melee, or another play style?';
            }
            $build = $topic === 'relaxed' ? 'RF Chieftain' : 'Cyclone Slayer';
            DB::table('companion_play_sessions')->where('owner', 'telegram')->update(['suggested_build' => $build]);

            return "$build · ".$guides[$build]['pitch']."\n".$guides[$build]['switch']."\n".$guides[$build]['source']."\nYou can say “let’s try that one” or “Pick {$build}”.";
        }
        if ($topic === 'outside' && ! $session->build && ! $session->lookup_request) {
            DB::table('companion_play_sessions')->where('owner', 'telegram')->update(['lookup_request' => mb_substr($text, 0, 240), 'lookup_approved' => false, 'suggested_build' => null]);

            return 'Neither checked starter fits that play style. Shall I look further for a current guide?';
        }
        if ($topic === 'popular') {
            return 'I have no dated popularity sample for these starters in this league. I can compare how they play or what it takes to gear them.';
        }
        if ($topic === 'progress' && $session->character_key) {
            return $play->command('my progress');
        }
        $field = match ($topic) {
            'bosses' => 'bosses', 'gear' => 'gear', 'switch' => 'switch', default => null,
        };
        if ($field) {
            $lines = [];
            foreach ($relevant as $build => $guide) {
                $lines[] = "$build · ".($guide[$field] ?? $guide['pitch']."\nSee the publisher’s guide for the detailed setup.")."\n".$guide['source'];
            }

            return implode("\n\n", $lines);
        }

        return null;
    }
}
