<?php

namespace Tests\Feature;

use App\Economy\ConversionAnalysis;
use App\Economy\HoldingReview;
use App\Economy\MarketBrief;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class MarketDecisionTest extends TestCase
{
    use RefreshDatabase;

    public function test_newest_decision_suppresses_older_repeats_and_can_be_dismissed_without_cash(): void
    {
        $scope = ['league' => 'Test', 'source' => 'ggg-hourly', 'denomination' => 'Ex'];
        foreach ([2, 1] as $age) {
            $quote = DB::table('quotes')->insertGetId($scope + ['item' => 'A', 'category' => 'Rune', 'price' => 2, 'volume' => 50, 'observed_at' => now()->startOfHour()->subHours($age-1)]);
            $id = DB::table('signals')->insertGetId(['quote_id' => $quote, 'strategy' => 'Discount', 'version' => '1', 'target' => 3, 'review_at' => now()->addHour(), 'status'=>'Under validation']);
        }
        $this->get("/opportunities/$id")->assertOk()->assertSee('Execution checklist')->assertSee('Official hourly exchange digest');
        $this->assertCount(1, app(MarketBrief::class)->candidates((object) $scope, null));
        $this->post("/signals/$id/dismiss")->assertRedirect();
        $this->assertSame([], app(MarketBrief::class)->candidates((object) $scope, null));
    }

    public function test_existing_holding_requires_fresh_premium_and_traded_volume(): void
    {
        $scope = ['league' => 'Test', 'source' => 'ggg-hourly', 'denomination' => 'Ex', 'item'=>'A'];
        $lot=(object)($scope+['remaining'=>8]);
        $hour=now()->startOfHour();
        foreach(range(0,24) as $age) {
            DB::table('quotes')->insert($scope+['category'=>'Rune','price'=>$age?10:12,'volume'=>100,'observed_at'=>$hour->copy()->subHours($age)]);
        }
        $this->assertNull(app(HoldingReview::class)->assess($lot));
        DB::table('quotes')->where('observed_at',$hour)->update(['volume'=>200]);
        $this->assertEqualsWithDelta(20,app(HoldingReview::class)->assess($lot)['premium'],0.001);
        $this->travel(4)->hours();
        $this->assertNull(app(HoldingReview::class)->assess($lot));
    }

    public function test_conversion_cycles_use_whole_units_capacity_and_market_hour(): void
    {
        $prefix='Metadata/Items/Currency/';
        [$a,$b,$c]=array_map(fn ($id)=>$prefix.$id,['CurrencyCorrupt','CurrencyModValues','CurrencyRemoveMod']);
        $scope=['source'=>'ggg-hourly','league'=>'Test','denomination'=>$a];
        $end='2026-01-01 00:00:00';
        DB::table('quotes')->insert($scope+['category'=>'Currency','price'=>1,'observed_at'=>$end,'item'=>$b]);
        $pages=[];
        foreach ([[$a,$b,10,21],[$b,$c,21,32],[$c,$a,32,13]] as [$base,$quote,$x,$y]) {
            $pages[]=['league'=>'Test','market_pair'=>[$base,$quote],'volume_traded'=>[$base=>$x,$quote=>$y]];
        }
        $service=app(ConversionAnalysis::class);
        $service->capture($pages,'Test',$end);
        $this->assertEquals(13,$service->compare((object)$scope,10,0)[0]['gross_after_slippage']);
        $this->assertSame([],$service->compare((object)$scope,14,0));
        $this->assertSame([],$service->compare((object)$scope,1,0.05));
    }
}
