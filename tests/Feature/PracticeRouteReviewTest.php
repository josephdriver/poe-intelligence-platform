<?php

namespace Tests\Feature;

use App\Economy\PracticeRouteReview;
use App\Economy\PracticeStash;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PracticeRouteReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_fixed_route_is_scored_at_exact_completed_hours_including_losing_and_missing_legs(): void
    {
        $this->travelTo(Carbon::parse('2026-12-03 22:59:00', 'UTC'));
        $item = 'Metadata/Items/Currency/CurrencyRemoveMod';
        $via = 'Metadata/Items/Currency/CurrencyRerollRare';
        $end = PracticeStash::EXALT;
        foreach (['2026-12-01 23:00:00', '2026-12-02 23:00:00', '2026-12-03 23:00:00'] as $at) {
            foreach ([[$end, $item, 90, 1], [$item, $via, 1, 3], [$via, $end, 3, 78]] as [$base, $quote, $a, $b]) {
                if ($at === '2026-12-01 23:00:00' && $base === $via) {
                    continue;
                }
                DB::table('exchange_pairs')->insert(['league' => 'Forbidden Rites', 'observed_at' => $at,
                    'base' => $base, 'quote' => $quote, 'base_units' => $a, 'quote_units' => $b]);
            }
        }
        $review = app(PracticeRouteReview::class);
        $rows = $review->sessions('Forbidden Rites')['rows'];
        $this->assertNull($review->sessions('Other'));
        $this->assertSame('Insufficient pair data', $rows[1]['status']);
        $this->assertNull($rows[1]['extra']);
        $this->assertSame(-12, $rows[2]['extra']);
        $this->assertSame('Pending', $rows[3]['status']);
        $this->assertNull($rows[3]['direct']);
        $this->travel(2)->minutes();
        $this->assertSame(-12, $review->sessions('Forbidden Rites')['rows'][3]['extra']);
    }
}
