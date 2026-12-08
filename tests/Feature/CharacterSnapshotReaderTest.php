<?php

namespace Tests\Feature;

use App\Economy\CharacterSnapshotReader;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

final class CharacterSnapshotReaderTest extends TestCase
{
    public function test_poe1_counts_a_controlled_stack_change_and_preserves_freshness_uncertainty(): void
    {
        Http::preventStrayRequests();
        $fixtures = Http::sequence()
            ->push($this->character(['inventory' => [['id' => 'stack', 'stackSize' => 2]]]))
            ->push($this->character(['inventory' => [['id' => 'stack', 'stackSize' => 5], ['id' => 'keeper']]]))
            ->push($this->character());
        Http::fake(['https://api.pathofexile.com/character/Delta' => $fixtures]);
        $reader = new CharacterSnapshotReader;
        $read = fn () => $reader->snapshot('poe1', 'Sample League', 'Delta', 'fake-character-token', 'Fixture/1.0');
        $before = $read();
        $this->travel(10)->seconds();
        $after = $read();
        $this->assertSame(['added_units' => 4, 'removed_units' => 0], $reader->bagDelta($before, $after));
        $this->assertSame(['added_units' => 0, 'removed_units' => 4], $reader->bagDelta($after, $before));
        $this->assertNotSame($before['retrieved_at'], $after['retrieved_at']);
        $this->assertNull($after['provider_observed_at']);
        $this->assertSame('unavailable', ($missing = $read())['bag_status']);
        $this->assertNull($reader->bagDelta($after, $missing));
        $this->assertNull($reader->bagDelta($after, array_replace($after, ['character_id' => 'other'])));
        Http::assertSent(fn (Request $request) => $request->method() === 'GET' && $request->hasHeader('Authorization', 'Bearer fake-character-token'));
    }

    public function test_poe2_bag_is_not_exposed_even_when_fixture_includes_it(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://api.pathofexile.com/character/poe2/Delta' => Http::response($this->character([
            'equipment' => [['id' => 'ring']],
            'skills' => [['id' => 'gem']],
            'inventory' => [['id' => 'ignored-bag']],
        ]))]);
        $reader = new CharacterSnapshotReader;
        $snapshot = $reader->snapshot('poe2', 'Sample League', 'Delta', 'fake-token', 'Fixture/1.0');
        $this->assertSame([['id' => 'ring']], $snapshot['equipment']);
        $this->assertSame([['id' => 'gem']], $snapshot['skills']);
        $this->assertSame('not_exposed', $snapshot['bag_status']);
        $this->assertNull($snapshot['bag']);
        $this->assertNull($reader->bagDelta($snapshot, $snapshot));
    }

    public function test_mismatched_league_is_rejected_and_rate_limit_does_not_retry(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://api.pathofexile.com/character/Delta' => Http::sequence()
            ->push($this->character())
            ->push([], 429, ['Retry-After' => '60'])]);
        $reader = new CharacterSnapshotReader;
        foreach (['Wrong League' => 'did not match', 'Sample League' => '60 seconds'] as $league => $expected) {
            try {
                $reader->snapshot('poe1', $league, 'Delta', 'fake-token', 'Fixture/1.0');
                $this->fail('Expected the read to stop.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString($expected, $exception->getMessage());
                $this->assertStringNotContainsString('fake-token', $exception->getMessage());
            }
        }
        Http::assertSentCount(2);
    }

    public function test_cli_refuses_non_interactive_credentials(): void
    {
        Http::preventStrayRequests();
        $this->artisan('companion:character-probe', ['game' => 'poe1', 'league' => 'Sample League', 'character' => 'Delta', '--no-interaction' => true])
            ->expectsOutputToContain('do not pass a token')
            ->assertExitCode(1);
        Http::assertNothingSent();
    }

    private function character(array $fields = []): array
    {
        return ['character' => $fields + ['id' => 'char-id', 'name' => 'Delta', 'league' => 'Sample League', 'level' => 7]];
    }
}
