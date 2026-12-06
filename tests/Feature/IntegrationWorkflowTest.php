<?php

namespace Tests\Feature;

use App\Economy\BuildResearch;
use App\Economy\CatalystAnalysis;
use App\Economy\GuideRoles;
use App\Economy\TelegramAlerts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class IntegrationWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function quote(string $name): int
    {
        config(['market.league' => 'Test']);
        return DB::table('quotes')->insertGetId(['league' => 'Test', 'item' => $name, 'denomination' => 'divine',
            'source' => 'ninja-unique', 'category' => 'UniqueAccessories', 'price' => 2, 'observed_at' => now()]);
    }

    public function test_role_labels_require_one_exact_assertion(): void
    {
        foreach (['This build requires Gold Ring.' => 'required', 'Gold Ring is optional.' => 'optional',
            'Gold Ring has been replaced.' => 'replaced', 'I advise against Gold Ring.' => 'advised against',
            'Avoid Greater Gold Ring.' => null, 'Maybe Gold Ring is optional.' => null, 'Gold Ring is optional?' => null,
            'Gold Ring is optional. This build requires Gold Ring.' => null] as $example => $expected) {
            $this->assertSame($expected, GuideRoles::match($example, 'Gold Ring')['role'] ?? null, $example);
        }
    }

    public function test_owner_receives_one_notice_and_one_play_night_repeat_after_quiet_hours(): void
    {
        $this->travelTo(now('UTC')->setTime(23, 30));
        $id = $this->quote('Gold Ring');
        DB::table('stash_lots')->insert(['quote_id' => $id, 'quantity' => 1, 'remaining' => 1, 'acquired_on' => now()->toDateString()]);
        $input = ['quote_id' => $id, 'creator' => 'Alice', 'build' => 'Archer', 'published_at' => now()->subDay(),
            'url' => 'https://maxroll.gg/poe2/build-guides/archer', 'evidence' => 'This build requires Gold Ring.', 'role' => 'required'];
        $research = app(BuildResearch::class);
        $research->record($input, true);
        $this->assertDatabaseCount('guide_changes', 0);
        $input['published_at'] = now();
        $input['evidence'] = 'Gold Ring is optional.';
        $input['role'] = 'optional';
        $research->record($input, true);
        $research->record($input, true);
        $this->assertDatabaseCount('guide_changes', 1);
        config(['market.telegram_token' => 'test', 'market.telegram_chat' => '10', 'market.quiet_start' => 22, 'market.quiet_end' => 7]);
        Http::fake(['*' => Http::response(['ok' => true])]);
        $transport = app(TelegramAlerts::class);
        $this->assertSame(['quiet hours'], $transport->guideChanges('Test'));
        Http::assertNothingSent();
        $this->travel(8)->hours();
        $this->assertSame(['sent'], $transport->guideChanges('Test'));
        DB::table('session_briefs')->insert(['league' => 'Test', 'days' => now()->dayOfWeekIso, 'hour' => 7, 'timezone' => 'UTC', 'entry_cap' => 0, 'denomination' => 'divine']);
        $this->artisan('alerts:session')->assertSuccessful();
        $this->artisan('alerts:session')->assertSuccessful();
        $this->assertSame([], $transport->guideChanges('Test'));
        Http::assertSentCount(2);
        $this->assertDatabaseHas('guide_changes', ['brief' => 'sent', 'immediate' => 'sent']);
    }

    public function test_transcript_is_attached_to_one_video_and_permission_controls_remote_calls(): void
    {
        $this->quote('Gold Ring');
        $url = 'https://www.youtube.com/watch?v=video123456';
        $id = DB::table('source_content')->insertGetId(['title' => 'Archer', 'url' => $url, 'creator' => 'youtube:channel', 'body' => 'First build',
            'fingerprint' => hash('sha256', $url), 'published_at' => now(), 'discovered_at' => now()]);
        $this->enableModel();
        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => json_encode(['mentions' => [
            ['item' => 'Gold Ring', 'excerpt' => 'Gold Ring is optional.', 'role' => 'optional']]])]]]])]);
        $this->get('/build-watch')->assertSee('Spoken claims unknown');
        $path = "/build-watch/videos/$id/transcript";
        $data = ['body' => 'Gold Ring is optional.', 'permission' => 'creator-supplied'];
        $this->post($path, ['body' => $data['body']])->assertSessionHasErrors('permission');
        $this->post($path, $data)->assertRedirect();
        Http::assertNothingSent();
        $this->post($path, $data + ['remote_allowed' => 1])->assertRedirect();
        $this->post($path, $data + ['remote_allowed' => 1])->assertRedirect();
        $this->assertDatabaseCount('source_passages', 1);
        $this->assertDatabaseHas('source_passages', ['content_id' => $id, 'role' => 'optional', 'extractor' => 'AI-assisted extraction']);
        $this->get('/build-watch')->assertSee($url)->assertSee('Gold Ring is optional.');
        Http::assertSentCount(1);
    }

    public function test_realistic_feed_revision_matches_the_queue_and_retraction_alone_is_silent(): void
    {
        $id = $this->quote('Gold Ring');
        config(['market.guide_builds' => ['Archer']]);
        DB::table('signals')->insert(['quote_id' => $id, 'strategy' => 'Discount', 'version' => '1', 'target' => 4,
            'review_at' => now()->addDays(3), 'status' => 'Queued', 'origin' => 'observed']);
        $author = 'Alice';
        $xml = fn ($date, $text) => "<feed xmlns='http://www.w3.org/2005/Atom'><entry><title>Test Archer</title><author><name>$author</name></author><link href='https://maxroll.gg/poe2/build-guides/archer'/><updated>$date</updated><summary>$text</summary></entry></feed>";
        $initial = now()->toAtomString();
        $changed = now()->addHours(6)->toAtomString();
        $url = 'https://maxroll.gg/permitted-feed';
        Http::fake([$url => Http::sequence()->push($xml($initial, 'This build requires Gold Ring.'))
            ->push($xml($changed, 'I advise against Gold Ring.'))->push($xml($changed, 'I advise against Gold Ring.'))
            ->push($xml($changed, 'Uncertain.'))]);
        $feed = app(\App\Economy\GuideFeeds::class);
        $this->assertSame(1, $feed->poll($url));
        for ($poll = 0; $poll < 3; $poll++) {
            $this->travel(7)->hours();
            $this->assertSame(0, $feed->poll($url));
        }
        $this->assertDatabaseCount('guide_dependencies', 0);
        $this->assertDatabaseCount('guide_changes', 1);
        $this->assertDatabaseHas('guide_changes', ['creator' => 'alice', 'role' => 'advised against', 'item' => 'Gold Ring']);
    }

    private function enableModel(): void
    {
        config(['market.ai_remote' => true, 'market.ai_model' => 'model', 'market.ai_key' => 'test',
            'market.ai_endpoint' => 'https://example.test/api', 'market.ai_input_rate' => 1, 'market.ai_output_rate' => 2, 'market.ai_daily_usd' => 0.002]);
    }

    public function test_an_inflight_job_reserves_the_last_budget_and_timeout_keeps_the_charge(): void
    {
        $this->enableModel();
        $analysis = app(CatalystAnalysis::class);
        $nested = null;
        Http::fake(function () use ($analysis, &$nested) {
            $result = $analysis->extractEvidence('Avoid Gold Ring.', ['Gold Ring']);
            $nested = $result['extractor'];
            throw new \Illuminate\Http\Client\ConnectionException('timeout');
        });
        $analysis->extract('Gold Ring is required.', ['Gold Ring']);
        $analysis->extract('Gold Ring is required.', ['Gold Ring']);
        $this->assertSame('Item-name match', $nested);
        $this->assertDatabaseCount('ai_extractions', 1);
        $this->assertDatabaseHas('ai_extractions', ['status' => 'failed']);
        $this->assertGreaterThan(0, DB::table('ai_days')->value('allocated_microusd'));
    }

    public function test_model_cannot_invent_an_item_role(): void
    {
        $this->enableModel();
        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => json_encode(['mentions' => [
            ['item' => 'Gold Ring', 'excerpt' => 'Gold Ring', 'role' => 'required']]])]]]])]);
        $result = app(CatalystAnalysis::class)->extractEvidence('Maybe consider Gold Ring.', ['Gold Ring'], true, true);
        $this->assertSame('Item-name match', $result['extractor']);
        $this->assertDatabaseHas('ai_extractions', ['status' => 'failed']);
    }
}
