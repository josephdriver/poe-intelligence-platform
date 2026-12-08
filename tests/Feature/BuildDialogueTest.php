<?php

namespace Tests\Feature;

use App\Economy\TelegramDesk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class BuildDialogueTest extends TestCase
{
    use RefreshDatabase;

    public function test_free_form_shortlist_questions_selection_and_progress(): void
    {
        $this->travelTo(now()->parse('2026-12-08T10:00:00Z'));
        $bot = app(TelegramDesk::class);
        $this->assertStringContainsString('Two guide-backed', $bot->command('Fresh start in PoE 1, what should I roll?'));
        $this->assertStringContainsString('Which one', $bot->command("let's try that one"));
        $this->assertStringContainsString('RF Chieftain', $bot->command('Something forgiving that lets me wander through packs with very little clicking'));
        $cost = $bot->command('Which one is cheaper to get running on junk gear?');
        $this->assertStringContainsString('RF Chieftain', $cost);
        $this->assertStringContainsString('Cyclone Slayer', $cost);
        $this->assertStringContainsString('Fire Trap', $bot->command('How does that one do against a boss?'));
        $this->assertStringContainsString('Early maps', $bot->command("Okay, let's try that one"));
        $this->assertStringContainsString('Saved RF Chieftain for AshProbe', $bot->command('Call her AshProbe'));
        $this->assertStringContainsString('Act 3 · Level 29', $bot->command("I'm in act 3 now, lvl 29 and still running Sunder"));
        $reply = $bot->command('What are we aiming for next?');
        $this->assertStringContainsString('using Sunder', $reply);
        $bot->command("I'm almost level 50");
        $this->assertDatabaseHas('companion_character_builds', ['character_name' => 'AshProbe', 'level' => 29]);
        $this->assertStringContainsString('unsure', $bot->command('purple umbrella'));
    }
}
