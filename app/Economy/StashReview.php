<?php

namespace App\Economy;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

final class StashReview
{
    public function save(array $snapshot): void
    {
        if ($snapshot['game'] !== 'poe1' || $snapshot['coverage'] !== 'selected_top_level_tabs') {
            throw new \InvalidArgumentException('Only selected PoE 1 account stash tabs are accepted.');
        }
        $review = ['tabs' => [], 'missing' => count($snapshot['missing_tab_ids'])];
        foreach ($snapshot['tabs'] as $tab) {
            $matches = [];
            foreach ($tab['items'] as $item) {
                $base = $item['baseType'] ?? '';
                if (! is_string($base) || empty($item['identified'])) {
                    continue;
                }
                $level = null;
                foreach ($item['requirements'] ?? [] as $req) {
                    $v = $req['values'][0][0] ?? null;
                    if (($req['name'] ?? null) === 'Level' && is_string($v) && ctype_digit($v)) {
                        $level = (int) $v;
                    }
                }
                foreach ($item['explicitMods'] ?? [] as $mod) {
                    if ($level !== null && $level <= 20 && preg_match('/Boots|Greaves|Slippers|Shoes|Sabatons/i', $base)
                        && is_string($mod) && preg_match('/^(\d{1,2})% increased Movement Speed$/D', $mod, $m) && (int) $m[1] >= 15) {
                        $matches[] = "$base · level $level · $mod";
                        break;
                    }
                }
            }
            $review['tabs'][] = ['tab' => $tab['name'], 'at' => $tab['retrieved_at'], 'matches' => $matches];
        }
        Cache::put($this->key($snapshot['league']), Crypt::encryptString(json_encode($review, JSON_THROW_ON_ERROR)), now()->addDays(3));
    }

    public function reply(string $text): ?string
    {
        if (! preg_match('/^(?:review my stash|anything in my stash i shouldn[’\x27]t vendor)[?.!]?$/iuD', trim($text))) {
            return null;
        }
        $session = \Illuminate\Support\Facades\DB::table('companion_play_sessions')->where('owner','telegram')->first();
        if (! $session) {
            return 'Choose a game and league first.';
        }
        if ($session->game !== 'poe1') {
            return 'For PoE 2, paste the items you want to review. Private stash coverage is unavailable.';
        }
        $cached = Cache::get($this->key($session->league));
        if (! $cached) {
            return "No authorised tab snapshot for {$session->league}. Paste up to six copied items for a selective check.";
        }
        $review = json_decode(Crypt::decryptString($cached), true, flags: JSON_THROW_ON_ERROR);
        $lines = ["PoE 1 · {$session->league} · selected tabs only."];
        foreach ($review['tabs'] as $tab) {
            $stale = CarbonImmutable::parse($tab['at'])->lt(now()->subDay()) ? ' · stale' : '';
            $lines[] = "{$tab['tab']} · {$tab['at']}$stale";
            foreach (array_slice($tab['matches'], 0, 4) as $item) {
                $lines[] = 'Possible alt keeper · '.$item;
            }
        }
        $lines[] = $review['missing'].' requested tabs unavailable. Other items still need manual review.';
        return implode("\n", $lines);
    }

    private function key(string $league): string
    {
        return 'private-stash-review:poe1:'.hash('sha256', $league);
    }
}
