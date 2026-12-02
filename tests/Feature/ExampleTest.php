<?php
namespace Tests\Feature;
use App\Economy\DemoReplay;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ExampleTest extends TestCase {
    use RefreshDatabase;
    public function test_replay_decisions_and_evaluations(): void {
        $this->seed();
        $this->assertDatabaseCount('quotes',772);
        $id=DB::table('signals')->where('status','Available')->value('id');
        $this->post("/signals/$id/queue")->assertRedirect();
        $this->post("/signals/$id/queue")->assertStatus(409);
        $this->seed();
        $this->assertDatabaseHas('signals',['id'=>$id,'status'=>'Queued']);
        $this->assertDatabaseMissing('evaluations',['signal_id'=>$id]);
        $this->assertGreaterThan(0,DB::table('evaluations')->count());
        $this->withoutVite()->get('/')->assertOk();
    }
}
