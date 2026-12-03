<?php

namespace Tests\Feature;

use App\Economy\BuildResearch;
use App\Economy\GuideFeeds;
use App\Economy\SessionBrief;
use App\Economy\TelegramAlerts;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class BuildWatchTest extends TestCase
{
    use RefreshDatabase;

    private function quote($time, float $price): int
    {
        return DB::table('quotes')->insertGetId(['league' => 'Test', 'item' => 'Example Ring', 'denomination' => 'divine', 'source' => 'ninja-unique', 'category' => 'UniqueAccessories', 'price' => $price, 'listing_count' => 8, 'observed_at' => $time]);
    }

    public function test_guides_need_breadth_stable_price_and_budget_and_freeze_evidence(): void
    {
        config(['market.league' => 'Test']);
        $this->travelTo(CarbonImmutable::parse('2026-12-01 18:15:00 UTC'));
        $this->quote(now()->subDay(), 1);
        $q = $this->quote(now(), 1);
        $svc = app(BuildResearch::class);
        $g = ['quote_id' => $q, 'url' => 'https://maxroll.gg/poe2/build-guides/example', 'build' => 'Example', 'creator' => 'Author A', 'evidence' => 'This build requires Example Ring.', 'published_at' => now()->subDay()->toIso8601String(), 'role' => 'required'];
        $svc->record($g);
        $svc->record($g);
        $this->assertFalse($svc->candidates('Test')[0]['eligible']);
        $g['url'] = 'https://www.icy-veins.com/poe2/example';
        $svc->record($g);
        $this->assertFalse($svc->candidates('Test')[0]['eligible']);
        $g['creator'] = 'Author B';
        $g['role'] = 'optional';
        $svc->record($g);
        $this->assertFalse($svc->candidates('Test')[0]['eligible']);
        $g['role'] = 'required';
        $svc->record($g);
        $this->assertTrue($svc->candidates('Test')[0]['eligible']);
        $svc->evaluate('Test');
        $svc->evaluate('Test');
        $this->assertDatabaseCount('build_predictions', 1);
        $prefs = (object) ['league' => 'Test', 'timezone' => 'Europe/Paris', 'hour' => 19, 'days' => '2,4,6', 'entry_cap' => 0.5, 'denomination' => 'divine'];
        $brief = app(SessionBrief::class);
        $this->assertTrue($brief->due($prefs, now()->toImmutable()));
        $this->assertFalse($brief->due($prefs, now()->addDay()->toImmutable()));
        $this->assertSame([], $brief->lines($prefs));
        $prefs->entry_cap = 1;
        $this->assertCount(1, $brief->lines($prefs));
        $this->get('/build-watch')->assertOk()->assertSee('Review before entry');
        $this->travel(24)->hours();
        $this->quote(now(), 1.5);
        $svc->evaluate('Test');
        $this->assertFalse($svc->candidates('Test')[0]['eligible']);
        $this->assertDatabaseHas('build_predictions', ['movement_24h' => 50]);
        DB::table('stash_lots')->insert(['quote_id' => $q, 'quantity' => 1, 'remaining' => 1, 'acquired_on' => now()->toDateString()]);
        $this->assertStringContainsString('owned holding', $brief->lines($prefs)[0]);
        $this->travel(48)->hours();
        $this->quote(now(), 0.8);
        $svc->evaluate('Test');
        $this->assertDatabaseHas('build_predictions', ['movement_24h' => 50, 'movement_72h' => -20]);
    }

    public function test_opt_in_feed_matches_only_named_current_season_required_items(): void
    {
        config(['market.league' => 'Test', 'market.guide_builds' => ['Example Archer']]);
        $this->quote(now(), 2);
        $date = now()->subHour()->toRfc2822String();
        $xml = "<rss><channel><item><title>Test league Example Archer</title><author>Alice</author><link>https://maxroll.gg/poe2/build-guides/archer</link><pubDate>$date</pubDate><description>This build requires Example Ring.</description></item></channel></rss>";
        Http::fake(['https://maxroll.gg/example-feed' => Http::sequence()->push($xml)->push(str_replace('This build requires Example Ring.', 'Optional upgrade.', $xml))]);
        $feeds = app(GuideFeeds::class);
        $this->assertSame(1, $feeds->poll('https://maxroll.gg/example-feed'));
        $this->assertSame(0, $feeds->poll('https://maxroll.gg/example-feed'));
        $this->assertDatabaseHas('guide_dependencies', ['build' => 'example archer', 'creator' => 'alice']);
        Http::assertSentCount(1);
        $this->get('/build-watch')->assertOk()->assertSee('archer');
        $this->travel(7)->hours();
        $this->assertSame(0, $feeds->poll('https://maxroll.gg/example-feed'));
        $this->assertDatabaseCount('guide_dependencies', 0);
    }

    public function test_session_transport_suppresses_repeat_and_sends_only_requested_preview_data(): void
    {
        config(['market.telegram_token' => 'test', 'market.telegram_chat' => '1']);
        Http::fake(['*' => Http::response(['ok' => true])]);
        $transport = app(TelegramAlerts::class);
        $this->assertSame('sent', $transport->session('Test', '2026-12-01', ['Example research lead']));
        $this->assertSame('suppressed', $transport->session('Test', '2026-12-01', ['Example research lead']));
        Http::assertSentCount(1);
    }
}
