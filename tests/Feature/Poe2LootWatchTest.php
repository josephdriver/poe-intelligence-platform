<?php

namespace Tests\Feature;

use App\Economy\Poe2LootWatch;
use InvalidArgumentException;
use Tests\TestCase;

final class Poe2LootWatchTest extends TestCase
{
    public function test_standalone_preview_matches_the_download_and_never_hides_drops(): void
    {
        $filter = (new Poe2LootWatch)->filter();

        $this->assertSame(file_get_contents(base_path('docs/deployment/filters/poe2-loot-watch-preview.filter')), $filter);
        $this->assertStringContainsString('BaseType == "Divine Orb" "Mirror of Kalandra"', $filter);
        $this->assertStringContainsString("Rarity Rare\n    Identified False\n    UnidentifiedItemTier >= 4", $filter);
        $this->assertStringEndsWith("\nShow\n", $filter);
        $this->assertDoesNotMatchRegularExpression('/^\s*(Hide|Minimal)\b/m', $filter);
        $this->assertSame(3, preg_match_all('/^Show$/m', $filter));
    }

    public function test_prepend_has_no_catch_all_and_names_unique_bases_as_proxies(): void
    {
        $filter = (new Poe2LootWatch)->filter(['Silk Robe', 'Silk Robe'], 5, true);

        $this->assertStringContainsString("Rarity Unique\n    BaseType == \"Silk Robe\"\n", $filter);
        $this->assertSame(1, substr_count($filter, '"Silk Robe"'));
        $this->assertStringContainsString('exact unique is not known', $filter);
        $this->assertStringContainsString('UnidentifiedItemTier >= 5', $filter);
        $this->assertStringEndsWith("filter below this line.\n", $filter);
        $this->assertDoesNotMatchRegularExpression('/^Show(?:\n\s*\n|\n\z)/m', $filter);
    }

    public function test_invalid_syntax_in_a_watched_base_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new Poe2LootWatch)->filter(["Silk Robe\"\nHide\n#"]);
    }

    public function test_console_rejects_invalid_rare_tier(): void
    {
        $this->artisan('companion:loot-filter', ['--rare-tier' => '03'])
            ->expectsOutputToContain('Use --rare-tier=4 or --rare-tier=5.')
            ->assertExitCode(1);
    }
}
