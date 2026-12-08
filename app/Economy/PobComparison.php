<?php

namespace App\Economy;

use DOMDocument;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class PobComparison
{
    public function reply(string $text): ?string
    {
        $text = trim($text);
        if (preg_match('/^\/pob use (poe[12])\s*\|\s*([\pL\d _-]{1,64}?)\s*\|\s*([\w-]{1,32})$/iuD', $text, $m)) {
            $game = strtolower($m[1]);
            $profile = DB::table('companion_character_builds')->where(['game' => $game, 'league' => $m[2], 'character_key' => strtolower($m[3])])->first();
            app(Poe1PlaySession::class)->focus($game, $m[2], $profile?->build, $m[3]);
            return "Selected {$m[3]} · $game · {$m[2]}. Send your private XML export as a document captioned /pob, or paste /pob import followed by the export code.";
        }
        $practice = preg_match('/^pob practice poe\s*([12]) (gear|gem|tree)$/iD', $text, $m);
        if ($practice) {
            $game = 'poe'.$m[1];
            $changes = [
                'gear' => ['kind' => 'gear', 'slot' => 'Ring 1', 'item' => "Fixture ring\nIron Ring\n+50 to maximum Life"],
                'gem' => ['kind' => 'gem', 'group' => 1, 'index' => 1, 'name' => 'Fireball', 'level' => 19],
                'tree' => ['kind' => 'tree', 'node' => $game === 'poe1' ? 15144 : 56651, 'points' => 1],
            ];
            return $this->calculate($game, file_get_contents(resource_path("pob/examples/$game.xml")), $changes[strtolower($m[2])], 'Synthetic practice');
        }
        $question = strtolower(trim(str_replace('’', "'", $text), " .!?"));
        $why = in_array($question, ['why','why that one','why that route','why those points'], true);
        $newGoal = preg_match('/^(?:what if i (?:care more about|prefer)|i(?: would|.d)? (?:rather focus on|prefer)|focus on) (damage|defen[cs]e|life|energy shield)(?: while levelling)?$/iD', $question, $goalMatch);
        $nextPoints = preg_match('/^(?:where|how|what|which|spend)\b.*?\b(?:(\d) )?(?:passive )?points?\b/i', $question, $budgetMatch);
        if (! $why && !$newGoal && !$nextPoints && ! preg_match('/^(?:\/pob\b|compare (?:my |this )?(?:ring|helmet|boots|belt|amulet|gloves|body armour)|try (?:passive|gem|support)\b|(?:where|how|what|which|spend).*\bpoints?\b.*\b(?:defen[cs]e|life|damage|shield)\b)/i', $text)) {
            return null;
        }
        $scope = $this->scope();
        if (! $scope && ($why || $newGoal || $nextPoints)) {
            return null;
        }
        if (! $scope) {
            return 'Select a named profile with /pob use poe1 | League | Character (or poe2), then send a private PoB export.';
        }
        if (preg_match('/^\/pob import\s+([a-z\d_+=\/-]+)$/iD', $text, $m)) {
            $data = base64_decode(strtr($m[1], '-_', '+/'), true);
            $xml = $data === false ? false : @gzuncompress($data, 400000);
            return $this->save($scope, $xml ?: '');
        }
        $record = DB::table('companion_pob_builds')->where($scope)->first();
        if (! $record && ($why || $newGoal || $nextPoints)) {
            return null;
        }
        if (! $record) {
            return 'Send your private PoB XML as a document captioned /pob for '.$scope['character_key'].'.';
        }
        $memory = 'pob-dialogue:'.hash('sha256', json_encode($scope).$record->export);
        $last = Cache::get($memory, []);
        if ($why) {
            return $last['reason'] ?? null;
        }
        $facts = $scope + ['build' => 'private PoB', 'fact' => 'preferred_metric'];
        if ($newGoal) {
            $preferred = strtolower($goalMatch[1]);
            $preferred = match ($preferred) { 'defense' => 'defence', 'energy shield' => 'shield', default => $preferred };
            DB::table('companion_play_facts')->updateOrInsert($facts, ['value' => $preferred, 'reported_at' => now('UTC')]);
            if (! isset($last['points'])) {
                return "Saved $preferred as the passive comparison goal for {$scope['character_key']}. How many points would you like to compare?";
            }
        }
        $change = null;
        if (preg_match('/^(?:\/pob gear|compare(?: my| this)?) (Ring [12]|Helmet|Boots|Gloves|Body Armour|Amulet|Belt)\s*\n(.{2,8000})$/isD', $text, $m)) {
            $change = ['kind' => 'gear', 'slot' => ucwords(strtolower($m[1])), 'item' => trim($m[2])];
        } elseif (preg_match('/^(?:\/pob tree|try passive) (\d+) (?:with |in )?(\d) points?$/iD', $text, $m)) {
            $change = ['kind' => 'tree', 'node' => (int) $m[1], 'points' => (int) $m[2]];
        } elseif (preg_match('/^(?:\/pob gem|try gem) (.+?) (?:at )?level (\d+) (?:in )?group (\d+) (?:socket|gem) (\d+)$/iD', $text, $m)) {
            $change = ['kind' => 'gem', 'name' => $m[1], 'level' => (int) $m[2], 'group' => (int) $m[3], 'index' => (int) $m[4]];
        }
        if (preg_match('/^(?:try support|\/pob support) (.+?) (on|off) in group (\d+) socket (\d+)$/iD', $text, $m)) {
            $change = ['kind' => 'support', 'name' => $m[1], 'enabled' => strtolower($m[2]) === 'on', 'group' => (int) $m[3], 'index' => (int) $m[4]];
        }
        if (preg_match('/\b(\d) (?:passive )?points?\b.*?\b(defen[cs]e|life|damage|shield)\b/i', $text, $m)) {
            $goal = strtolower($m[2]);
            $change = ['kind' => 'suggest', 'points' => (int) $m[1], 'goal' => $goal === 'defense' ? 'defence' : $goal];
        }
        if (! $change && ($nextPoints || $newGoal)) {
            $metric = DB::table('companion_play_facts')->where($facts)->value('value') ?? 'damage';
            $points = (int) (($budgetMatch[1] ?? null) ?: ($last['points'] ?? 1));
            $change = ['kind' => 'suggest', 'goal' => $metric, 'points' => $points];
        }
        if (! $change) {
            return "Saved build for {$scope['character_key']} · {$scope['game']} · {$scope['league']} · {$record->imported_at} UTC.\nCompare Ring 1 followed by the exact item on a new line, try passive NODE with 3 points, try gem Fireball at level 19 in group 1 socket 1, or ask where to spend 3 points for damage.";
        }
        $answer = $this->calculate($scope['game'], Crypt::decryptString($record->export), $change, $scope['character_key'].' · '.$scope['league'].' · snapshot '.$record->imported_at.' UTC');
        if (str_contains($answer, 'Selected skill DPS')) {
            $reason = $change['kind'] === 'suggest'
                ? "I compared reachable routes within {$change['points']} points and selected the strongest tested change for {$change['goal']}."
                : 'Only the named change was applied to a temporary copy. Your other equipment, passive allocation and combat configuration came from the saved export.';
            Cache::put($memory, ['reason' => $reason."\n".$answer, 'points' => $change['points'] ?? null], now()->addDay());
        }
        return $answer;
    }

    private function scope(): ?array
    {
        $s = DB::table('companion_play_sessions')->where('owner', 'telegram')->first();
        return $s && $s->character_key && in_array($s->game, ['poe1', 'poe2'], true)
            ? ['game' => $s->game, 'league' => $s->league, 'character_key' => $s->character_key] : null;
    }

    public function document(array $file): string
    {
        $scope = $this->scope();
        if (! $scope) {
            return 'Choose the character with /pob use poe1 | League | Character first.';
        }
        if (! preg_match('/\.xml$/iD', $file['file_name'] ?? '') || ! is_int($file['file_size'] ?? null)
            || $file['file_size'] < 1 || $file['file_size'] > 400000 || ! preg_match('/^[\w-]{1,256}$/D', $file['file_id'] ?? '')) {
            return 'Send a PoB XML export up to 400 KB.';
        }
        $token = config('market.telegram_token');
        try {
            $http = Http::withoutRedirecting()->connectTimeout(2)->timeout(4);
            $metadata = $http->post("https://api.telegram.org/bot$token/getFile", ['file_id' => $file['file_id']]);
            $path = $metadata->json('result.file_path');
            if (! $metadata->ok() || $metadata->json('ok') !== true || $metadata->json('result.file_size') !== $file['file_size']
                || ! is_string($path) || ! preg_match('~^documents/[\w-]+\.xml$~iD', $path)) {
                return 'Could not verify this XML document.';
            }
            $response = $http->withOptions(['stream' => true, 'read_timeout' => 3])->get("https://api.telegram.org/file/bot$token/$path");
            $stream = $response->toPsrResponse()->getBody();
            try {
                $xml = '';
                while ($response->ok() && ! $stream->eof() && strlen($xml) <= $file['file_size']) {
                    $part = $stream->read(min(8192, $file['file_size'] + 1 - strlen($xml)));
                    if ($part === '') {
                        break;
                    }
                    $xml .= $part;
                }
                return strlen($xml) === $file['file_size'] ? $this->save($scope, $xml) : 'Incomplete export. Please resend.';
            } finally {
                $stream->close();
            }
        } catch (\Illuminate\Http\Client\ConnectionException|RuntimeException) {
            return 'Could not retrieve the export. Please retry.';
        }
    }

    private function save(array $scope, string $xml): string
    {
        $doc = new DOMDocument;
        $root = $scope['game'] === 'poe1' ? 'PathOfBuilding' : 'PathOfBuilding2';
        if ($xml === '' || strlen($xml) > 400000 || preg_match('/<!DOCTYPE|<!ENTITY/i', $xml) || str_contains($xml, "\0")
            || ! @$doc->loadXML($xml, LIBXML_NONET) || $doc->documentElement->tagName !== $root
            || ! $doc->getElementsByTagName('Build')->length || ! $doc->getElementsByTagName('Spec')->length) {
            return "Could not verify a {$scope['game']} export for {$scope['character_key']}.";
        }
        $tree = $scope['game'] === 'poe1' ? '3_30' : '0_5';
        foreach ($doc->getElementsByTagName('Spec') as $spec) {
            if ($spec->getAttribute('treeVersion') !== $tree) {
                return "This engine supports tree $tree only. Your previous export is still active.";
            }
        }
        DB::table('companion_pob_builds')->updateOrInsert($scope, ['export' => Crypt::encryptString($xml), 'imported_at' => now('UTC')]);
        return "Saved the private {$scope['game']} build for {$scope['character_key']} in {$scope['league']}. Ask /pob for comparison options.";
    }

    private function calculate(string $game, string $xml, array $change, string $label): string
    {
        $socket = @stream_socket_client('unix:///run/poe-companion-calculator.sock', $error, $message, 1);
        if (! $socket) {
            return 'The isolated PoB worker is unavailable. Your saved build is unchanged.';
        }
        try {
            stream_set_timeout($socket, 23);
            $data = json_encode(compact('xml', 'game', 'change'), JSON_THROW_ON_ERROR)."\n";
            for ($i = 0; $i < strlen($data); $i += $written) {
                $written = @fwrite($socket, substr($data, $i));
                if (! $written) {
                    return 'The PoB calculation could not be completed.';
                }
            }
            $result = json_decode((string) fgets($socket, 8192), true);
        } finally {
            fclose($socket);
        }
        if (! isset($result['before']['TotalDPS'], $result['after']['TotalDPS'], $result['tree'], $result['skill'])) {
            return 'PoB could not verify the selected skill, item slot or reachable route under these assumptions.';
        }
        $lines = ["$label · $game · tree {$result['tree']} · {$result['skill']} · level {$result['level']}", $result['change']];
        foreach (['TotalDPS' => 'Selected skill DPS', 'Life' => 'Life', 'EnergyShield' => 'Energy shield', 'FireResist' => 'Fire resistance', 'ColdResist' => 'Cold resistance', 'LightningResist' => 'Lightning resistance'] as $key => $title) {
            if (isset($result['before'][$key], $result['after'][$key]) && ($key === 'TotalDPS' || $result['before'][$key] != $result['after'][$key])) {
                $lines[] = $title.' '.round($result['before'][$key], 1).' → '.round($result['after'][$key], 1);
            }
        }
        $doc = new DOMDocument;
        if (@$doc->loadXML($xml, LIBXML_NONET)) {
            $reference = [];
            foreach ((new \DOMXPath($doc))->query('/*/Build/PlayerStat') as $stat) {
                $key = $stat->getAttribute('stat');
                if (in_array($key, ['TotalDPS','Life','EnergyShield'], true) && is_numeric($stat->getAttribute('value'))) {
                    $reference[$key] = (float) $stat->getAttribute('value');
                }
            }
            if ($reference && $label !== 'Synthetic practice') {
                foreach ($reference as $key => $value) {
                    if (! isset($result['before'][$key]) || abs($value - $result['before'][$key]) > max(0.1, abs($value) * 0.001)) {
                        return "$label · the saved $key differs from the engine baseline. Re-export from the matching desktop build with the intended skill and combat settings before using numerical advice.";
                    }
                }
                $lines[] = 'Available baseline stats agree with the saved export.';
            }
        }
        $lines[] = 'Experimental headless result at the saved combat settings. Desktop swap parity and equip requirements need verification.';
        if ($game === 'poe2') {
            $lines[] = 'PoE 2 uses the 0.5 tree with known startup warnings. Current-patch advice is unverified.';
        }
        return implode("\n", $lines);
    }
}
