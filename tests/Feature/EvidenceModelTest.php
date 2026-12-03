<?php

namespace Tests\Feature;

use App\Economy\CatalystAnalysis;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class EvidenceModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_fallback_preserves_context_and_distinguishes_item_variants(): void
    {
        $text = 'Avoid Greater Storm Rune. Storm Runestone is unrelated.';
        $analysis = new CatalystAnalysis;
        $names = ['Storm Rune', 'Greater Storm Rune'];
        $this->assertSame([['item' => 'Greater Storm Rune', 'excerpt' => $text]], $analysis->extract($text, $names));
        $both = $analysis->extract($text.' Use Storm Rune instead.', $names);
        $this->assertSame(['Greater Storm Rune', 'Storm Rune'], array_column($both, 'item'));
    }

    public function test_budget_fallback_source_validation_and_charged_cache(): void
    {
        config(['market.ai_remote' => true, 'market.ai_key' => 'fixture', 'market.ai_endpoint' => 'https://example.test/v1/chat/completions', 'market.ai_model' => 'fixture', 'market.ai_input_rate' => 1, 'market.ai_output_rate' => 2, 'market.ai_daily_usd' => 0]);
        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => json_encode(['mentions' => [['item' => 'Storm Rune', 'excerpt' => 'uses Storm Rune']]])]]], 'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 5]])]);
        $analysis = new CatalystAnalysis;
        $analysis->extract('The build uses Storm Rune.', ['Storm Rune']);
        Http::assertNothingSent();
        config(['market.ai_daily_usd' => 0.01]);
        $expected = [['item' => 'Storm Rune', 'excerpt' => 'uses Storm Rune']];
        $this->assertSame($expected, $analysis->extract('The build uses Storm Rune.', ['Storm Rune']));
        $this->assertSame($expected, $analysis->extract('The build uses Storm Rune.', ['Storm Rune']));
        Http::assertSentCount(1);
        $this->assertDatabaseHas('ai_days', ['allocated_microusd' => 20]);
        $this->assertDatabaseHas('ai_extractions', ['input_tokens' => 10, 'output_tokens' => 5, 'status' => 'complete']);
    }
}
