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
        $this->getJson('/api/research/inbox')->assertUnauthorized();
        config(['market.review_token_hash' => hash('sha256', 'scoped-test')]);
        $this->withToken('scoped-test')->getJson('/api/research/inbox')->assertOk()->assertJsonPath("$ticket.signal", $signal);
        $this->postJson('/api/research/reviews', $input)->assertNoContent();
        $this->postJson('/api/research/reviews', $input)->assertNoContent();
        config(['market.owner_hash' => password_hash('owner-test', PASSWORD_BCRYPT)]);
        $this->get("/opportunities/$signal")->assertUnauthorized();
        config(['market.owner_hash' => null]);
        $this->assertDatabaseCount('research_reviews', 1);
        $this->assertSame([], $review->pending());
        $this->get("/opportunities/$signal")->assertSee('Prior 24h median 4 across 1 observed hours');
        $this->assertDatabaseHas('signals', ['id' => $signal, 'status' => 'Under validation']);
        $this->travel(2)->hours();
        $this->expectException(InvalidArgumentException::class);
        $review->record($input);
    }
}
