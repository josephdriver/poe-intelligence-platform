<?php

namespace App\Economy;

use InvalidArgumentException;

/** Generates only user-installable filter text. Never reads or interacts with the game. */
final class Poe2LootWatch
{
    private const CURRENCY = ['Divine Orb', 'Mirror of Kalandra', "Perfect Jeweller's Orb"];

    public function filter(array $uniqueBases = [], int $rareTier = 4, bool $prepend = false): string
    {
        if ($rareTier < 4 || $rareTier > 5 || count($uniqueBases) > 20) {
            throw new InvalidArgumentException('Choose rare tier 4 or 5 and no more than 20 unique bases.');
        }
        foreach ($uniqueBases as $base) {
            if (! is_string($base) || strlen($base) > 80 || ! preg_match('/\A[\p{L}\p{N}][\p{L}\p{N} .’\x{27},()\-]*\z/u', $base) || trim($base) !== $base) {
                throw new InvalidArgumentException('Each entry must be an exact in-game base name, without quotes or newlines.');
            }
        }

        $blocks = [
            '# PoE 2 Loot Watch | Pickup-time cues, not live valuations.',
            '# Curated preview. Verify in-game on the patch you play.',
            $this->show('# Pink: selected standout currencies (any build).', [$this->baseNames(self::CURRENCY)], [
                'SetFontSize 45', 'SetTextColor 255 255 255 255', 'SetBorderColor 255 110 190 255',
                'SetBackgroundColor 62 0 38 255', 'PlayAlertSound 6 200', 'MinimapIcon 0 Pink Star',
            ]),
        ];
        if ($uniqueBases !== []) {
            $blocks[] = $this->show('# Yellow: watched unique base only. The exact unique is not known.', [
                'Rarity Unique', $this->baseNames(array_values(array_unique($uniqueBases))),
            ], [
                'SetFontSize 40', 'SetTextColor 255 238 180 255', 'SetBorderColor 242 205 48 255',
                'SetBackgroundColor 55 42 0 255', 'PlayAlertSound 3 150', 'MinimapIcon 1 Yellow Diamond',
            ]);
        }
        $blocks[] = $this->show('# Cyan: rare with high unidentified tier. Inspect rolls before judging value.', [
            'Rarity Rare', 'Identified False', "UnidentifiedItemTier >= {$rareTier}",
        ], [
            'SetFontSize 40', 'SetTextColor 190 255 250 255', 'SetBorderColor 0 225 208 255',
            'SetBackgroundColor 0 48 44 255', 'PlayAlertSound 2 125', 'MinimapIcon 1 Cyan Diamond',
        ]);
        if (! $prepend) {
            $blocks[] = "# Standalone preview: leave all other drops visible.\nShow";
        } else {
            $blocks[] = '# End of prefix. Append a copy of your existing PoE 2 filter below this line.';
        }

        return implode("\n\n", $blocks)."\n";
    }

    private function baseNames(array $names): string
    {
        return 'BaseType == '.implode(' ', array_map(fn (string $name) => '"'.$name.'"', $names));
    }

    private function show(string $note, array $conditions, array $styles): string
    {
        return $note."\nShow\n    ".implode("\n    ", [...$conditions, ...$styles]);
    }
}
