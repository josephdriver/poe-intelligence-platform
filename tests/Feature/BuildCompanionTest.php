<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class BuildCompanionTest extends TestCase
{
    use RefreshDatabase;

    public function test_starter_choice_and_upgrade_remain_scoped_to_game_league_and_character(): void
    {
        $this->travelTo(now('UTC')->parse('2026-12-08T01:00:00Z'));
        config(['market.telegram_secret' => 'fixture-hook', 'market.telegram_chat' => '123']);
        $send = fn ($id, $text) => $this->postJson('/api/telegram/callback', [
            'update_id' => $id,
            'message' => ['text' => $text, 'from' => ['id' => 123], 'chat' => ['id' => 123, 'type' => 'private']],
        ], ['X-Telegram-Bot-Api-Secret-Token' => 'fixture-hook'])->assertOk()->json('text');
        $this->assertStringContainsString('Which game', $send(1, 'Give me two fun starter builds'));
        $this->assertStringContainsString('Which game', $send(2, 'Starter builds for PoE 1 or PoE 2?'));
        $this->assertStringContainsString('Covens of Umbra', $send(3, 'Two starter builds for PoE 1'));
        $this->assertStringContainsString('lolcohol-grenade-gemling', $send(4, 'Starter builds for PoE 2'));
        $this->assertStringContainsString('Saved RF Chieftain', $send(5, 'Use RF Chieftain for Delta in PoE 1.'));
        $this->assertStringContainsString('Saved Plant Oracle', $send(6, 'Use Plant Oracle for Delta in PoE 2.'));
        $this->assertStringContainsString('Saved Cyclone Slayer', $send(7, 'Use Cyclone Slayer for DeltaAlt in PoE 1.'));
        $reply = $send(8, 'What should Delta upgrade in PoE 1 at level 6 act 1?');
        $this->assertStringContainsString('RF Chieftain', $reply);
        $this->assertStringContainsString('https://pohx.net/', $reply);
        $this->assertStringNotContainsString('Plant Oracle', $reply);
        $this->assertSame(1, substr_count($reply, 'Delta'));
        $this->assertStringContainsString('Did you mean Delta?', $send(9, 'What should Dleta upgrade in PoE 1 at level 6 act 1?'));
        $this->assertStringContainsString('haven’t checked', $send(10, 'What should Delta upgrade in PoE 2 at level 28 act 2?'));
        $this->assertDatabaseCount('companion_character_builds', 3);

        $this->travelTo(now('UTC')->parse('2026-12-12T01:00:00Z'));
        $stale = $send(11, 'Starter builds for PoE 2');
        $this->assertStringContainsString('don’t have a current', $stale);
        $this->assertStringNotContainsString('Forbidden Rites', $stale);
        $this->assertStringContainsString('Covens of Umbra', $send(12, 'Starter builds for PoE 1'));
    }
}
