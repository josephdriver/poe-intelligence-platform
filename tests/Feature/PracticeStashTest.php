<?php

namespace Tests\Feature;

use App\Economy\PracticeStash;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PracticeStashTest extends TestCase
{
    use RefreshDatabase;

    public function test_surplus_uses_only_the_practice_league_and_expected_observed_denomination(): void
    {
        config(['market.league' => 'Practice league']);
        $quote = ['league' => 'Practice league', 'source' => 'ggg-hourly', 'denomination' => PracticeStash::EXALT,
            'item' => 'Metadata/Items/Currency/CurrencyRerollRare', 'category' => 'Currency', 'price' => 3,
            'observed_at' => now()->startOfHour()];
        foreach ([[], ['league' => 'Other'], ['denomination' => 'Divine'], ['source' => 'fixture']] as $override) {
            DB::table('quotes')->insert($override + $quote);
        }
        $accounts = DB::table('accounts')->get();
        $data = app(PracticeStash::class)->evaluate();
        $this->assertEquals(6, $data['lots'][0]['surplus_mark']);
        $this->assertEquals(2, $data['lots'][0]['free']);
        $this->assertEquals(15, $data['available']);
        $this->assertEquals(5, $data['max_entry']);
        $this->get('/practice')->assertOk()->assertSee('Synthetic character')->assertSee('6.00 Ex')->assertSee('Reference value unknown');
        $this->assertDatabaseCount('stash_lots', 0);
        $this->assertEquals($accounts, DB::table('accounts')->get());
        $this->assertDatabaseCount('trades', 0);
        $this->assertDatabaseCount('signals', 0);
        $this->travel(3)->hours();
        $this->get('/practice')->assertSee('Wait for a fresh market observation.');
    }
}
