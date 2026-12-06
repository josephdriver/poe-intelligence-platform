<?php

namespace App\Economy;

final class GuideRoles
{
    /** Only complete, unambiguous assertions about the exact named variant qualify. */
    public static function match(string $text, string $name): ?array
    {
        $item = preg_quote($name, '~');
        $patterns = [
            'required' => "(?:This build (?:now )?requires|Required item:) $item|$item is (?:now )?required",
            'optional' => "(?:Optional item: $item|$item is (?:now )?optional)",
            'replaced' => "(?:This build (?:now )?replaces $item|$item (?:has been|is now) replaced)",
            'advised against' => "(?:(?:I|We) (?:now )?advise against $item|Avoid $item)",
        ];
        $matches = [];
        foreach ($patterns as $role => $pattern) {
            if (preg_match("~(?:^|(?<=[.!?])\\s+|\\n)(?<excerpt>(?:$pattern)(?:[.!](?=\\s|$)|(?=\\s*(?:$|\\n))))~iu", $text, $hit)) {
                $matches[] = ['role' => $role, 'excerpt' => $hit['excerpt']];
            }
        }

        return count($matches) === 1 ? $matches[0] : null;
    }
}
