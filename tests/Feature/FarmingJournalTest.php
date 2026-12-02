<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class FarmingJournalTest extends TestCase
{
    use RefreshDatabase;

    public function test_recommendations_include_losses_and_scope_access_and_playtime(): void
    {
        DB::table('quotes')->insert(['item' => 'I', 'category' => 'currency', 'league' => 'L', 'source' => 'ggg-hourly', 'observed_at' => now(), 'denomination' => 'Ex', 'price' => 1]);
        $profile = ['league' => 'L', 'denomination' => 'Ex', 'build' => 'Monk', 'level' => 31, 'play_minutes' => 20, 'accessible_content' => 'Trial'];
        $this->post('/farming/profile', $profile)->assertRedirect();
        $id = DB::table('play_profiles')->value('id');
        foreach ([[5, 6, 1], [5, 0, 1], [20, 2, 1]] as [$minutes,$receipts,$cost]) {
            $run = ['receipt' => (string) Str::uuid(), 'content' => 'Trial'] + compact('minutes', 'receipts', 'cost');
            $this->post("/farming/runs/$id", $run)->assertRedirect();
            $this->post("/farming/runs/$id", $run)->assertRedirect();
        }
        $this->assertDatabaseCount('farm_runs', 3);
        $this->get('/farming')->assertSee('10.00 Ex per hour');
        $this->post('/farming/profile', array_merge($profile, ['play_minutes' => 7]));
        $this->get('/farming')->assertSee('Insufficient matching runs');
    }
}
