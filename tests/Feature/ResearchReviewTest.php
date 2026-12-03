<?php

namespace Tests\Feature;

use App\Economy\ResearchReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class ResearchReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_writeback_is_evidence_scoped_repeatable_and_expires(): void
    {
        config(['market.league' => 'Test', 'market.reference' => 'Ex']);
        $scope = ['league' => 'Test', 'source' => 'ggg-hourly', 'denomination' => 'Ex', 'item' => 'Rune', 'category' => 'Currency', 'volume' => 200];
        $hour = now()->startOfHour();
        DB::table('quotes')->insert($scope + ['price' => 4, 'observed_at' => $hour->copy()->subHour()]);
        $id = DB::table('quotes')->insertGetId($scope + ['price' => 2, 'observed_at' => $hour]);
        $signal = DB::table('signals')->insertGetId(['quote_id' => $id, 'strategy' => 'Discount', 'version' => '1', 'target' => 4,
            'review_at' => now()->addHour(), 'status' => 'Under validation', 'origin' => 'observed']);
        $review = new ResearchReview;
        $ticket = array_key_first($review->pending());
        $input = ['ticket' => $ticket, 'role' => 'unclear', 'check' => 'bid'];
        foreach ([['role' => 'required'], ['content_id' => 999]] as $invalid) {
            try {
                $review->record($invalid + $input);
                $this->fail('Unexpected review accepted');
            } catch (InvalidArgumentException) {
                $this->assertDatabaseCount('research_reviews', 0);
            }
        }
        $review->record($input);
        $review->record($input);
        $this->assertDatabaseCount('research_reviews', 1);
        $this->assertSame([], $review->pending());
        $this->get("/opportunities/$signal")->assertSee('Prior 24h median 4 across 1 observed hours');
        $this->assertDatabaseHas('signals', ['id' => $signal, 'status' => 'Under validation']);
        $this->travel(2)->hours();
        $this->expectException(InvalidArgumentException::class);
        $review->record($input);
    }
}
