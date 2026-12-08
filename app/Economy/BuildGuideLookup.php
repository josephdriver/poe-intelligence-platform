<?php

namespace App\Economy;

use Illuminate\Support\Facades\DB;

final class BuildGuideLookup
{
    public function reply(string $text, object $session, array $edition): ?string
    {
        if (strlen($text) > 480 || str_contains($text, "\n") || str_starts_with($text, '/')) {
            return null;
        }
        $pending = (bool) $session->lookup_request;
        $state = DB::table('companion_play_sessions')->where('owner', 'telegram');
        $words = strtolower(str_replace('’', "'", $text));
        if ($pending && preg_match('/^(?:no(?: thanks)?|not now|never mind|cancel)$/', $words)) {
            $state->update(['lookup_request' => null, 'lookup_approved' => false, 'lookup_result' => null, 'suggested_build' => null]);

            return 'Okay. What else sounds fun?';
        }
        if ($pending && $session->suggested_build && $session->lookup_result && preg_match("/^(?:(?:ok|okay),? )?(?:let's (?:try|go with)|i'll take|pick) (?:that one|the (?:minion |bow |totem )?(?:one|build)|it)$/", $words)) {
            return app(Poe1PlaySession::class)->command('Pick '.$session->suggested_build);
        }
        $approved = preg_match('/^(?:yes|yep|yeah|sure|ok(?:ay)?|please do|go ahead|look further|find (?:me )?(?:a|the) guide)(?:[, ]+(?:please|do it|go ahead|look it up|find (?:me )?(?:one|a guide)))?$/', $words);
        if ($pending && $session->suggested_build && $session->lookup_result && preg_match('/^(?:yes|yep|yeah|sure|okay)(?:[, ]+please)?$/', $words)) {
            return app(Poe1PlaySession::class)->command('Pick '.$session->suggested_build);
        }
        if ($pending && ($approved || $words === 'any update')) {
            if ($session->lookup_result) {
                return $session->lookup_result;
            }
            if (! $approved) {
                return 'I can search PoE Vault for a current guide that fits your request. Want me to look?';
            }
            $request = $session->lookup_request === 'PoE 1 minion guide' ? 'minions' : $session->lookup_request;
            $found = app(PoeVaultGuideFinder::class)->find($request, $edition);
            if (! $found) {
                $state->update(['lookup_approved' => true]);

                return 'I couldn’t verify a current PoE 1 guide matching that description in the publisher’s index. I’ve left it open for manual review. You can also change the play style or ask me to look further.';
            }
            $name = $found['name'];
            $pitch = $found['pitch'];
            foreach ($edition['guides'] as $known => $guide) {
                if ($guide['source'] === $found['source']) {
                    $name = $known;
                    $pitch .= "\n".$guide['pitch'];
                    break;
                }
            }
            DB::table('companion_found_guides')->updateOrInsert([
                'league' => $edition['league'], 'patch' => $edition['patch'], 'name' => $name,
            ], ['source' => $found['source'], 'pitch' => $pitch, 'checked_at' => now('UTC')]);
            $reply = "{$name} · PoE 1 {$edition['patch']}\n{$pitch}\nChecked ".now('UTC')->format('Y-m-d')." UTC · {$found['source']}\nWant to try that one?";
            $state->update(['lookup_approved' => true, 'lookup_result' => $reply, 'suggested_build' => $name]);

            return $reply;
        }
        if (! self::requested($text)) {
            return null;
        }
        $state->update(['lookup_request' => mb_substr($text, 0, 240), 'lookup_approved' => false, 'lookup_result' => null, 'suggested_build' => null]);

        return 'Shall I look further in the current PoE 1 guide index for a build that fits that play style?';
    }

    public static function requested(string $text): bool
    {
        if (str_starts_with($text, '/') || str_contains($text, "\n") || preg_match('/^(?:pick|use|switch to character|my character is) /i', $text)) {
            return false;
        }

        return (bool) preg_match('/\\b(?:feel like playing|rather play|want to play|in the mood for|fancy playing)\\b/i', $text)
            || (bool) preg_match('/\b(?:find|look for|search|recommend|suggest)\b.*\b(?:guide|build)s?\b/i', $text)
            || (preg_match('/\b(?:rather|prefer|want|interested|try|play|looking for|how about|what about|fancy|feel like|love)\b/i', $text)
                && preg_match('/\b(?:minions?|summon(?:er|ing|s)?|bows?|archers?|totems?|ballistas?|turrets?|traps?|mines?)\b/i', $text));
    }
}
