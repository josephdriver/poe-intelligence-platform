<?php

namespace App\Economy;

final class VendorCheck
{
    public const PROMPT = "Paste the in-game item text after /vendor (you can paste up to six Item Class blocks). I can flag a narrow set of potential alt keepers; I can’t see your live bag yet.";

    public function review(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", trim($text));
        if ($text === '') {
            return self::PROMPT;
        }

        $items = preg_split('/(?=^Item Class:[ \t]*)/m', $text, -1, PREG_SPLIT_NO_EMPTY);
        if (! is_array($items) || count($items) > 6 || strlen($text) > 12000) {
            return 'Send up to six copied items at a time, each starting with Item Class.';
        }

        $keepers = [];
        foreach ($items as $item) {
            if (! preg_match('/^Item Class:[ \t]*Boots[ \t]*$/m', $item)
                || ! preg_match('/^Requirements:[ \t]*\n((?:(?!^-{4,}[ \t]*$).+\n)+)/m', $item, $requirements)
                || ! preg_match('/^Level(?: Requirement)?:[ \t]*(\d{1,3})[ \t]*$/m', $requirements[1], $level)
                || ! preg_match('/^(\d{1,2})% increased Movement Speed(?: \(implicit\))?[ \t]*$/m', $item, $speed)
                || (int) $level[1] > 20 || (int) $speed[1] < 15
                || preg_match('/^Unidentified[ \t]*$/m', $item)) {
                continue;
            }

            $keepers[] = "Hold for an alt: boots requiring level {$level[1]} with {$speed[1]}% increased movement speed. Check the other equip requirements.";
        }

        $lines = $keepers ?: ['No keeper matched this quick check. I haven’t established that any of these items are safe to vendor or salvage.'];

        return implode("\n\n", [...$lines, 'Based only on pasted text. First-pass rule: low-level movement-speed boots; no market valuation or live inventory check.']);
    }
}
