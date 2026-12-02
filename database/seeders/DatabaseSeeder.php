<?php

namespace Database\Seeders;

use App\Economy\CatalystAnalysis;
use App\Economy\DemoReplay;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        app(DemoReplay::class)->run();
        $time = CarbonImmutable::parse(DemoReplay::END, 'UTC');
        $demo = (object) ['title' => 'Synthetic campaign build note', 'body' => file_get_contents(public_path('demo-build-note.txt')), 'url' => '/demo-build-note.txt', 'published_at' => $time->subHour(), 'discovered_at' => $time];
        app(CatalystAnalysis::class)->process($demo, 'Demo', 'fixture', $time);
        DB::table('intelligence')->insertOrIgnore([
            'league' => 'Demo', 'source' => 'Synthetic build note', 'item' => 'Storm Rune', 'title' => 'Storm Rune appears in a campaign build',
            'evidence' => 'A fictional creator describes an early campaign setup. This is metadata-only evidence. Independently review demand before treating the mention as a catalyst.',
            'published_at' => '2026-01-08 23:00:00',
        ]);
    }
}
