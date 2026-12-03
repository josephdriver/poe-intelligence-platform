<?php

namespace Tests\Feature;

use App\Economy\CatalystAnalysis;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class SourceAttributionTest extends TestCase
{
    use RefreshDatabase;

    public function test_independent_sources_share_one_candidate_and_each_keeps_its_evidence(): void
    {
        $time = now()->toImmutable()->startOfHour();
        $quote = DB::table('quotes')->insertGetId(['league' => 'Example', 'source' => 'ggg-hourly', 'denomination' => 'Ex', 'item' => 'Storm Rune', 'price' => 2, 'volume' => 120, 'category' => 'Rune', 'observed_at' => $time]);
        DB::table('signals')->insert(['quote_id' => $quote, 'strategy' => 'Discount with turnover', 'version' => '1', 'target' => 3, 'review_at' => $time->addHours(6)]);
        foreach (['Creator A', 'Creator B'] as $index => $creator) {
            if ($index === 1) {
                config(['market.local_model' => 'test-model', 'market.ai_remote' => false]);
                Http::fake(['*' => Http::response(['choices' => [['message' => [
                    'content' => json_encode(['mentions' => [['item' => 'Storm Rune', 'excerpt' => 'needs Storm Rune']]]),
                ]]]])]);
            }
            $url = 'https://example.org/guide/'.$index;
            $id = DB::table('source_content')->insertGetId(['creator' => $creator, 'title' => 'A new campaign build', 'url' => $url, 'fingerprint' => hash('sha256', $url), 'body' => 'The build needs Storm Rune.', 'published_at' => $time, 'discovered_at' => $time]);
            $content = DB::table('source_content')->where('id', $id)->first();
            $this->assertSame($index === 0 ? 1 : 0, app(CatalystAnalysis::class)->process($content, 'Example', 'ggg-hourly', $time));
        }
        $signal = DB::table('signals')->where('strategy', 'Corroborated item mention')->value('id');
        $this->assertDatabaseCount('content_observations', 2);
        $this->get("/opportunities/$signal")->assertSee('Creator A')->assertSee('Creator B')->assertSee('Item-name match')->assertSee('AI-assisted extraction');
        $this->get('/intelligence')->assertOk()->assertSee('Review corroborated candidate');
    }
}
