<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class StashTest extends TestCase
{
    use RefreshDatabase;

    public function test_partial_sale_cash_and_duplicate_receipt(): void
    {
        $this->seed();
        $q = DB::table('quotes')->where('item', 'Storm Rune')->first();
        $this->post('/stash', ['quote_id' => $q->id, 'quantity' => 3, 'unit_cost' => 1.5, 'acquired_on' => '2025-01-01'])->assertRedirect('/stash');
        $id = DB::table('stash_lots')->value('id');
        $this->get('/stash')->assertOk()->assertSee('3 units');
        $sale = ['quantity' => 2, 'proceeds' => 8, 'receipt' => (string) Str::uuid()];
        $this->post("/stash/$id/sell", $sale)->assertRedirect('/stash');
        $this->post("/stash/$id/sell", $sale)->assertRedirect('/stash');
        $this->assertDatabaseHas('stash_lots', ['remaining' => 1]);
        $this->assertDatabaseHas('accounts', ['cash' => 68]);
        $this->get('/stash')->assertSee('Realised P&amp;L 5.00', false);
    }
}
