<?php

namespace Tests\Feature;

use App\Economy\Poe1StashReader;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

final class Poe1StashReaderTest extends TestCase
{
    public function test_two_selected_private_tabs_keep_scope_and_missing_coverage(): void
    {
        $base = 'https://api.pathofexile.com/stash/Sample%20League';
        Http::preventStrayRequests();
        Http::fake([
            $base => Http::response(['stashes' => [['id' => 'a', 'name' => 'Alt gear'], ['id' => 'b', 'name' => 'Fresh loot']]]),
            "$base/a" => Http::response(['stash' => ['id' => 'a', 'items' => [['id' => 'one', 'baseType' => 'Goathide Boots']]]]),
            "$base/b" => Http::response(['stash' => ['id' => 'b', 'items' => [['id' => 'two', 'baseType' => 'Goathide Boots']]]]),
        ]);
        $snapshot = (new Poe1StashReader)->snapshot('Sample League', ['a', 'b', 'missing'], 'fixture-token', 'OAuth fixture/1.0');
        $this->assertSame('poe1', $snapshot['game']);
        $this->assertSame('Sample League', $snapshot['league']);
        $this->assertSame('selected_top_level_tabs', $snapshot['coverage']);
        $this->assertSame(['missing'], $snapshot['missing_tab_ids']);
        $this->assertSame(['Alt gear', 'Fresh loot'], array_column($snapshot['tabs'], 'name'));
        $this->assertSame('one', $snapshot['tabs'][0]['items'][0]['id']);
        $this->assertSame('two', $snapshot['tabs'][1]['items'][0]['id']);
        $this->assertNotEmpty($snapshot['tabs'][0]['retrieved_at']);
        Http::assertSentCount(3);
        Http::assertSent(fn (Request $request) => $request->url() === "$base/a" && $request->hasHeader('Authorization', 'Bearer fixture-token'));
    }

    public function test_rate_limit_stops_without_probing_later_tabs(): void
    {
        $base = 'https://api.pathofexile.com/stash/Sample';
        Http::preventStrayRequests();
        Http::fake([
            $base => Http::response(['stashes' => [['id' => 'a'], ['id' => 'b']]]),
            "$base/a" => Http::response([], 429, ['Retry-After' => '60']),
        ]);
        try {
            (new Poe1StashReader)->snapshot('Sample', ['a', 'b'], 'fixture-token', 'OAuth fixture/1.0');
            $this->fail('Expected rate-limit stop.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('Retry-After', $error->getMessage());
        }
        Http::assertSentCount(2);
    }
}
