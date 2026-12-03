<?php

namespace Tests\Feature;

use App\Economy\DiscountWithTurnover;
use App\Economy\ExchangePoller;
use App\Economy\MarketStatistics;
use App\Economy\NinjaOverview;
use App\Economy\ObservedAnalysis;
use App\Economy\PaperEvaluator;
use App\Economy\TelegramAlerts;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class MarketPipelineTest extends TestCase
{
    use RefreshDatabase;

    public function test_conditional_currency_overview_and_ten_minute_cooldown(): void
    {
        Http::fake([NinjaOverview::URL.'*' => Http::sequence()->push(['core' => ['primary' => 'chaos'], 'lines' => [['id' => 'exalt', 'primaryValue' => 3.4]]], 200, ['ETag' => '"v1"'])->push(null, 304)]);
        $p = new NinjaOverview;
        $this->assertSame(1, $p->poll('L', 'Currency', 'test'));
        $this->assertSame(0, $p->poll('L', 'Currency', 'test'));
        $this->travel(10)->minutes();
        $this->assertSame(0, $p->poll('L', 'Currency', 'test'));
        Http::assertSent(fn ($r) => $r->hasHeader('If-None-Match', '"v1"'));
        $this->assertDatabaseHas('quotes', ['denomination' => 'chaos', 'volume' => null, 'price' => 3.4]);
    }

    public function test_history_catches_up_then_waits_at_the_feed_boundary(): void
    {
        $this->travelTo(CarbonImmutable::createFromTimestampUTC(36000));
        DB::table('exchange_cursors')->insert(['stream' => hash('sha256', 'L|Ex'), 'cursor' => 0, 'updated_at' => now()]);
        Http::fake(['*' => Http::sequence()
            ->push(['next_change_id' => 3600, 'markets' => []])
            ->push(['next_change_id' => 7200, 'markets' => []])
            ->push(['next_change_id' => 7200, 'markets' => []])]);
        $poller = new ExchangePoller;
        $poller->poll('L', 'Ex', 'test');
        $this->travel(4)->minutes();
        $poller->poll('L', 'Ex', 'test');
        Http::assertSentCount(1);
        $this->travel(2)->minutes();
        $poller->poll('L', 'Ex', 'test');
        $this->assertDatabaseHas('exchange_cursors', ['cursor' => 7200]);
        $this->travel(6)->minutes();
        $poller->poll('L', 'Ex', 'test');
        $this->travel(6)->minutes();
        $poller->poll('L', 'Ex', 'test');
        Http::assertSentCount(3);
    }

    public function test_ggg_error_does_not_advance_cursor(): void
    {
        $this->travelTo(CarbonImmutable::createFromTimestampUTC(3600));
        Http::fake(['*' => Http::sequence()->push(['next_change_id' => 3600, 'markets' => []])->push([], 503)]);
        $p = new ExchangePoller;
        $p->poll('L', 'Ex', 'test');
        $this->travel(66)->minutes();
        try {
            $p->poll('L', 'Ex', 'test');
            $this->fail();
        } catch (RequestException $e) {
            $this->assertSame(503, $e->response->status());
        }
        $this->assertDatabaseHas('exchange_cursors', ['cursor' => 3600]);
        $this->assertDatabaseHas('provider_runs', ['result' => 'Failed']);
    }

    public function test_anomaly_ranking_and_no_future_prices_in_prediction(): void
    {
        $at = CarbonImmutable::parse('2026-01-01 12:00:00', 'UTC');
        $this->travelTo($at);
        foreach (['A' => 5, 'B' => 7] as $item => $entry) {
            for ($i = -24; $i <= 1; $i++) {
                DB::table('quotes')->insert(['source' => 'ggg-hourly', 'league' => 'L', 'item' => $item, 'category' => 'currency', 'denomination' => 'Ex', 'observed_at' => $at->addHours($i), 'price' => $i < 0 ? 10 : ($i === 0 ? $entry : 12), 'volume' => 150]);
            }
        }
        (new ObservedAnalysis)->ingestHour('L', 'Ex', $at);
        $rank = DB::table('signals')->join('quotes', 'quote_id', '=', 'quotes.id')->orderByRaw('1.0*target/price desc')->get();
        $this->assertEquals(['A', 'B'], $rank->pluck('item')->all());
        $this->assertEquals(10, $rank[0]->target);
        $paper = new PaperEvaluator;
        $this->assertSame(0, $paper->run('ggg-hourly', $at));
        $this->assertSame(2, $paper->run('ggg-hourly', $at->addHour()));
        $this->assertDatabaseHas('evaluations', ['hours' => 1, 'movement' => 140, 'target_seen' => true]);
        $this->assertSame(0, $paper->run('ggg-hourly', $at->addDay()));
        $this->assertNull((new DiscountWithTurnover)->detect(array_fill(0, 24, 10), 5, 1));
        $this->assertEquals(50, MarketStatistics::window([2, 3])['change']);
    }

    public function test_telegram_transport_cooldown_and_quiet_hours(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-01-01 23:00 UTC'));
        config(['market.telegram_token' => 'fixture', 'market.telegram_chat' => '123', 'market.quiet_start' => 22, 'market.quiet_end' => 7]);
        Http::fake(['*' => Http::response(['ok' => true])]);
        $t = new TelegramAlerts;
        $a = ['id' => 1, 'title' => 'Test', 'reason' => 'Test', 'capital' => 2, 'risk' => 'Test', 'expires' => 'Tomorrow'];
        $this->assertSame('quiet hours', $t->send($a));
        $this->travel(9)->hours();
        $this->assertSame('sent', $t->send($a));
        $this->assertSame('suppressed', $t->send($a));
        Http::assertSentCount(1);
    }
}
