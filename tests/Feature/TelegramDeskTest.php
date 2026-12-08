<?php

namespace Tests\Feature;

use App\Economy\TelegramDesk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class TelegramDeskTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_commands_reconcile_one_fill_even_on_duplicate_delivery(): void
    {
        $this->seed();
        config(['market.telegram_secret' => 'hook', 'market.telegram_chat' => '123']);
        $id = DB::table('signals')->where('status', 'Available')->value('id');
        $msg = ['from' => ['id' => 123], 'chat' => ['id' => 123, 'type' => 'private'], 'text' => "/queue_item $id"];
        $headers = ['X-Telegram-Bot-Api-Secret-Token' => 'hook'];
        $send = fn ($update, $message) => $this->postJson('/api/telegram/callback', ['update_id' => $update, 'message' => $message], $headers);
        $send(1, array_merge($msg, ['from' => ['id' => 999]]))->assertForbidden();
        $send(1, $msg)->assertOk()->assertJsonPath('text', "Opportunity #$id · Queued");
        $msg['text'] = "/bought $id 1.25";
        $send(2, $msg)->assertOk()->assertJsonPath('method', 'sendMessage');
        $send(2, $msg)->assertNoContent();
        $msg['text'] = "/sold $id 2";
        $send(3, $msg)->assertOk()->assertJsonPath('text', "Opportunity #$id · Closed · recorded 2 Ex");
        $this->assertDatabaseCount('trades', 2);
    }

    public function test_pre_vendor_check_uses_only_pasted_evidence_and_creates_no_trade(): void
    {
        config(['market.telegram_secret' => 'hook', 'market.telegram_chat' => '123']);
        $headers = ['X-Telegram-Bot-Api-Secret-Token' => 'hook'];
        $send = fn ($id, $text, $sender = 123) => $this->postJson('/api/telegram/callback', [
            'update_id' => $id,
            'message' => ['from' => ['id' => $sender], 'chat' => ['id' => 123, 'type' => 'private'], 'text' => $text],
        ], $headers);
        $boots = "Item Class: Boots\nRarity: Magic\nFixture Boots\n--------\nRequirements:\nLevel: 12\nDex: 15\n--------\n20% increased Movement Speed";
        $send(10, "/vendor\n".$boots, 999)->assertForbidden();
        $send(10, "Anything in my bag I shouldn’t vendor?")->assertOk()->assertJsonPath('text', \App\Economy\VendorCheck::PROMPT);
        $flagged = $send(11, $boots)->assertOk()->assertJsonPath('method', 'sendMessage')->json('text');
        $this->assertStringContainsString('Hold for an alt: boots requiring level 12', $flagged);
        $this->assertStringContainsString('Based only on pasted text', $flagged);
        $unmatched = $send(12, "/vendor\n".str_replace('Level: 12', 'Level: 42', $boots))->assertOk()->json('text');
        $this->assertStringContainsString('No keeper matched', $unmatched);
        $this->assertStringNotContainsString('Hold for an alt', $unmatched);
        $this->assertDatabaseCount('trades', 0);
    }

    public function test_manual_listing_draft_uses_remaining_units_and_makes_no_sale(): void
    {
        $q = DB::table('quotes')->insertGetId(['league' => 'T', 'source' => 'ninja-unique', 'denomination' => 'divine', 'item' => 'Ring', 'price' => 3, 'observed_at' => now(), 'category' => 'UniqueAccessories']);
        $lot = DB::table('stash_lots')->insertGetId(['quote_id' => $q, 'quantity' => 3, 'remaining' => 2, 'acquired_on' => now()->toDateString()]);
        $desk = app(TelegramDesk::class);
        $this->assertStringContainsString('2 × Ring', $desk->command('/stash'));
        $this->assertStringContainsString('exceeds', $desk->command("/listing $lot 3 2.5"));
        $this->assertStringContainsString('Gross if all sell: 5 divine', $desk->command("/listing $lot 2 2.5"));
        $this->assertDatabaseCount('stash_sales', 0);
        $this->assertStringContainsString('total net proceeds 4.8 divine', $desk->command("/stash_sold $lot 2 4.8"));
        $this->assertDatabaseHas('stash_lots', ['id' => $lot, 'remaining' => 0]);
        $this->assertDatabaseHas('accounts', ['cash' => 4.8]);
    }
}
