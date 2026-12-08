<?php

namespace Tests\Feature;

use App\Economy\TelegramDesk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class TownCompanionTest extends TestCase
{
    use RefreshDatabase;

    public function test_exact_holding_and_same_observation_are_required_for_an_essence_recipe(): void
    {
        $desk = app(TelegramDesk::class);
        $desk->command('/pob use poe1 | Covens | Pilot');
        $desk->command('I have 3 Shrieking Essence of Doubt');
        $this->assertStringContainsString('No matching market observation', $desk->command('price-check my Shrieking Essence of Doubt'));
        Http::fake(['poe.ninja/*' => Http::response(['core' => ['primary' => 'chaos'],
            'items' => [['id' => 'a','name' => 'Shrieking Essence of Doubt'], ['id' => 'b','name' => 'Deafening Essence of Doubt']],
            'lines' => [['id' => 'a','primaryValue' => 2,'volumePrimaryValue' => 100], ['id' => 'b','primaryValue' => 8,'volumePrimaryValue' => 200]]])]);
        $this->artisan('companion:poe1-market Covens Essence')->assertSuccessful();
        $this->assertStringContainsString('Three inputs cost 6 chaos', $desk->command('should I upgrade my Shrieking Essence of Doubt?'));
        $this->travel(3)->hours();
        $this->assertStringContainsString('Stale or thin', $desk->command('price-check Shrieking Essence of Doubt'));
        $desk->command('/pob use poe2 | Covens | Pilot');
        $this->assertStringContainsString('quantity unknown', $desk->command('price-check Shrieking Essence of Doubt'));
        $desk->command('watch Desolate Crossbow in my filter');
        $this->assertStringContainsString('Desolate Crossbow', $desk->command('preview my filter'));
        $desk->command('accept my filter');
        $this->assertStringContainsString('No changes since', $desk->command('preview my filter'));
        $this->assertDatabaseCount('companion_filter_versions', 1);
        $this->assertSame(0, DB::table('quotes')->count());
    }

    public function test_poe2_filter_uses_repeated_liquid_divine_exchange_observations(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-08 08:00 UTC'));
        config(['market.aliases' => ['mirror' => 'Mirror of Kalandra', 'ref' => 'Divine Orb']]);
        $desk = app(TelegramDesk::class);
        $desk->command('/pob use poe2 | Forbidden Rites | Pilot');
        foreach ([13, 2, 0] as $hours) {
            DB::table('quotes')->insert(['league' => 'Forbidden Rites', 'source' => 'ggg-hourly', 'category' => 'Exchange commodity',
                'denomination' => 'ref', 'item' => 'mirror', 'volume' => 20, 'price' => 100, 'observed_at' => now()->subHours($hours)]);
        }
        $this->assertStringContainsString('Mirror of Kalandra', $desk->command('preview my filter'));
        $this->travel(3)->hours();
        $this->assertStringNotContainsString('Mirror of Kalandra', $desk->command('preview my filter'));
    }
}
