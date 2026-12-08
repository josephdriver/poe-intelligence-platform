<?php

namespace Tests\Feature;

use App\Economy\Poe1LeagueCapture;
use App\Economy\PoeVaultGuideFinder;
use App\Economy\Poe1PlaySession;
use App\Economy\TelegramDesk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class Poe1PlaySessionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('UTC')->parse('2026-12-08T10:15:00Z'));
    }

    private function say(string $text): string
    {
        return app(TelegramDesk::class)->command($text);
    }

    public function test_first_character_can_choose_refine_report_inspect_and_revisit(): void
    {
        $this->assertStringContainsString('Cyclone Slayer', $this->say('Help me choose a build in PoE 1'));
        $this->assertStringContainsString('RF Chieftain', $this->say('I prefer fewer buttons'));
        $this->assertStringContainsString('Early maps', $this->say('Pick RF Chieftain'));
        $this->assertStringContainsString('Saved RF Chieftain for Delta', $this->say('My character is Delta'));
        $this->assertStringContainsString('sustain', $this->say('Act 4, level 38, still using my levelling skill'));
        $this->assertStringContainsString('Act 4 · Level 38 (reported) · using my levelling skill', $this->say('what’s next?'));
        $this->assertStringContainsString('BaseType == "Ruby Ring"', $this->say('show my loot filter'));
        $ring = "Item Class: Rings\nRarity: Rare\nTest Loop\nRuby Ring\n--------\n+24% to Fire Resistance (implicit)\n+15 to maximum Life";
        $this->assertStringContainsString('+24% to Fire Resistance', $this->say($ring));
        $this->assertStringContainsString('Saved Ruby Ring for later', $this->say('keeping for later'));
        $this->assertStringContainsString('Inspect a Ruby Ring', $this->say('what’s next?'));
        $this->assertStringContainsString('Recorded Ruby Ring as equipped', $this->say('equipped it'));
        $this->assertStringContainsString('Remove the old ring block', $this->say('my filter'));
        $this->assertStringContainsString('Start with life and capped', $this->say('starting maps'));
        $this->say('Use Cyclone Slayer for Other in PoE 1');
        $this->assertStringContainsString('Which act', $this->say('what’s next?'));
        $this->say('Switch to character Delta');
        $this->assertStringContainsString('Early maps', $this->say('what’s next?'));
        $this->say('Starter builds for PoE 2');
        $this->assertStringNotContainsString('Delta', $this->say('what’s next?'));
    }

    public function test_lookup_needs_consent_and_returns_an_operator_review(): void
    {
        $this->say('Starter builds for PoE 1');
        $this->assertStringContainsString('Shall I look further', $this->say('I want totems'));
        $this->say('any update');
        $this->assertDatabaseHas('companion_play_sessions', ['lookup_approved' => false]);
        Http::preventStrayRequests();
        Http::fake([PoeVaultGuideFinder::INDEX => Http::response('', 503)]);
        $this->say('look further');
        $this->artisan('companion:poe1-guide-review', ['--reply' => 'No checked current guide for that request.'])->assertSuccessful();
        $this->assertStringContainsString('No checked current guide', $this->say('any update'));
    }

    public function test_minion_lookup_checks_current_publisher_after_consent_and_is_selectable(): void
    {
        $url = config('build_companion.poe1.guides.Poison SRS Necromancer.source');
        Http::preventStrayRequests();
        Http::fake([PoeVaultGuideFinder::INDEX => Http::response('<table><tr><th><a href="'.$url.'">Poison Summon Raging Spirits Necromancer (PoE Covens of Umbra 3.30)</a></th></tr></table>'), $url => Http::sequence()
            ->push('<h1>Poison Summon Raging Spirits Necromancer (PoE Covens of Umbra 3.29)</h1>')
            ->push('<h1>Poison Summon Raging Spirits Necromancer (PoE Covens of Umbra 3.30)</h1>')]);
        $this->assertStringNotContainsString('Poison SRS', $this->say('Starter builds for PoE 1'));
        $this->assertStringContainsString('Shall I look further', $this->say('Neither sounds fun and I’d rather play minions'));
        $this->say('any update');
        Http::assertNothingSent();
        $this->assertStringContainsString('couldn’t verify', $this->say('yes please'));
        $this->assertStringContainsString($url, $this->say('look further'));
        $this->assertStringContainsString('short-lived spirits', $this->say('any update'));
        Http::assertSentCount(4);
        $this->assertStringContainsString('Early maps', $this->say('let’s try that one'));
        $this->assertStringContainsString('Saved Poison SRS Necromancer', $this->say('My character is SpiritPilot'));
    }

    public function test_request_discovers_a_new_guide_from_page_two_and_can_resume_the_character(): void
    {
        $index = PoeVaultGuideFinder::INDEX;
        $url = 'https://www.poe-vault.com/guides/fixture-frost-totem';
        $title = 'Fixture Frost Totem Guide (PoE Covens of Umbra 3.30)';
        Http::preventStrayRequests();
        Http::fake([
            $index => Http::response('<a rel="next" href="'.$index.'?page=2">Next</a>'),
            $index.'?page=2' => Http::response('<table><tr><th><a href="'.$url.'">'.$title.'</a><ul><li><a>Low Budget</a></li></ul></th></tr></table>'),
            $url => Http::response('<h1>'.$title.'</h1><h3>Acts 3 &#8211; 5</h3><p>Use Frost Totem Support.</p><h3>Act 9</h3><p>Use Other Support.</p>'),
        ]);
        $this->assertStringContainsString('Shall I look further', $this->say('In PoE 1 I feel like playing cheap frost totems'));
        Http::assertNothingSent();
        $result = $this->say('yes please');
        $this->assertStringContainsString($url, $result);
        $this->assertStringContainsString('Low Budget', $result);
        $this->assertStringContainsString('Fixture Frost Totem', $this->say('let’s try that one'));
        $this->assertStringContainsString('Saved Fixture Frost Totem', $this->say('My character is WinterPilot'));
        $this->assertStringContainsString('Act 4', $this->say('Act 4, level 38'));
        $gems = $this->say('Which gems should I use?');
        $this->assertStringContainsString('Frost Totem Support', $gems);
        $this->assertStringNotContainsString('Other Support', $gems);
        $this->assertStringContainsString('haven’t checked an exact', $this->say('my filter'));
        Http::assertSentCount(3);
    }

    public function test_confirmed_gem_and_quest_allow_the_skill_transition(): void
    {
        $guide = new \App\Economy\GuideMilestones;
        $p = (object) ['game' => 'poe1', 'league' => 'Covens', 'character_key' => 'test', 'build' => 'Test',
            'act' => 4, 'early_maps' => false, 'active_skill' => 'levelling skill'];
        $stages = [['first' => 3, 'last' => 10, 'lines' => ['Once you reach the Library in Act 3, meet Siosa. Complete his quest.',
            'You can switch once Explosive Arrow reaches level 2']]];
        $this->assertStringContainsString('Library quest?', $guide->transition($p, $stages));
        $guide->report($p, 'I finished the Library quest');
        $this->assertStringContainsString('gem level 2', $guide->transition($p, $stages));
        $guide->report($p, 'My Explosive Arrow gem is level 2');
        $this->assertStringContainsString('both prerequisites', $guide->transition($p, $stages));
    }

    public function test_review_accept_and_restore_a_shared_build_target(): void
    {
        $this->say('Use RF Chieftain for Alpha in PoE 1');
        $this->say('Use RF Chieftain for Beta in PoE 1');
        $this->assertStringContainsString('Alpha, Beta', $this->say('what changed in my filter?'));
        $this->assertStringContainsString('BaseType == "Ruby Ring"', $this->say('give me the updated filter'));
        $this->say('give me the updated filter');
        $this->assertDatabaseCount('companion_filter_versions', 1);
        DB::table('companion_character_builds')->where('character_key', 'alpha')->update(['target_status' => 'equipped']);
        $this->assertStringContainsString('watched for Beta', $this->say('accept my filter'));
        $this->assertStringContainsString('Alpha, Beta', $this->say('roll back my filter'));
    }

    public function test_optional_capture_is_scoped_and_fresh_manual_updates_win(): void
    {
        $this->say('Use RF Chieftain for Delta in PoE 1');
        $session = app(Poe1PlaySession::class);
        $snapshot = ['game' => 'poe1', 'name' => 'Delta', 'level' => 40, 'league' => 'Covens', 'retrieved_at' => now()->toIso8601String()];
        $this->assertFalse($session->saveCapturedLevel(['league' => 'Standard'] + $snapshot));
        $this->assertFalse($session->saveCapturedLevel(['game' => 'poe2'] + $snapshot));
        $this->assertTrue($session->saveCapturedLevel($snapshot));
        $this->assertStringContainsString('40 (GGG snapshot', $this->say('what’s next?'));
        $this->travel(25)->hours();
        $this->assertStringNotContainsString('40 (GGG snapshot', $this->say('what’s next?'));
        $this->say('Act 5, level 42');
        $this->assertStringContainsString('42 (reported)', $this->say('what’s next?'));
    }

    public function test_public_capture_revalidates_without_mixing_market_history(): void
    {
        Http::preventStrayRequests();
        Http::fake([Poe1LeagueCapture::SOURCE => Http::sequence()
            ->push([['id' => 'Example', 'name' => 'Example']], 200, ['ETag' => '"abc"'])
            ->push(null, 304)->push(['bad' => true])]);
        $this->artisan('companion:poe1-leagues')->assertSuccessful();
        $this->artisan('companion:poe1-leagues')->assertSuccessful();
        $this->assertStringContainsString('Example', $this->say('which PoE 1 leagues are active?'));
        Http::assertSentCount(1);
        $this->travel(6)->minutes();
        $this->artisan('companion:poe1-leagues')->assertSuccessful();
        Http::assertSent(fn ($request) => $request->hasHeader('If-None-Match', '"abc"'));
        $this->travel(6)->minutes();
        $this->artisan('companion:poe1-leagues')->assertFailed();
        $this->assertSame('[{"id":"Example","name":"Example"}]', DB::table('companion_league_captures')->value('leagues'));
        $this->assertDatabaseCount('quotes', 0);
    }
}
