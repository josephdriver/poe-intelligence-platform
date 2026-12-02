<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $t) {
            $t->id();
            $t->string('league')->unique();
            $t->decimal('cash', 16, 4);
            $t->decimal('max_entry', 16, 4);
            $t->decimal('max_committed', 16, 4);
            $t->unsignedInteger('level');
        });
        DB::table('accounts')->insert(['league' => 'Demo', 'cash' => 60, 'max_entry' => 20, 'max_committed' => 30, 'level' => 35]);
        Schema::create('trades', function (Blueprint $t) {
            $t->id();
            $t->foreignId('signal_id')->constrained('signals');
            $t->string('side');
            $t->decimal('amount', 16, 4);
            $t->timestamp('recorded_at');
            $t->unique(['signal_id', 'side']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trades');
        Schema::dropIfExists('accounts');
    }
};
