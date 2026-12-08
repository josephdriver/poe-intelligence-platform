<?php

namespace App\Economy;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

final class MinionGuideLookup
{
    public const BUILD = 'Poison SRS Necromancer';

    private const REQUEST = 'PoE 1 minion guide';

    public function reply(string $text, object $session, array $edition): ?string
    {
        if (strlen($text) > 480 || str_contains($text, "\n") || str_starts_with($text, '/')) {
            return null;
        }
        $pending = $session->lookup_request === self::REQUEST;
        $state = DB::table('companion_play_sessions')->where('owner', 'telegram');
        $words = strtolower(str_replace('’', "'", $text));
        if ($pending && preg_match('/^(?:no(?: thanks)?|not now|never mind|cancel)$/', $words)) {
            $state->update(['lookup_request' => null, 'lookup_approved' => false, 'lookup_result' => null, 'suggested_build' => null]);

            return 'Okay. What else sounds fun?';
        }
        if ($pending && $session->suggested_build === self::BUILD && preg_match("/^(?:(?:ok|okay),? )?(?:let's (?:try|go with)|i'll take|pick) (?:that one|the minion (?:one|build)|it)$/", $words)) {
            return app(Poe1PlaySession::class)->command('Pick '.self::BUILD);
        }
        $approved = preg_match('/^(?:yes|yep|yeah|sure|ok(?:ay)?|please do|go ahead|look further|find (?:me )?(?:a|the) guide)(?:[, ]+(?:please|do it|go ahead|look it up|find (?:me )?(?:one|a guide)))?$/', $words);
        if ($pending && $session->suggested_build === self::BUILD && preg_match('/^(?:yes|yep|yeah|sure|okay)(?:[, ]+please)?$/', $words)) {
            return app(Poe1PlaySession::class)->command('Pick '.self::BUILD);
        }
        if ($pending && ($approved || $words === 'any update')) {
            if ($session->lookup_result) {
                return $session->lookup_result;
            }
            if (! $approved) {
                return 'I can check PoE Vault for a current PoE 1 minion guide. Want me to look?';
            }
            $guide = $edition['guides'][self::BUILD];
            if (! $this->publisherMatches($guide, $edition)) {
                $state->update(['lookup_approved' => true]);

                return 'I couldn’t verify a matching patch and league on the publisher’s guide. I’ve left this open for a manual check. Say “look further” to retry.';
            }
            $reply = self::BUILD.' · BalorMage · PoE 1 '.$edition['patch']."\n".$guide['pitch']."\n".$guide['gear']."\n"
                .'Checked the publisher’s guide '.now('UTC')->format('Y-m-d').' UTC. '.$guide['source']."\nWant to try that one?";
            $state->update(['lookup_approved' => true, 'lookup_result' => $reply, 'suggested_build' => self::BUILD]);

            return $reply;
        }
        if (! preg_match('/\b(?:minions?|summoner|summoning|summons)\b/i', $text)
            || ! preg_match('/\b(?:rather|prefer|want|interested|try|play|looking for|how about|what about|fancy|love)\b/i', $text)
            || preg_match("/\\b(?:don't want|do not want|hate|avoid|dislike|without|permanent|spectres?|zombies?|golems?|skeletons?)\\b/i", $text)) {
            return null;
        }
        $state->update(['lookup_request' => self::REQUEST, 'lookup_approved' => false, 'lookup_result' => null, 'suggested_build' => null]);

        return 'Sounds like you’d enjoy having minions do the fighting. Shall I look further and check PoE Vault for a current PoE 1 summoner guide?';
    }

    private function publisherMatches(array $guide, array $edition): bool
    {
        try {
            // Only this reviewed publisher URL is contacted. The owner's message stays local.
            $response = Http::withoutRedirecting()->connectTimeout(2)->timeout(4)
                ->withUserAgent('PoEIntelligencePlatform/1.0 (+https://github.com/josephdriver/poe-intelligence-platform)')
                ->get($guide['source']);
        } catch (ConnectionException) {
            return false;
        }
        if (! $response->ok() || ! preg_match('~<h1\b[^>]*>(.*?)</h1>~is', $response->body(), $m)) {
            return false;
        }
        $title = html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5);

        return str_contains($title, 'Poison Summon Raging Spirits Necromancer')
            && str_contains($title, '(PoE '.$edition['label'].' '.$edition['patch'].')');
    }
}
