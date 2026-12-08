<?php

namespace App\Economy;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class TelegramBugReportIntake
{
    /** Call only after verifying the Telegram webhook secret and expected owner. */
    public function capture(array $message, string $owner): ?string
    {
        if (! preg_match('/\A[1-9][0-9]{0,18}\z/', $owner) || ($message['chat']['type'] ?? null) !== 'private'
            || ! in_array($message['chat']['id'] ?? null, [$owner, (int) $owner], true)
            || ! in_array($message['from']['id'] ?? null, [$owner, (int) $owner], true)
            || isset($message['forward_origin'])) {
            return null;
        }

        $messageId = $message['message_id'] ?? null;
        $sentAt = $message['date'] ?? null;
        $albumId = $message['media_group_id'] ?? null;
        $photo = $this->photoSize($message['photo'] ?? null);
        if (! is_int($messageId) || $messageId < 1 || ! is_int($sentAt)
            || $sentAt < now()->subHour()->timestamp || $sentAt > now()->addMinutes(5)->timestamp || $photo === null
            || ($albumId !== null && (! is_string($albumId) || ! preg_match('/\A[a-zA-Z0-9_-]{1,80}\z/', $albumId)))) {
            return null;
        }

        $caption = $message['caption'] ?? null;
        $bugIntent = is_string($caption) && preg_match('/\b(?:bug|regression|broken|blank|stuck|crash(?:es|ed)?|fails?|wrong)\b/i', substr($caption, 0, 1024)) === 1;
        // Stage uncaptioned album members in case the intent arrives on another photo.
        if ($albumId === null && ! $bugIntent) {
            return null;
        }

        $scope = $albumId === null ? 'message:'.$messageId : 'album:'.$albumId;
        $group = hash('sha256', 'telegram-bug-v1:'.$owner.':'.$scope);
        $photoFingerprint = hash('sha256', $group.':'.$messageId);

        return DB::transaction(function () use ($group, $photoFingerprint, $photo, $bugIntent) {
            DB::table('telegram_bug_reports')->insertOrIgnore([
                'group_fingerprint' => $group,
                'reference' => (string) Str::uuid(),
                'expires_at' => now()->addDay(),
            ]);
            $report = DB::table('telegram_bug_reports')->where('group_fingerprint', $group)->lockForUpdate()->first();
            if (! $report || $report->expires_at <= now()->toDateTimeString()) {
                return null;
            }

            $photos = DB::table('telegram_bug_report_photos')->where('report_id', $report->id);
            if ($photos->count() < 10) {
                DB::table('telegram_bug_report_photos')->insertOrIgnore([
                    'report_id' => $report->id,
                    'message_fingerprint' => $photoFingerprint,
                    ...$photo,
                ]);
            }

            if (! $bugIntent || $report->reported_at !== null) {
                return null;
            }

            $acknowledged = DB::table('telegram_bug_reports')->where('id', $report->id)
                ->whereNull('reported_at')->update(['reported_at' => now()]);

            return $acknowledged === 1 ? $report->reference : null;
        }, 3);
    }

    /** Run independently of any incoming messages before enabling the webhook. */
    public function purgeExpired(): int
    {
        return DB::table('telegram_bug_reports')->where('expires_at', '<=', now())->delete();
    }

    private function photoSize(mixed $photos): ?array
    {
        if (! is_array($photos)) {
            return null;
        }
        $largest = null;
        foreach (array_slice($photos, 0, 10) as $photo) {
            if (! is_array($photo)) {
                continue;
            }
            $width = $photo['width'] ?? null;
            $height = $photo['height'] ?? null;
            if (! is_int($width) || ! is_int($height)
                || $width < 1 || $width > 16384 || $height < 1 || $height > 16384) {
                continue;
            }
            if ($largest === null || $width * $height > $largest['width'] * $largest['height']) {
                $largest = ['width' => $width, 'height' => $height];
            }
        }

        return $largest;
    }
}
