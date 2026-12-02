<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class DropPlannerTest extends TestCase
{
    use RefreshDatabase;

    public function test_owned_lot_reserve_capacity_and_second_leg_comparison(): void
    {
        $end = now()->startOfHour();
        $id = DB::table('quotes')->insertGetId(['league' => 'Test', 'source' => 'ggg-hourly', 'denomination' => 'Ex', 'item' => 'A', 'category' => 'Currency', 'price' => 2, 'observed_at' => $end]);
        foreach ([['A', 'Ex', 10, 20], ['A', 'B', 10, 35], ['B', 'Ex', 35, 28]] as [$base,$quote,$a,$b]) {
            DB::table('exchange_pairs')->insert(['league' => 'Test', 'base' => $base, 'quote' => $quote, 'observed_at' => $end, 'base_units' => $a, 'quote_units' => $b]);
        }
        $lot = DB::table('stash_lots')->insertGetId(['quote_id' => $id, 'quantity' => 10, 'remaining' => 6, 'acquired_on' => now()->toDateString()]);
        $this->get("/drops/$id?lot=$lot&keep=4")->assertOk()->assertSee('Sell 2')->assertSee('or 5 via 7 intermediate units');
        $this->get("/drops/$id?lot=$lot&units=8")->assertStatus(422);
        $this->get("/drops/$id?units=20")->assertSee('No two-step route');
        $this->get("/drops/$id?units=2&keep=2")->assertSee('All 2 units are reserved')->assertDontSee('After a sale');
        $this->get("/drops/$id?cash=10&save=9")->assertSee('Maximum one-unit entry 1.0000');
        $this->assertDatabaseCount('trades', 0);
        $this->travel(4)->hours();
        $this->get("/drops/$id")->assertSee('Stale or historical')->assertSee('No two-step route');
    }

    public function test_reforge_counts_only_owned_unreserved_units_and_checks_unlock(): void
    {
        $prefix = 'Metadata/Items/Currency/DistilledEmotion';
        foreach ([1 => 2, 2 => 10] as $tier => $price) {
            $q = DB::table('quotes')->insertGetId(['league' => 'T', 'source' => 'ggg-hourly', 'denomination' => 'Ex', 'item' => $prefix.$tier, 'category' => 'Currency', 'price' => $price, 'observed_at' => now()->startOfHour()]);
            if ($tier === 1) {
                $id = $q;
            }
        }
        $this->get("/drops/$id?units=8&keep=1")->assertSee('Confirm your unlock')->assertDontSee('Use 6');
        $this->get("/drops/$id?units=8&keep=1&bench=1")->assertSee('Use 6')->assertSee('Keep 1 extra')->assertSee('8.0000 Ex before costs');
    }
}
