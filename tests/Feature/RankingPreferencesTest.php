<?php

namespace Tests\Feature;

use App\Economy\MarketBrief;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class RankingPreferencesTest extends TestCase
{
    use RefreshDatabase;

    public function test_capital_priority_corroboration_and_concentration_limits(): void
    {
        $market=['league'=>'T','source'=>'ggg-hourly','denomination'=>'Ex'];
        foreach([['A',1,2,150],['B',3,9,300]] as [$item,$price,$target,$volume]) {
            $q=DB::table('quotes')->insertGetId($market+compact('item','price','volume')+['category'=>'Currency','observed_at'=>now()->startOfHour()]);
            $id=DB::table('signals')->insertGetId(['quote_id'=>$q,'strategy'=>'Discount with turnover','version'=>'1','target'=>$target,'review_at'=>now()->addHour()]);
        }
        $brief=app(MarketBrief::class);
        $wallet=['entry_limit'=>10, 'rank_by'=>'capital'];
        $this->assertSame('A',$brief->candidates((object)$market,$wallet)[0]['item']);
        $this->assertSame('B',$brief->candidates((object)$market,$wallet+['minimum_units'=>200])[0]['item']);
        $this->assertSame([],$brief->candidates((object)$market,$wallet+['require_source'=>true]));
        $this->post('/observatory/wallet',$market+['cash'=>10,'max_entry'=>10,'max_committed'=>10,'position_percent'=>25])->assertRedirect();
        $this->post("/signals/$id/queue")->assertStatus(422);
    }
}
