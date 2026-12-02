<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class WatchlistTest extends TestCase
{
    use RefreshDatabase;

    public function test_watched_series_survives_new_quotes_and_filters_to_one_market(): void
    {
        $scope = ['league' => 'Example', 'denomination' => 'Ex', 'item' => 'Orb', 'category' => 'Currency', 'source' => 'ggg-hourly'];
        $id = DB::table('quotes')->insertGetId($scope + ['observed_at' => now()->subDay(), 'price' => 1]);
        $this->post("/markets/$id/watch", ['watch' => 1])->assertRedirect();
        $new = DB::table('quotes')->insertGetId($scope + ['observed_at' => now(), 'price' => 2]);
        DB::table('quotes')->insert(array_merge($scope, ['source' => 'scout-archive', 'observed_at' => now(), 'price' => 3]));
        $this->get('/markets?search=orb&watched=1')->assertOk()->assertSee('1 matching price series')->assertSee('2 Ex')->assertDontSee('scout-archive');
        $this->post("/markets/$new/watch", ['watch' => 0])->assertRedirect();
        $this->get('/markets?watched=1')->assertSee('No commodities match');
    }

    public function test_candidate_filter_uses_the_selected_wallet_denomination(): void
    {
        $scope = ['league' => 'Example', 'denomination' => 'Ex', 'category' => 'Rune', 'source' => 'ggg-hourly', 'observed_at' => now(), 'volume' => 20];
        foreach ([2, 7] as $cost) {
            $id = DB::table('quotes')->insertGetId($scope + ['item' => "Rune $cost", 'price' => $cost]);
            DB::table('signals')->insert(['quote_id' => $id, 'strategy' => "Test $cost", 'version' => '1', 'target' => 10, 'status' => 'Closed', 'review_at' => now()->subDay()]);
        }
        $this->get('/observatory?capital=3&status=Closed')->assertOk()->assertSee('2.0000 Ex')->assertDontSee('7.0000 Ex');
    }
}
