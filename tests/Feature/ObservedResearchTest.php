<?php

namespace Tests\Feature;

use App\Economy\PaperEvaluator;
use App\Economy\ReforgeComparison;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ObservedResearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_intra_hour_detection_uses_the_next_complete_hour_and_scopes_currency(): void
    {
        $start = CarbonImmutable::parse('2026-01-01 12:00:00', 'UTC');
        $market = ['league' => 'Example', 'source' => 'ggg-hourly', 'denomination' => 'Ex'];
        foreach ([10, 3, 12, 18] as $offset => $price) {
            $id = DB::table('quotes')->insertGetId($market + ['item' => 'A', 'category' => 'Currency', 'observed_at' => $start->addHours($offset), 'price' => $price, 'volume' => 200]);
            if (! $offset) {
                DB::table('signals')->insert(['quote_id' => $id, 'strategy' => 'Discount with turnover', 'version' => '1', 'target' => 15, 'detected_at' => $start->addMinutes(10), 'origin' => 'observed', 'review_at' => $start->addHours(6)]);
            }
        }
        $paper = new PaperEvaluator;
        $this->assertSame(0, $paper->run('ggg-hourly', $start->addHours(2)));
        $this->assertSame(1, $paper->run('ggg-hourly', $start->addHours(3)));
        $this->assertDatabaseHas('evaluations', ['hours' => 1, 'entry_price' => 12, 'within_entry_limit' => false, 'movement' => 50, 'target_seen' => true]);
    }

    public function test_reforging_compares_only_quotes_from_the_same_finished_hour(): void
    {
        $market = ['league' => 'Example', 'source' => 'ggg-hourly', 'denomination' => 'Ex'];
        foreach ([[1, 2, '12:00'], [2, 8, '12:00'], [3, 30, '11:00']] as [$tier,$price,$hour]) {
            DB::table('quotes')->insert($market + ['category' => 'Emotion', 'item' => 'Metadata/Items/Currency/DistilledEmotion'.$tier, 'price' => $price, 'observed_at' => "2026-01-01 $hour:00"]);
        }
        $rows = (new ReforgeComparison)->forMarket((object) $market);
        $this->assertCount(1, $rows);
        $this->assertEquals(6, $rows[0]['cost']);
        $this->assertEquals(2, $rows[0]['margin']);
        $this->get('/')->assertRedirect('/observatory');
        $this->get('/observatory')->assertOk()->assertSee('Liquid Emotion reforging');
    }
}
