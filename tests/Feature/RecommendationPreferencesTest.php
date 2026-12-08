<?php

namespace Tests\Feature;

use App\Economy\NotificationPreview;
use App\Economy\PositionBook;
use App\Economy\RecommendationPreferences;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class RecommendationPreferencesTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_feedback_ranks_without_deleting_and_undo_restores(): void
    {
        config(['market.telegram_secret' => 'test-hook', 'market.telegram_chat' => '123']);
        $send = fn ($id, $text, $from = 123) => $this->postJson('/api/telegram/callback', [
            'update_id' => $id,
            'message' => ['text' => $text, 'from' => ['id' => $from], 'chat' => ['id' => 123, 'type' => 'private']],
        ], ['X-Telegram-Bot-Api-Secret-Token' => 'test-hook']);

        $a = ['id' => 1, 'strategy' => 'Discount with turnover'];
        $b = ['id' => 2, 'strategy' => 'Corroborated item mention'];
        $prefs = app(RecommendationPreferences::class);
        $send(1, 'Show me fewer discounts', 999)->assertForbidden();
        $first = $send(2, 'Show me fewer discounts.')->assertOk()->json('text');
        $this->assertStringContainsString('Saved for PoE 2', $first);
        $send(2, 'Show me fewer discounts.')->assertNoContent();
        $this->assertSame([$b, $a], $prefs->rank([$a, $b], 'poe2'));
        $this->assertSame([$b], $prefs->rank([$a, $b], 'poe2', true));
        $this->assertSame([$a, $b], $prefs->rank([$a, $b], 'poe1', true));
        $this->assertStringContainsString('Discount with turnover: less', $send(3, 'What have I taught you?')->json('text'));

        $send(4, 'Never suggest guide mentions for poe1')->assertOk();
        $this->assertSame([$a], $prefs->rank([$a, $b], 'poe1', true));
        $send(5, 'Show me more discounts for poe2')->assertOk();
        $this->assertSame([$a, $b], $prefs->rank([$b, $a], 'poe2', true));
        $send(6, 'Undo that')->assertOk();
        $this->assertSame([$b], $prefs->rank([$a, $b], 'poe2', true));
        $send(7, 'Undo that')->assertOk();
        $this->assertSame([$a, $b], $prefs->rank([$a, $b], 'poe2', true));
        $this->assertStringContainsString('Bulk currency flip', $send(8, 'Show me fewer bulk flips')->json('text'));
        $this->assertDatabaseCount('recommendation_preferences', 4);
        $this->assertDatabaseCount('trades', 0);
    }

    public function test_scheduled_selection_hides_a_muted_strategy_but_on_demand_does_not(): void
    {
        $now = now();
        $quote = DB::table('quotes')->insertGetId([
            'league' => 'Fixture League',
            'source' => 'ggg-hourly',
            'denomination' => 'exalted',
            'item' => 'SyntheticOrb',
            'price' => 2,
            'observed_at' => $now,
            'category' => 'Currency',
            'volume' => 300,
        ]);
        DB::table('signals')->insert([
            'quote_id' => $quote, 'strategy' => 'Discount with turnover', 'version' => '1',
            'status' => 'Available', 'target' => 4, 'review_at' => $now->copy()->addHour(),
            'origin' => 'observed',
        ]);
        DB::table('accounts')->insert(['league' => PositionBook::accountKey((object) ['league' => 'Fixture League', 'source' => 'ggg-hourly', 'denomination' => 'exalted']), 'cash' => 100, 'max_entry' => 20, 'max_committed' => 30, 'level' => 35]);
        $preview = app(NotificationPreview::class);
        $this->assertCount(1, $preview->observed(true));
        app(RecommendationPreferences::class)->command('Never suggest discounts');
        $this->assertSame([], $preview->observed(true));
        $this->assertCount(1, $preview->observed());
        $this->assertDatabaseCount('signals', 1);
    }
}
