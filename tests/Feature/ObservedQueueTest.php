<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ObservedQueueTest extends TestCase
{
    use RefreshDatabase;

    public function test_funded_owner_records_observed_round_trip_and_reconciles_cash(): void
    {
        $market=['league'=>'Example', 'source'=>'ggg-hourly', 'denomination'=>'Ex'];
        $qid=DB::table('quotes')->insertGetId($market+['item'=>'Orb','category'=>'Currency','price'=>3,'observed_at'=>now()]);
        $id=DB::table('signals')->insertGetId(['quote_id'=>$qid,'strategy'=>'Example strategy','version'=>'1','target'=>5,'review_at'=>now()->addHour()]);
        $this->post('/observatory/wallet',$market+['cash'=>10,'max_entry'=>5,'max_committed'=>8])->assertRedirect();
        $this->post("/signals/$id/queue")->assertRedirect();
        $this->get('/queue')->assertOk()->assertSee('Release reservation');
        $this->post("/record/$id",['side'=>'buy','amount'=>2.9])->assertRedirect();
        $this->get('/queue')->assertSee('Recorded one-unit acquisition cost 2.9');
        $this->post("/record/$id",['side'=>'sell','amount'=>4.3])->assertRedirect();
        $this->get('/queue')->assertSee('No open positions.');
        $this->get("/opportunities/$id")->assertSee('Closed');
        $this->assertDatabaseHas('accounts',['cash'=>11.4]);
    }
}
