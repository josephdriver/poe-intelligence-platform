<?php

namespace Database\Seeders;

use App\Economy\DemoReplay;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        app(DemoReplay::class)->run();
        DB::table('intelligence')->insertOrIgnore([
            'league' => 'Demo', 'source' => 'Synthetic build note', 'item' => 'Storm Rune', 'title' => 'Storm Rune appears in a campaign build',
            'evidence' => 'A fictional creator describes an early campaign setup. This is metadata-only evidence. Independently review demand before treating the mention as a catalyst.',
            'published_at' => '2026-01-08 23:00:00',
        ]);
    }
}
