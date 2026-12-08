<?php

namespace App\Economy;

use Illuminate\Support\Facades\DB;

final class RecommendationPreferences
{
    private const STRATEGIES = [
        'discounts' => 'Discount with turnover',
        'guide mentions' => 'Corroborated item mention',
    ];

    public function command(string $text): ?string
    {
        $text = strtolower(trim($text, " \t\r\n.!?"));
        $text = str_replace('’', "'", $text);
        if (preg_match('/^undo (?:that|my last preference)(?: (?:for|in) (poe[12]))?$/D', $text, $m)) {
            $game = $m[1] ?? 'poe2';

            return DB::transaction(function () use ($game): string {
                $row = $this->active($game)->lockForUpdate()->first();
                if (! $row) {
                    return 'No active '.$this->label($game).' preference to undo.';
                }

                DB::table('recommendation_preferences')->where('id', $row->id)->whereNull('undone_at')->update(['undone_at' => now()]);

                return "Undid the last {$this->label($game)} preference for {$row->strategy}.";
            });
        }
        if (preg_match('/^(?:what have i taught you|show my preferences|\/preferences)(?: (?:for|in) (poe[12]))?$/D', $text, $m)) {
            $game = $m[1] ?? 'poe2';
            $rules = $this->rules($game);

            return $rules ? $this->label($game)." recommendations:\n".implode("\n", array_map(fn ($strategy, $mode) => "$strategy: $mode", array_keys($rules), $rules)) : 'No saved '.$this->label($game).' recommendation preferences.';
        }
        if (! preg_match('/^(show me fewer|show me less|show me more|never suggest|never send me) (.+?)(?: (?:for|in) (poe[12]))?$/D', $text, $m)) {
            return null;
        }
        $game = $m[3] ?? 'poe2';
        $strategy = self::STRATEGIES[$m[2]] ?? null;
        if (! $strategy) {
            return 'I haven’t changed anything. This test version understands “discounts” and “guide mentions”.';
        }
        $mode = match ($m[1]) {
            'show me more' => 'more',
            'never suggest', 'never send me' => 'mute',
            default => 'less',
        };
        if (($this->rules($game)[$strategy] ?? null) === $mode) {
            return "Already saved for {$this->label($game)}: $strategy, $mode.";
        }
        DB::table('recommendation_preferences')->insert(['game' => $game, 'strategy' => $strategy, 'mode' => $mode, 'created_at' => now()]);

        return "Saved for {$this->label($game)}: $strategy, $mode. You can say “undo that in {$game}”. Discovery keeps running.";
    }

    /** Rank only candidates already screened by the caller. Do not alter discovery. */
    public function rank(array $candidates, string $game, bool $proactive = false): array
    {
        $rules = $this->rules($game);
        $mode = fn (array $candidate) => $rules[$candidate['strategy'] ?? ''] ?? '';
        if ($proactive) {
            // No material-change evidence contract in this slice: no automatic exceptions.
            $candidates = array_values(array_filter($candidates, fn ($candidate) => ! in_array($mode($candidate), ['less', 'mute'], true)));
        }
        $score = fn (array $candidate) => match ($mode($candidate)) {
            'more' => 1,
            'less' => -1,
            'mute' => -2,
            default => 0,
        };
        usort($candidates, fn ($a, $b) => $score($b) <=> $score($a));

        return $candidates;
    }

    private function rules(string $game): array
    {
        return $this->active($game)->get()->unique('strategy')->pluck('mode', 'strategy')->all();
    }

    private function active(string $game)
    {
        return DB::table('recommendation_preferences')->where('game', $game)->whereNull('undone_at')->orderByDesc('id');
    }

    private function label(string $game): string
    {
        return $game === 'poe1' ? 'PoE 1' : 'PoE 2';
    }
}
