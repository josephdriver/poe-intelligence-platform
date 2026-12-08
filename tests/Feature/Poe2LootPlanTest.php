<?php

namespace Tests\Feature;

use App\Economy\Poe2LootPlan;
use InvalidArgumentException;
use Tests\TestCase;

final class Poe2LootPlanTest extends TestCase
{
    public function test_build_and_market_cues_and_summary_keep_exact_limits(): void
    {
        $this->travelTo(now()->parse('2026-12-08T08:00:00Z'));
        $plan = (new Poe2LootPlan)->preview($this->manifest());
        $this->assertSame('fixture', $plan['market_origin']);
        $this->assertSame('fresh', $plan['market_status']);
        $this->assertTrue($plan['refresh_needed']);
        $filter = $plan['filter_prefix'];
        $this->assertStringContainsString('SYNTHETIC', $filter);
        $this->assertStringContainsString('Yellow Star', $filter);
        $this->assertStringContainsString('Pink Star', $filter);
        $this->assertStringContainsString('Orange Triangle', $filter);
        $this->assertStringContainsString('Green Diamond', $filter);
        $this->assertStringContainsString('ItemLevel >= 20', $filter);
        $this->assertStringNotContainsString('Silk Robe', $filter);
        $this->assertStringNotContainsString('Exalted Orb', $filter);
        $this->assertStringNotContainsString('DeltaAlt', $filter);
        $this->assertDoesNotMatchRegularExpression('/^\s*(Hide|Minimal)\b/m', $filter);
        $this->assertSame(['delta', 'deltaalt'], array_keys($plan['highlights'][0]['for']));
        $this->assertSame(30, $plan['highlights'][0]['for']['deltaalt']['minimum_item_level']);
    }

    public function test_refresh_is_driven_by_material_changes_not_small_price_or_level_moves(): void
    {
        $this->travelTo(now()->parse('2026-12-08T08:00:00Z'));
        $planner = new Poe2LootPlan;
        $manifest = $this->manifest();
        $previous = $planner->preview($manifest)['snapshot'];
        $manifest['characters'][0]['level'] += 2;
        $manifest['market']['items'][0]['current'] = 12.2;
        $same = $planner->preview($manifest, $previous);
        $this->assertFalse($same['refresh_needed']);
        $this->assertNull($same['refresh_key']);

        $manifest['characters'][0]['level'] = 26;
        $manifest['market']['items'][0]['current'] = 8;
        $change = $planner->preview($manifest, $previous);
        $this->assertContains('A character moved at least five levels since the reviewed filter.', $change['refresh_reasons']);
        $this->assertContains('Changed: Mirror of Kalandra (valuable).', $change['refresh_reasons']);
        $this->assertSame($change['refresh_key'], $planner->preview($manifest, $previous)['refresh_key']);

        $this->travel(6)->hours();
        $stale = $planner->preview($manifest, $previous);
        $this->assertSame('stale', $stale['market_status']);
        $this->assertStringNotContainsString('Mirror of Kalandra', $stale['filter_prefix']);
        $this->assertContains('Removed watch: Mirror of Kalandra.', $stale['refresh_reasons']);
    }

    public function test_cross_league_market_and_injected_filter_line_are_rejected(): void
    {
        $this->travelTo(now()->parse('2026-12-08T08:00:00Z'));
        $manifest = $this->manifest();
        foreach ([
            array_replace($manifest, ['market' => array_replace($manifest['market'], ['league' => 'Other League'])]),
            array_replace($manifest, ['characters' => [['name' => 'Delta', 'build' => 'Sample', 'level' => 23, 'targets' => [['base' => "Long Bow\"\nHide"]]]]]),
        ] as $invalid) {
            try {
                (new Poe2LootPlan)->preview($invalid);
                $this->fail('Expected scope or grammar validation to fail.');
            } catch (InvalidArgumentException $e) {
                $this->assertNotEmpty($e->getMessage());
            }
        }
    }

    public function test_fixture_cannot_be_exported_as_a_filter_by_the_operator_command(): void
    {
        $this->travelTo(now()->parse('2026-12-08T08:00:00Z'));
        $this->artisan('companion:loot-plan', ['manifest' => base_path('tests/fixtures/filters/loot-plan.json'), '--filter-only' => true])
            ->expectsOutputToContain('Synthetic market plans are review-only')
            ->assertExitCode(1);
    }

    private function manifest(): array
    {
        return json_decode(file_get_contents(base_path('tests/fixtures/filters/loot-plan.json')), true, flags: JSON_THROW_ON_ERROR);
    }
}
