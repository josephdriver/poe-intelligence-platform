<?php

namespace App\Economy;

use Illuminate\Support\Facades\DB;

final class GuideMilestones
{
    public function report(object $p, string $text): bool
    {
        if (preg_match('/^(?:i (?:have )?|i[’\x27]ve )?(finished|completed|did|haven[’\x27]t finished|didn[’\x27]t finish) (?:the )?([\pL \x27-]{2,40}) quest$/iuD', $text, $m)) {
            $key = 'quest:'.mb_strtolower(trim($m[2]));
            $value = in_array(strtolower($m[1]), ['finished','completed','did'], true) ? 'done' : 'pending';
        } elseif (preg_match('/^(?:my )?([\pL \x27-]{2,60}) gem (?:is|reached|is now) level (\d{1,2})$/iuD', $text, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 40) {
            $key = 'gem:'.mb_strtolower(trim($m[1]));
            $value = (string) (int) $m[2];
        } else {
            return false;
        }
        DB::table('companion_play_facts')->updateOrInsert($this->scope($p) + ['fact' => $key], ['value' => $value, 'reported_at' => now('UTC')]);
        return true;
    }

    public function transition(object $p, array $stages): ?string
    {
        if ($p->early_maps || ! $p->act) {
            return null;
        }
        foreach ($stages as $s) {
            if ($p->act < $s['first'] || $p->act > $s['last']) {
                continue;
            }
            $lines = implode(' ', $s['lines']);
            if (! preg_match('/reach the ([\pL ]{2,32}) in Act \d+.{0,100}Complete (?:his|her|the) quest/iu', $lines, $quest)
                || ! preg_match('/once ([\pL ]{2,50}) reaches level (\d{1,2})/iu', $lines, $gem)) {
                continue;
            }
            if ($p->active_skill && stripos($p->active_skill, trim($gem[1])) !== false) {
                return null;
            }
            $facts = DB::table('companion_play_facts')->where($this->scope($p))->pluck('value','fact');
            $place = trim($quest[1]);
            $skill = trim($gem[1]);
            if (($facts['quest:'.mb_strtolower($place)] ?? null) !== 'done') {
                return "Before changing skills, have you completed the $place quest? Tell me “I finished the $place quest” or keep the levelling setup for now.";
            }
            if ((int) ($facts['gem:'.mb_strtolower($skill)] ?? 0) < (int) $gem[2]) {
                return "You reported the $place quest complete. The guide calls for $skill gem level {$gem[2]} before switching. What level is your $skill gem?";
            }
            return "You reported both prerequisites. You can try $skill when the links are ready. Tell me “I switched to {$skill}” after you make the change.";
        }
        return null;
    }

    private function scope(object $p): array
    {
        return ['game' => $p->game, 'league' => $p->league, 'character_key' => $p->character_key, 'build' => $p->build];
    }
}
