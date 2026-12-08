<?php

namespace Tests\Feature;

use App\Economy\TelegramBugReportIntake;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class TelegramBugReportIntakeTest extends TestCase
{
    use RefreshDatabase;

    public function test_out_of_order_album_yields_one_reference_and_replays_are_idempotent(): void
    {
        $intake = app(TelegramBugReportIntake::class);
        $message = [
            'date' => now()->timestamp,
            'chat' => ['id' => 123, 'type' => 'private'],
            'from' => ['id' => 123],
            'media_group_id' => 'album-38',
            'photo' => [
                ['width' => 100, 'height' => 50, 'file_id' => 'not-stored'],
                ['width' => 1000, 'height' => 500, 'file_id' => 'also-not-stored'],
            ],
        ];

        $this->assertNull($intake->capture($message + ['message_id' => 202], '123'));
        $captioned = $message + ['message_id' => 201, 'caption' => 'Stash goes blank on switching. Private example text.'];
        $reference = $intake->capture($captioned, '123');
        $this->assertNotNull($reference);
        $this->assertNull($intake->capture($captioned, '123'));
        $this->assertNull($intake->capture($message + ['message_id' => 203], '123'));
        $this->assertDatabaseCount('telegram_bug_reports', 1);
        $this->assertDatabaseCount('telegram_bug_report_photos', 3);
        $this->assertDatabaseHas('telegram_bug_reports', ['reference' => $reference]);
        $this->assertDatabaseHas('telegram_bug_report_photos', ['width' => 1000, 'height' => 500]);
        $dump = json_encode([DB::table('telegram_bug_reports')->get(), DB::table('telegram_bug_report_photos')->get()]);
        $this->assertStringNotContainsString('album-38', $dump);
        $this->assertStringNotContainsString('not-stored', $dump);
        $this->assertStringNotContainsString('Private example text', $dump);

        $this->assertStringContainsString('Saved expected behaviour', $intake->followUp("Bug $reference: expected the private guide to recognise my current act"));
        $this->assertSame(['area' => 'guide progression', 'fixture' => 'act-range guide heading', 'screenshot_count' => 3], $intake->handoff($reference));
        $intake->followUp("Bug $reference: expected the login token to work");
        $this->assertNull($intake->handoff($reference));

        $this->travel(25)->hours();
        $this->assertSame(1, $intake->purgeExpired());
        $this->assertDatabaseCount('telegram_bug_report_photos', 0);
        $this->assertNull($intake->capture($captioned, '123'));
        $this->assertDatabaseCount('telegram_bug_reports', 0);
    }

    public function test_webhook_is_owner_only_and_album_intake_defaults_off(): void
    {
        config(['market.telegram_secret' => 'hook', 'market.telegram_chat' => '123']);
        $headers = ['X-Telegram-Bot-Api-Secret-Token' => 'hook'];
        $msg = [
            'date' => now()->timestamp, 'chat' => ['id' => 123, 'type' => 'private'],
            'from' => ['id' => 123], 'message_id' => 11, 'caption' => 'Bug: screen blank',
            'photo' => [['width' => 100, 'height' => 100]],
        ];
        $send = fn ($id, $message) => $this->postJson('/api/telegram/callback', ['update_id' => $id, 'message' => $message], $headers);
        $send(1, $msg)->assertNoContent();
        $this->assertDatabaseCount('telegram_bug_reports', 0);
        config(['market.telegram_bug_reports_enabled' => true]);
        $send(2, array_replace($msg, ['from' => ['id' => 999]]))->assertForbidden();
        $send(3, $msg)->assertOk()->assertJsonPath('method', 'sendMessage');
        $send(3, $msg)->assertNoContent();
        $this->assertDatabaseCount('telegram_bug_reports', 1);
    }

    public function test_unrecognised_sender_and_non_bug_single_photo_are_ignored(): void
    {
        $intake = app(TelegramBugReportIntake::class);
        $message = [
            'date' => now()->timestamp,
            'chat' => ['id' => 123, 'type' => 'private'],
            'from' => ['id' => 999],
            'message_id' => 201,
            'caption' => 'Bug in stash view',
            'photo' => [['width' => 100, 'height' => 100]],
        ];

        $this->assertNull($intake->capture($message, '123'));
        $message['from']['id'] = 123;
        $message['caption'] = 'Look at these boots';
        $this->assertNull($intake->capture($message, '123'));
        $this->assertDatabaseCount('telegram_bug_reports', 0);
    }
}
