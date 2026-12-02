<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class AccountingTest extends TestCase
{
    use RefreshDatabase;

    public function test_reservation_and_single_recorded_round_trip(): void
    {
        $this->seed();
        $id = DB::table('signals')->where('status', 'Available')->value('id');
        $this->post('/preferences', ['level' => 30, 'max_entry' => 0, 'max_committed' => 20])->assertRedirect();
        $this->post("/signals/$id/queue")->assertStatus(422);
        $this->post('/preferences', ['level' => 30, 'max_entry' => 20, 'max_committed' => 20]);
        $this->post("/signals/$id/queue")->assertRedirect();
        $this->post("/record/$id", ['side' => 'buy', 'amount' => 2])->assertRedirect();
        $this->post("/record/$id", ['side' => 'buy', 'amount' => 2])->assertStatus(409);
        $this->post("/record/$id", ['side' => 'sell', 'amount' => 3])->assertRedirect();
        $this->assertDatabaseHas('accounts', ['league' => 'Demo', 'cash' => 61]);
        $this->assertDatabaseCount('trades', 2);
    }
}
