<?php

namespace Tests\Feature;

use App\Economy\ExchangeDigest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExchangeDigestTest extends TestCase
{
    use RefreshDatabase;

    public function test_hourly_volume_ratio_and_repeated_import(): void
    {
        $fixture = ['next_change_id' => 7200, 'markets' => [['league' => 'Example', 'market_pair' => ['a', 'b'], 'volume_traded' => ['a' => 10, 'b' => 50]]]];
        $fixture['markets'][] = ['league' => 'Example', 'market_pair' => ['c', 'b'], 'volume_traded' => ['c' => 0, 'b' => 0]];
        $adapter = new ExchangeDigest;
        $this->assertSame(1, $adapter->store($fixture, 3600, 'Example', 'b'));
        $this->assertSame(0, $adapter->store($fixture, 3600, 'Example', 'b'));
        $this->assertDatabaseHas('quotes', ['item' => 'a', 'price' => 5, 'volume' => 10, 'denomination' => 'b']);
    }
}
