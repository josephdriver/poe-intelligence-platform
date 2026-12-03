<?php

namespace Tests\Feature;

use App\Economy\CatalystAnalysis;
use App\Economy\CreatorDiscovery;
use App\Economy\DemoReplay;
use App\Economy\ScoutArchive;
use App\Economy\TelegramAlerts;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class IntelligencePipelineTest extends TestCase
{
    use RefreshDatabase;

    public function test_archive_price_denomination_and_expiry(): void
    {
        $data = ['league' => 'Test', 'source' => 'poe2scout', 'snapshotEpoch' => 3600, 'state' => ['items' => [['id' => 'r', 'category' => 'test']], 'targets' => [['tag' => 'Rune', 'itemId' => 'r', 'priceExaltedByCurrency' => ['cur-exalted-orb' => 2, 'cur-divine-orb' => 3]]]]];
        $archive = new ScoutArchive;
        $this->assertSame(1, $archive->store($data));
        $this->assertSame(0, $archive->store($data));
        $this->assertDatabaseHas('quotes', ['price' => 2, 'denomination' => 'Ex', 'volume' => null]);
        $this->assertDatabaseHas('signals', ['target' => 3, 'status' => 'Expired']);
        $this->get('/observatory')->assertOk()->assertSee('Historical average ratios');
    }

    public function test_api_failure_and_cooldown(): void
    {
        Http::fake(['*' => Http::response([], 429, ['Retry-After' => '7200'])]);
        try {
            (new CreatorDiscovery)->discover('example/repo');
            $this->fail();
        } catch (RequestException $e) {
            $this->assertSame(429, $e->response->status());
        }
        $this->travel(61)->minutes();
        $this->assertSame(0, (new CreatorDiscovery)->discover('example/repo'));
        Http::assertSentCount(1);
    }

    public function test_corroborated_mention_requires_contemporaneous_market(): void
    {
        $this->seed();
        $time = CarbonImmutable::parse(DemoReplay::END);
        $note = (object) ['title' => 'Greater Essence build notes', 'body' => 'Greater Essence appears in this campaign setup.', 'published_at' => $time, 'discovered_at' => $time, 'url' => 'https://example.org/test'];
        $engine = new CatalystAnalysis;
        $this->assertSame(0, $engine->process($note, 'Demo', 'fixture', $time->subHour()));
        $this->assertSame(1, $engine->process($note, 'Demo', 'fixture', $time));
        $this->assertSame(0, $engine->process($note, 'Demo', 'fixture', $time));
        $this->assertDatabaseHas('signal_evidence', ['url' => $note->url]);
        $this->expectException(\UnexpectedValueException::class);
        $engine->validate(['mentions' => [['item' => 'Greater Essence', 'excerpt' => 'Invented Greater Essence quotation']]], ['Greater Essence'], $note->body);
    }

    public function test_owner_access_and_callback_replay(): void
    {
        $this->seed();
        config(['market.owner_hash' => password_hash('secret', PASSWORD_DEFAULT), 'market.telegram_secret' => 'hook', 'market.telegram_chat' => '123']);
        $this->get('/observatory')->assertUnauthorized();
        $this->withBasicAuth('owner', 'secret')->get('/observatory')->assertOk();
        $id = DB::table('signals')->where('status', 'Available')->value('id');
        $event = ['callback_query' => ['id' => 'fixture-event', 'data' => "queue:$id", 'from' => ['id' => 123], 'message' => ['chat' => ['id' => 123, 'type' => 'private']]]];
        $this->postJson('/api/telegram/callback', $event)->assertForbidden();
        $headers = ['X-Telegram-Bot-Api-Secret-Token' => 'hook'];
        $this->postJson('/api/telegram/callback', $event, $headers)->assertOk()->assertJsonPath('method','answerCallbackQuery');
        $this->post("/signals/$id/release")->assertRedirect();
        $this->postJson('/api/telegram/callback', $event, $headers)->assertNoContent();
        $this->assertDatabaseHas('signals', ['id' => $id, 'status' => 'Available']);
        $event['callback_query']['from']['id'] = 321;
        $this->postJson('/api/telegram/callback', $event, $headers)->assertForbidden();
        $this->assertSame('preview',(new TelegramAlerts)->send(['id' => $id]));
    }
}
