<?php

namespace App\Economy;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class Poe1PlaySession
{
    private function session()
    {
        // The webhook admits exactly one configured owner in a private chat.
        return DB::table('companion_play_sessions')->where('owner', 'telegram');
    }

    public function focus(string $game, string $league, ?string $build = null, ?string $name = null): void
    {
        DB::table('companion_play_sessions')->updateOrInsert(['owner' => 'telegram'], [
            'game' => $game, 'league' => $league, 'build' => $build,
            'character_key' => $name === null ? null : strtolower($name),
            'suggested_build' => null, 'lookup_request' => null, 'lookup_approved' => false, 'lookup_result' => null,
        ]);
    }

    public function overview(string $build, array $guide): string
    {
        if (!empty($guide['discovered'])) {
            $stages = app(PoeVaultGuideFinder::class)->stages($guide['source'], config('build_companion.poe1'));
            return $build."\n".$guide['pitch']."\n".app(GuideProgression::class)->advice($stages, null, false, 'overview')."\n".$guide['source'];
        }
        return implode("\n\n", [$build, 'Start · '.$guide['start'], 'Skill switch · '.$guide['switch'],
            'Late campaign · '.$guide['late'], 'Early maps · '.$guide['maps'], $guide['source']]);
    }

    public function saveCapturedLevel(array $snapshot): bool
    {
        $level = $snapshot['level'];
        if ($snapshot['game'] !== 'poe1' || ! is_int($level) || $level < 1 || $level > 100) {
            return false;
        }

        return DB::table('companion_character_builds')->where([
            'game' => 'poe1', 'league' => $snapshot['league'], 'character_key' => strtolower($snapshot['name']),
        ])->update(['captured_level' => $level, 'captured_at' => CarbonImmutable::parse($snapshot['retrieved_at'])->utc()]) > 0;
    }

    public function command(string $text): ?string
    {
        $utterance = trim($text);
        $text = trim($text, " \t\r\n.!?");
        if (preg_match('/^(?:which|what|show)(?: are the)? (?:current )?poe\s*1 leagues(?: are active)?$/i', $text)) {
            $capture = DB::table('companion_league_captures')->where('game', 'poe1')->first();
            if (! $capture) {
                return 'No PoE 1 league capture yet. Run php artisan companion:poe1-leagues on the staging server.';
            }
            $names = array_column(json_decode($capture->leagues, true, flags: JSON_THROW_ON_ERROR), 'name');

            return implode(', ', $names)."\nLast checked {$capture->retrieved_at} UTC · {$capture->source}";
        }
        $session = $this->session()->first();
        if ((!$session || $session->game !== 'poe1') && preg_match('/\b(?:poe|path of exile)\s*1\b/i', $text)
            && !preg_match('/\b(?:poe|path of exile)\s*2\b/i', $text) && BuildGuideLookup::requested($text)) {
            $this->focus('poe1', config('build_companion.poe1.league'));
            $session = $this->session()->first();
        }
        if (! $session || $session->game !== 'poe1' || preg_match('/\b(?:poe|path of exile)\s*2\b/i', $text)) {
            return null;
        }
        $edition = config('build_companion.poe1');
        if ($edition['league'] !== $session->league || now('UTC')->gte($edition['review_before'])) {
            if (preg_match('/^(?:pick |what(?:’s|\x27s| is) next|my filter|overview|roadmap)/iu', $text)) {
                return 'Your saved PoE 1 guide needs a league or patch review before I can suggest the next step.';
            }
            return null;
        }
        $guides = PoeVaultGuideFinder::catalogue($edition);
        $scope = ['game' => 'poe1', 'league' => $session->league];
        if (($answer = app(PlayFilter::class)->reply($text, $edition, $guides)) !== null) {
            return $answer;
        }
        if ($session->character_key && $session->build && preg_match('/^(?:done for tonight|where was i|i have (?:ten|10) minutes[,. ]+(?:what matters next|what should i do next))$/iD', $text)) {
            $key = $scope + ['character_key' => $session->character_key, 'build' => $session->build];
            $last = DB::table('companion_play_facts')->where($key + ['fact' => 'session_end'])->value('reported_at');
            if (strtolower($text) === 'done for tonight') {
                DB::table('companion_play_facts')->updateOrInsert($key + ['fact' => 'session_end'], ['value' => 'saved', 'reported_at' => now('UTC')]);
            }
            $choice = DB::table('companion_play_facts')->where($key + ['fact' => 'gear_choice'])->value('value');
            $summary = $this->command("what's next");
            $filters = app(PlayFilter::class)->reply('preview my filter', $edition, $guides);
            $change = explode("\nSay “", $filters)[0];
            return ($last ? "Last session ended $last UTC.\n" : '').$summary
                .($choice ? "\nUnresolved gear decision · $choice" : '')."\nFilter review · $change";
        }
        if (($answer = app(BuildGuideLookup::class)->reply($text, $session, $edition)) !== null) {
            return $answer;
        }
        $focusedGuideQuestion = !empty($guides[$session->build]['discovered']) && $session->character_key
            && preg_match('/^(?:what|which|where|how|tell|show)\b.*?\b(gems?|socket|gear|tree|passives?|points)\b/i', $text);
        if (! $focusedGuideQuestion && ($answer = app(BuildDialogue::class)->reply(str_ends_with($utterance, '?') ? $text.'?' : $text, $session, $guides)) !== null) {
            return $answer;
        }
        foreach ($guides as $name => $guide) {
            if (preg_match('/^(?:i(?:’|\x27)ll take |let(?:’|\x27)s (?:try|go with) |pick |use )?'.preg_quote($name, '/').'$/iu', $text)) {
                $this->focus('poe1', $session->league, $name);

                return $this->overview($name, $guide)."\n\nWhat is your character’s name? Say “My character is NAME”.";
            }
        }
        if (preg_match('/^(?:my character is|switch to character) ([a-z0-9_-]{1,32})$/i', $text, $m)) {
            $profile = DB::table('companion_character_builds')->where($scope + ['character_key' => strtolower($m[1])])->first();
            if ($session->build && ! $session->character_key && str_starts_with(strtolower($text), 'my character is')) {
                return app(BuildCompanion::class)->command("Use {$session->build} for {$m[1]} in PoE 1");
            }
            if (! $profile || ! isset($guides[$profile->build])) {
                return 'Which saved character did you mean? Use its exact name, or pick a build for a new character.';
            }
            $this->focus('poe1', $session->league, $profile->build, $profile->character_name);

            return "Now following {$profile->character_name} · {$profile->build}.";
        }
        if (! $session->build) {
            return $this->refine($text, $session, $guides);
        }
        $guide = $guides[$session->build] ?? null;
        if (! $guide) {
            return null;
        }
        if (preg_match('/^(?:show (?:my |the )?)?(?:overview|roadmap|progression)$/i', $text)) {
            return $this->overview($session->build, $guide);
        }
        $profiles = DB::table('companion_character_builds')->where($scope + ['character_key' => $session->character_key]);
        $profile = (clone $profiles)->first();
        if (! $profile || $profile->build !== $session->build) {
            return null;
        }
        if (preg_match('/^(?:show (?:me |my )?|my )?(?:loot )?filter$/i', $text)) {
            if (!isset($guide['base'])) {
                return 'I haven’t checked an exact loot-filter target for this guide. '.$guide['source'];
            }
            if ($profile->target_status === 'equipped') {
                return 'You reported equipping the target. Remove the old ring block from your filter copy. '.$guide['next'];
            }

            return "For {$profile->character_name}, prepend this block to a copy of your usual PoE 1 filter, then select the copy in game. ".$guide['target']
                ."\n\nShow\n    Class == \"Rings\"\n    BaseType == \"{$guide['base']}\"\n    SetBorderColor 70 205 255";
        }
        $header = preg_split('/\R-{4,}\R/', $text, 2)[0];
        if (isset($guide['base']) && str_starts_with($text, 'Item Class: Rings') && substr_count($text, 'Item Class:') === 1
            && in_array($guide['base'], preg_split('/\R/', $header), true)) {
            $profiles->update(['target_status' => $profile->target_status === 'equipped' ? 'equipped' : 'inspected']);
            preg_match_all('/^(?:\+\d+% to (?:Fire|Cold|Lightning) Resistance|\+\d+ to maximum Life|Adds \d+ to \d+ Physical Damage to Attacks)(?: \(implicit\))?\r?$/mi', $text, $mods);
            $rolls = $mods[0] ? 'Copied rolls · '.implode(', ', array_map('trim', $mods[0])) : 'I could not confirm the relevant rolls from this text.';

            return "{$guide['base']} · {$rolls}\n{$guide['target']}\nTell me “keeping for later” or “equipped it” after you decide.";
        }
        if (preg_match('/^(?:i )?(?:kept my equipped item|passed on that swap|equipped the candidate|settled the gear choice)$/iD', $text)) {
            $removed = DB::table('companion_play_facts')->where($scope + ['character_key' => $session->character_key,
                'build' => $session->build, 'fact' => 'gear_choice'])->delete();
            return $removed ? 'Marked the gear decision resolved. Use a new PoB export to update your calculated baseline.' : 'There is no open two-item comparison for this character.';
        }
        if (preg_match('/^(keeping for later|kept it for later|equipped it|i equipped it)$/i', $text)) {
            if (! $profile->target_status) {
                return 'Paste the ring’s copied item text first so I know which target you mean.';
            }
            $equipped = str_contains(strtolower($text), 'equipped');
            if (! $equipped && $profile->target_status === 'equipped') {
                return "Your {$guide['base']} target is already marked equipped. I track one target per character; the spare has no separate entry.";
            }
            $profiles->update(['target_status' => $equipped ? 'equipped' : 'saved']);

            return $equipped ? "Recorded {$guide['base']} as equipped. ".$guide['next'] : "Saved {$guide['base']} for later. Your equipped gear is unchanged.";
        }
        $topic = 'overview';
        if (!empty($guide['discovered']) && preg_match('/^(?:what|which|where|how|tell|show)\b.*?\b(gems?|socket|gear|tree|passives?|points)\b/i', $text, $question)) {
            $topic = match (strtolower($question[1])) {
                'gear' => 'gear', 'gem', 'gems', 'socket' => 'gems', default => 'tree',
            };
        }
        $reportedMilestone = !empty($guide['discovered']) && app(GuideMilestones::class)->report($profile, $text);
        $updates = [];
        if (preg_match('/^(?:i(?:’m|\x27m| am) (?:in |at )?)?(?:early maps|starting maps|finished the campaign)$/iu', $text)) {
            $updates['early_maps'] = true;
        }
        if (preg_match('/^(?:i(?: am|’m|\x27m) (?:in |at )?)?(?:act|level)\b/i', $text)) {
            if (preg_match('/\bact\s+(\d+)\b/i', $text, $m)) {
                $updates['act'] = (int) $m[1];
                $updates['early_maps'] = false;
            }
            if (preg_match('/\blevel\s+(\d+)\b/i', $text, $m)) {
                $updates['level'] = (int) $m[1];
            }
            if (($updates['act'] ?? 1) < 1 || ($updates['act'] ?? 1) > 10 || ($updates['level'] ?? 1) < 1 || ($updates['level'] ?? 1) > 100) {
                return 'Check the act (1–10) and character level (1–100).';
            }
            if (isset($updates['level'])) {
                $updates['level_reported_at'] = now('UTC');
            }
        }
        if (($updates || preg_match('/^(?:still )?using /i', $text)) && preg_match('/\busing (.{1,80})$/iu', $text, $m)) {
            $updates['active_skill'] = $m[1];
        }
        if (preg_match('/^(?:i (?:have )?|i[’\x27]ve )?switched to ([\pL \x27-]{2,70})$/iuD', $text, $match)) {
            $updates['active_skill'] = trim($match[1]);
        }
        if ($updates) {
            $profiles->update($updates);
            $profile = (clone $profiles)->first();
        } elseif (!$reportedMilestone && $topic === 'overview' && ! preg_match('/^(?:what(?:’s|\x27s| is) next|what should i upgrade|next step|my progress|where was i|done for tonight)$/iu', $text)) {
            return null;
        }
        $level = $profile->level;
        $origin = 'reported';
        if ($profile->captured_at && CarbonImmutable::parse($profile->captured_at, 'UTC')->gt(now('UTC')->subDay())
            && (! $profile->level_reported_at || $profile->captured_at > $profile->level_reported_at)) {
            $level = $profile->captured_level;
            $origin = 'GGG snapshot '.$profile->captured_at.' UTC';
        }
        $position = $profile->early_maps ? 'Early maps' : 'Act '.($profile->act ?? '?');
        $summary = "{$profile->character_name} · {$profile->build} · {$position}".' · Level '.($level === null ? '?' : "$level ($origin)")
            .($profile->active_skill ? " · using {$profile->active_skill}" : '');
        if (!empty($guide['discovered'])) {
            $stages = app(PoeVaultGuideFinder::class)->stages($guide['source'], $edition);
            if ($topic === 'overview' && ($gate = app(GuideMilestones::class)->transition($profile, $stages))) {
                return $summary."\n".$gate."\n".$guide['source'];
            }
            return $summary."\n".app(GuideProgression::class)->advice($stages, $profile->act, (bool) $profile->early_maps, $topic, $level)."\n".$guide['source'];
        }
        $stage = $profile->act === null ? 'Which act are you in? That changes the next skill and gear step.'
            : ($profile->act <= 2 ? $guide['start'] : ($profile->act < 6 ? $guide['switch'] : $guide['late']));
        if ($profile->early_maps) {
            $stage = $guide['maps'];
        }
        return $summary."\n{$stage}\n"
            .($profile->target_status === 'equipped' ? $guide['next'] : $guide['target'])."\n".$guide['source'];
    }

    private function refine(string $text, object $session, array $guides): ?string
    {
        if ($session->lookup_request && preg_match('/^(yes|yes please|look further|find a guide|any update)$/i', $text)) {
            if ($session->lookup_approved && $session->lookup_result) {
                return $session->lookup_result;
            }
            if (! $session->lookup_approved && strtolower($text) === 'any update') {
                return 'Say “look further” if you want me to queue this guide check.';
            }
            $this->session()->update(['lookup_approved' => true]);

            return 'Queued for manual guide checking: '.$session->lookup_request.'. I have no checked match yet.';
        }
        if (! preg_match('/^(?:i (?:like|want|prefer|would|don.t)|something |neither|less |more |what about |how about )/iu', $text)) {
            return null;
        }
        $build = match (true) {
            (bool) preg_match('/\b(?:don[’\x27]t|dislike|hate|avoid|without|no)\b/iu', $text) => null,
            (bool) preg_match('/\b(?:minions?|bows?|ranged|totems?|traps?|less melee)\b/i', $text) => null,
            (bool) preg_match('/\b(?:spin|spinning|cyclone)\b/i', $text) => 'Cyclone Slayer',
            (bool) preg_match('/\b(?:tanky|forgiving|relaxed|low aim|fewer buttons)\b/i', $text) => 'RF Chieftain',
            default => null,
        };
        if ($build) {
            $this->session()->update(['suggested_build' => $build]);
            return "$build · ".$guides[$build]['pitch']."\n".$guides[$build]['switch']."\n".$guides[$build]['source']."\nSay “Pick {$build}” to see the pathway.";
        }
        $this->session()->update(['lookup_request' => mb_substr($text, 0, 240), 'lookup_approved' => false, 'lookup_result' => null]);

        return 'Neither checked guide is a clear match. Shall I look further for a current guide? Say “look further” to queue a manual check.';
    }
}
