<?php

namespace Tests\Feature;

use App\Economy\RelativeMarket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class RelativeMarketTest extends TestCase
{
    use RefreshDatabase;

    public function test_aligned_hourly_conversion_and_correlation_ignore_missing_hours(): void
    {
        $end = now()->toImmutable()->startOfHour();
        $scope = ['league' => 'T', 'source' => 'ggg-hourly', 'denomination' => 'Ex', 'category' => 'Rune'];
        foreach (range(0, 30) as $i) {
            $a = 5 + ($i % 3);
            foreach (['A' => $a, 'B' => 2 * $a] as $item => $price) {
                if ($i === 12 && $item === 'B') {
                    continue;
                }
                DB::table('quotes')->insert($scope + ['item' => $item, 'price' => $price, 'observed_at' => $end->subHours($i)]);
            }
        }
        $last = DB::table('quotes')->where('item', 'A')->latest('observed_at')->first();
        $r = app(RelativeMarket::class)->compare($last, 'B');
        $this->assertEquals(0.5, $r['current']);
        $this->assertEquals(0, $r['change']);
        $this->assertEqualsWithDelta(1, $r['correlation'], 0.0000001);
        $this->assertSame(28, $r['pairs']);
        DB::table('quotes')->where('item', 'B')->where('observed_at', $end)->delete();
        $this->assertNull(app(RelativeMarket::class)->compare($last, 'B')['current']);
    }
}
