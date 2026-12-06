<?php

namespace App\Economy;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class TelegramAlerts
{
    public function send(array $alert): string
    {
        if (! config('market.telegram_token') || ! config('market.telegram_chat')) {
            return 'preview';
        }
        // Keep the reservation on an ambiguous delivery timeout to avoid duplicates.
        $unit = $alert['unit'] ?? 'Ex';
        $scope = $alert['league'] ?? 'Synthetic replay';
        $message = $scope.' · '.$alert['title']."\n".$alert['reason']."\nCapital: ".$alert['capital'].' '.$unit." · Net profit unknown\n".$alert['risk']."\nReview by ".$alert['expires']." UTC\n".($alert['verification'] ?? $alert['url'] ?? url('/demo?signal='.$alert['id']))."\n/check ".$alert['id'];

        return $this->deliver('signal:'.($alert['suppression_key']??$alert['id']), $message, ['inline_keyboard' => [[['text' => 'Queue', 'callback_data' => 'queue:'.$alert['id']], ['text' => 'Dismiss', 'callback_data' => 'dismiss:'.$alert['id']]]]]);
    }

    public function digest(array $alerts): string
    {
        if (! $alerts) {
            return 'no eligible opportunities';
        }
        $lines = ['Daily opportunity review · '.now('UTC')->toDateString()];
        foreach (array_slice($alerts, 0, 8) as $alert) {
            $lines[] = mb_substr($alert['title'], 0, 100).' · '.$alert['capital'].' '.($alert['unit'] ?? 'Ex').' · review by '.$alert['expires'].' UTC';
        }
        $lines[] = url('/observatory');

        return $this->deliver('digest:'.now('UTC')->toDateString(), implode("\n", $lines), null);
    }

    public function session(string $league, string $localDate, array $lines): string
    {
        if (!$lines) return 'no eligible opportunities';
        $message = $league." · next session\n".implode("\n\n",$lines)."\n".url('/build-watch');
        return $this->deliver('session:'.$league.':'.$localDate,$message,null);
    }

    public function guideChanges(string $league, bool $inBrief = false, bool $preview = false, bool $retryDeferred = false): array
    {
        $channel = $inBrief ? 'brief' : 'immediate';
        $lines = [];
        $queue = DB::table('guide_changes')->where('league', $league);
        if ($inBrief && ! $retryDeferred && ! $preview) {
            // Remember the due play night if quiet hours cover the entire scheduled hour.
            (clone $queue)->where('brief', 'pending')->update(['brief' => 'due']);
        }
        $states = $inBrief ? ($preview ? ['pending', 'due'] : ['due']) : ['pending'];
        foreach ($queue->whereIn($channel, $states)->orderBy('id')->cursor() as $change) {
            $message = ($inBrief ? 'Play-night brief' : 'Guide change').' · '.$change->league."\n"
                .$change->creator.' · '.$change->build.' · '.$change->item.' · '.$change->role."\n"
                .$change->excerpt."\n".$change->published_at." UTC\n".$change->url;
            if ($preview) {
                $lines[] = $message;
                continue;
            }
            if ($reason = $this->deferred()) {
                return [$reason];
            }
            $row = DB::table('guide_changes')->where('id', $change->id);
            if (! (clone $row)->where($channel, $change->$channel)->update([$channel => 'sending'])) {
                continue;
            }
            // A lost response leaves a durable ambiguous receipt for owner reconciliation.
            try {
                $result = $this->deliver('guide:'.$channel.':'.$change->fingerprint, $message, null);
            } catch (RuntimeException $exception) {
                $row->update([$channel => $exception->getMessage() === 'Telegram delivery failed.' ? $change->$channel : 'unknown']);
                throw $exception;
            }
            $row->update([$channel => $result === 'sent' ? 'sent' : $change->$channel]);
            $lines[] = $result;
        }

        return $lines;
    }

    private function deferred(): ?string
    {
        if (! config('market.telegram_token') || ! config('market.telegram_chat')) {
            return 'preview';
        }
        $hour = now('UTC')->hour;
        $start = config('market.quiet_start');
        $end = config('market.quiet_end');
        if ($start !== null && $end !== null && ($start <= $end ? $hour >= $start && $hour < $end : $hour >= $start || $hour < $end)) {
            return 'quiet hours';
        }

        return null;
    }

    private function deliver(string $identity, string $message, ?array $keyboard): string
    {
        if ($reason = $this->deferred()) {
            return $reason;
        }
        $token = config('market.telegram_token');
        $chat = config('market.telegram_chat');
        $key = 'telegram:'.hash('sha256', $chat.':'.$identity);
        if (! Cache::add($key, true, now()->addDay())) {
            return 'suppressed';
        }
        try {
            $payload = ['chat_id' => $chat, 'text' => mb_substr($message,0,4096), 'link_preview_options'=>['is_disabled'=>true]];
            if ($keyboard) {
                $payload['reply_markup'] = $keyboard;
            }
            $response = Http::timeout(10)->post("https://api.telegram.org/bot$token/sendMessage", $payload);
        } catch (ConnectionException) {
            throw new RuntimeException('Telegram transport unavailable.');
        }
        if (! $response->successful() || $response->json('ok') !== true) {
            Cache::forget($key);
            throw new RuntimeException('Telegram delivery failed.');
        }

        return 'sent';
    }
}
