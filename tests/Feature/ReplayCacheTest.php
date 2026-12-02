<?php

namespace Tests\Feature;

use App\Economy\ExchangeHistory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class ReplayCacheTest extends TestCase
{
    use RefreshDatabase;

    public function test_rotating_slots_preserve_cursor_identity(): void
    {
        config(['cache.stores.file' => ['driver' => 'array']]);
        Http::fake(function ($request) {
            $cursor = (int) basename($request->url());

            return Http::response(['next_change_id' => $cursor + 3600, 'markets' => []]);
        });
        $history = app(ExchangeHistory::class);
        $start = 1783044000;
        foreach ([$start, $start, $start + 168 * 3600, $start] as $cursor) {
            $history->replay($cursor, 1, 'Example', 'Ex', 'test@example.invalid');
        }
        Http::assertSentCount(3);
    }
}
