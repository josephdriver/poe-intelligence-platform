<?php

namespace Tests\Feature;

use App\Economy\ExchangePoller;
use App\Economy\NinjaOverview;
use App\Economy\UniqueOverview;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class ProviderCadenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_unique_checks_respect_cache_lifetime_and_identical_bodies(): void
    {
        $body = ['core' => ['primary' => 'divine'], 'lines' => [['itemId' => 'Ring', 'listingCount' => 5, 'primaryValue' => 2]]];
        Http::fake(['*' => Http::sequence()->push($body, 200, ['ETag' => '"a"', 'Cache-Control' => 'public, max-age=2000', 'Age' => '200'])->push($body)->push('', 304)]);
        $provider = app(UniqueOverview::class);
        $this->assertSame(1, $provider->poll('T', 'UniqueAccessories', 'test'));
        $this->travel(16)->minutes();
        $this->assertSame(0, $provider->poll('T', 'UniqueAccessories', 'test'));
        Http::assertSentCount(1);
        $this->travel(15)->minutes();
        $this->assertSame(0, $provider->poll('T', 'UniqueAccessories', 'test'));
        Http::assertSent(fn ($request) => $request->hasHeader('If-None-Match', '"a"'));
        $this->assertDatabaseCount('quotes', 1);
        $this->assertDatabaseHas('provider_runs', ['result' => 'Unchanged']);
    }

    public function test_unique_throttling_also_pauses_currency_checks(): void
    {
        Http::fake(['*' => Http::response('', 429, ['Retry-After' => '7200'])]);
        try {
            app(UniqueOverview::class)->poll('T', 'UniqueWeapons', 'test');
            $this->fail('Expected throttling.');
        } catch (RequestException $error) {
            $this->assertSame(429, $error->response->status());
        }
        $this->travel(90)->minutes();
        $this->assertSame(0, app(NinjaOverview::class)->poll('T', 'Currency', 'test'));
        Http::assertSentCount(1);
    }

    public function test_late_digest_check_realigns_to_next_hour(): void
    {
        $clock = CarbonImmutable::parse('2026-10-02 12:50:00', 'UTC');
        $this->travelTo($clock);
        $end = $clock->startOfHour()->timestamp;
        Http::fake(['*' => Http::sequence()->push(['next_change_id' => $end, 'markets' => []])->push(['next_change_id' => $end + 3600, 'markets' => []])]);
        $p = app(ExchangePoller::class);
        $p->poll('T', 'Ex', 'test');
        $this->travel(14)->minutes();
        $p->poll('T', 'Ex', 'test');
        Http::assertSentCount(1);
        $this->travel(1)->minutes();
        $p->poll('T','Ex','test');
        Http::assertSentCount(2);
    }
}
