<?php
namespace Database\Seeders;
use App\Economy\DemoReplay;
use Illuminate\Database\Seeder;
class DatabaseSeeder extends Seeder {
    public function run(): void { app(DemoReplay::class)->run(); }
}
