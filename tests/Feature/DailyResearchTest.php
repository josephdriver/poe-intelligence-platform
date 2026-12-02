<?php

namespace Tests\Feature;

use App\Economy\DailyResearch;
use App\Economy\UniqueOverview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class DailyResearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_listing_discount_is_variant_specific_and_never_trade_volume(): void
    {
        $line = ['itemId' => 'Example Ring', 'listingCount' => 9, 'primaryValue' => 4, 'corrupted' => false];
        Http::fake([UniqueOverview::URL.'*' => Http::sequence()
            ->push(['core' => ['primary' => 'divine'], 'lines' => [$line]])
            ->push(['core' => ['primary' => 'divine'], 'lines' => [array_merge($line, ['primaryValue' => 3]), array_merge($line, ['primaryValue' => 1, 'corrupted' => true])]])]);
        $provider = app(UniqueOverview::class);
        $provider->poll('T', 'UniqueAccessories', 'test');
        $this->travel(24)->hours();
        $provider->poll('T', 'UniqueAccessories', 'test');
        $r = app(DailyResearch::class)->uniques('T', 'divine', 3);
        $this->assertCount(2, $r['prices']);
        $this->assertCount(1, $r['reviews']);
        $this->assertEquals(25, $r['reviews']->first()['drop']);
        $this->assertNull(DB::table('quotes')->value('volume'));
    }

    public function test_two_session_screen_requires_sustained_turnover_and_budget(): void
    {
        $market = ['league' => 'T', 'source' => 'ggg-hourly', 'denomination' => 'Ex', 'category' => 'Currency'];
        foreach (range(0, 23) as $hour) {
            foreach (['Bulk', 'Spike', 'Expensive'] as $item) {
                if ($item === 'Spike' && $hour > 5) {
                    continue;
                }
                DB::table('quotes')->insert($market + ['item' => $item, 'price' => ($item === 'Expensive' ? 100 : 2) + $hour % 4, 'volume' => 200, 'observed_at' => now()->startOfHour()->subHours($hour)]);
            }
        }
        $daily = app(DailyResearch::class);
        $rows = $daily->commodities('T', 'Ex', 10)['rows'];
        $this->assertSame(['Bulk'], array_column($rows, 'item'));
        $this->assertEquals(2400, $rows[0]['early']);
        $this->assertEquals(2400, $rows[0]['late']);
        $this->assertEquals(5, $daily->roundTrip(2, 3, 8, 3)['net']);
        $this->get('/daily?capital=10&buy=2&sell=3&units=8&costs=3')->assertOk()->assertSee('Above your entered commodity budget');
    }
}
