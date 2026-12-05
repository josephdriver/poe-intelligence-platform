<?php

namespace Tests\Feature;

use App\Economy\ObservedAnalysis;
use App\Economy\OrderedExchangeOutcome;
use App\Economy\PositionBook;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class OrderedExchangeOutcomeTest extends TestCase
{
    use RefreshDatabase;

    private const MARKET = ['league' => 'Example', 'source' => 'ggg-hourly', 'denomination' => 'Ex'];
    private const START = '2026-01-01 12:00:00';

    private function quote(int $offset, int $price): int
    {
        return DB::table('quotes')->insertGetId(self::MARKET + [
            'item' => 'A', 'category' => 'Currency', 'price' => $price, 'volume' => 200,
            'observed_at' => CarbonImmutable::parse(self::START, 'UTC')->addHours($offset),
        ]);
    }

    public function test_first_affordable_entry_precedes_exit_with_independent_horizons(): void
    {
        $start = CarbonImmutable::parse(self::START, 'UTC');
        $decision = $start->addMinutes(10);
        $id = DB::table('signals')->insertGetId([
            'quote_id' => $this->quote(0, 10), 'target' => 15, 'entry_budget' => 5,
            'strategy' => 'Discount with turnover', 'version' => '1', 'origin' => 'observed',
            'detected_at' => $decision, 'review_at' => $start->addHours(6), 'status' => 'Expired',
        ]);
        // The first hour overlaps the decision. A target before entry cannot close a position.
        foreach (array_reverse(range(1, 72)) as $hour) {
            $price = match ($hour) {1 => 2, 2 => 16, 3 => 9, 4 => 5, 25 => 18, default => 10};
            $this->quote($hour, $price);
        }
        $signal = DB::table('signals')->join('quotes', 'quotes.id', '=', 'quote_id')->where('signals.id', $id)->first();
        $evaluate = fn ($asOf) => app(OrderedExchangeOutcome::class)->forSignal($signal, $asOf);
        $early = $evaluate($decision->addHours(24)->subSecond());
        $this->assertSame('Pending horizon', $early[24]['status']);
        $result = $evaluate($decision->addHours(72));
        $this->assertSame('Entry observed without a later target', $result[24]['status']);
        $this->assertEquals(10, $result[24]['mark']);
        $this->assertSame($start->addHours(4)->toDateTimeString(), $result[72]['entry']['time']);
        $this->assertSame($start->addHours(25)->toDateTimeString(), $result[72]['exit']['time']);
        $this->get("/opportunities/$id")->assertOk()->assertSee('Gross difference 13.0000 Ex');

        $signal->review_at = $start->addHours(4)->toDateTimeString();
        $this->assertSame('No qualifying entry before expiry', $evaluate($decision->addHours(72))[72]['status']);
        $signal->entry_budget = null;
        $this->assertEquals(9, $evaluate($decision->addHours(72))[72]['entry']['price']);
        DB::table('quotes')->where('observed_at', $start->addHours(2))->delete();
        $this->assertSame('Unknown · missing hourly observations', $evaluate($decision->addHours(72))[24]['status']);
    }

    public function test_live_decision_captures_the_market_wallet_limit_once(): void
    {
        $start = CarbonImmutable::parse(self::START, 'UTC');
        $this->travelTo($start);
        foreach (range(-24, -1) as $hour) {
            $this->quote($hour, 20);
        }
        $this->quote(0, 10);
        $key = PositionBook::accountKey((object) self::MARKET);
        DB::table('accounts')->insert(['league' => $key, 'cash' => 40, 'max_entry' => 30, 'max_committed' => 20, 'position_percent' => 25, 'level' => 1]);
        $analysis = app(ObservedAnalysis::class);
        $analysis->ingestHour('Example', 'Ex', $start, true);
        DB::table('accounts')->where('league', $key)->update(['cash' => 0]);
        $analysis->ingestHour('Example', 'Ex', $start, true);
        $this->assertDatabaseCount('signals', 1);
        $this->assertDatabaseHas('signals', ['entry_budget' => 10, 'origin' => 'observed', 'detected_at' => self::START]);
    }
}
