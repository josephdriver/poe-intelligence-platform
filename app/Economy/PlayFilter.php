<?php

namespace App\Economy;

use Illuminate\Support\Facades\DB;

final class PlayFilter
{
    public function reply(string $text, array $edition, array $guides): ?string
    {
        $action = match (strtolower(trim($text, " .!?"))) {
            'what changed in my filter', 'preview my filter' => 'review',
            'give me the updated filter', 'accept my filter' => 'accept',
            'roll back my filter', 'undo my filter' => 'rollback',
            default => null,
        };
        if ($action === null) {
            return null;
        }
        return DB::transaction(function () use ($action, $edition, $guides) {
            DB::table('companion_play_sessions')->where('owner', 'telegram')->lockForUpdate()->first();
            $scope = ['game' => 'poe1', 'league' => $edition['league']];
            $targets = [];
            foreach (DB::table('companion_character_builds')->where($scope)->orderBy('character_key')->get() as $character) {
                $guide = $guides[$character->build] ?? [];
                if (! empty($guide['discovered'])) {
                    $stages = app(PoeVaultGuideFinder::class)->stages($guide['source'], $edition);
                    foreach (app(GuideProgression::class)->filterTargets($stages, $character) as $label) {
                        $targets[$label][] = $character->character_name;
                    }
                }
                $base = $guides[$character->build]['base'] ?? null;
                if ($base && $character->target_status !== 'equipped') {
                    $targets[$base][] = $character->character_name;
                }
            }
            foreach (DB::table('companion_watch_bases')->where($scope)->orderBy('character_key')->get() as $watch) {
                $targets['Exact base · '.$watch->base][] = $watch->character_key;
            }
            foreach (app(TownCompanion::class)->currencyWatches($scope) as $name) {
                $targets['Market watch · '.$name] = ['sustained liquid currency observations'];
            }
            ksort($targets);
            $scope['patch'] = $edition['patch'];
            $history = DB::table('companion_filter_versions')->where($scope)->orderByDesc('id');
            $current = (clone $history)->first();
            $previous = $current ? json_decode($current->targets, true, flags: JSON_THROW_ON_ERROR) : [];
            if ($action === 'rollback') {
                $prior = (clone $history)->skip(1)->first();
                if (! $prior) {
                    return 'There is no previous accepted filter yet.';
                }
                $targets = json_decode($prior->targets, true, flags: JSON_THROW_ON_ERROR);
            }
            $diff = [];
            foreach ($targets as $base => $names) {
                if (($previous[$base] ?? null) !== $names) {
                    $diff[] = "$base · watched for ".implode(', ', $names);
                }
            }
            foreach (array_diff_key($previous, $targets) as $base => $_) {
                $diff[] = "$base · removed because no current character needs this target.";
            }
            $summary = $diff ? implode("\n", $diff) : 'No changes since the last review.';
            if ($action === 'review') {
                return $summary."\nSay “give me the updated filter” to accept the current targets.";
            }
            $id = $current?->id;
            if (! $current || $targets !== $previous) {
                $id = DB::table('companion_filter_versions')->insertGetId($scope + [
                    'targets' => json_encode($targets, JSON_THROW_ON_ERROR), 'created_at' => now('UTC'),
                ]);
            }
            $prefix = $this->render($targets);
            return "PoE 1 · {$edition['league']} · filter v$id. Cyan marks character targets. Orange marks market watches.\n".$summary."\n"
                .($prefix !== '' ? "Prepend to a copy of your everyday filter:\n".$prefix : 'Use your everyday filter without the companion prefix.');
        });
    }
    public function render(array $targets): string
    {
        $blocks = [];
        foreach (array_keys($targets) as $base) {
            if (str_starts_with($base, 'Market watch · ')) {
                $currency = mb_substr($base, mb_strlen('Market watch · '));
                $blocks[] = "Show\n    Class == \"Stackable Currency\"\n    BaseType == \"$currency\"\n    SetBorderColor 255 154 65\n    MinimapIcon 1 Orange Triangle";
                continue;
            }
            $condition = match ($base) {
                'Three-linked levelling wand or sceptre' => 'Class == "Wands" "Sceptres"'."\n    LinkedSockets >= 3",
                'Four-linked bow' => 'Class == "Bows"'."\n    LinkedSockets >= 4",
                default => str_starts_with($base, 'Exact base · ')
                    ? 'BaseType == "'.mb_substr($base, mb_strlen('Exact base · ')).'"'
                    : 'Class == "Rings"'."\n    BaseType == \"$base\"",
            };
            $blocks[] = "Show\n    $condition\n    SetBorderColor 70 205 255";
        }
        return implode("\n\n", $blocks);
    }

}
