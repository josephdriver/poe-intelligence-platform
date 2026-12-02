<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('play_profiles', function (Blueprint $t) {
            $t->id();
            $t->string('league');
            $t->string('denomination');
            $t->string('build');
            $t->unsignedTinyInteger('level');
            $t->unsignedSmallInteger('play_minutes');
            $t->json('accessible_content');
            $t->unique(['league', 'denomination']);
        });
        Schema::create('farm_runs', function (Blueprint $t) {
            $t->id();
            $t->uuid('receipt')->unique();
            $t->foreignId('profile_id')->constrained('play_profiles');
            $t->string('build');
            $t->unsignedTinyInteger('level');
            $t->string('content');
            $t->unsignedSmallInteger('minutes');
            $t->decimal('receipts', 16, 4);
            $t->decimal('cost', 16, 4);
            $t->timestamp('recorded_at');
            $t->index(['profile_id', 'build', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('farm_runs');
        Schema::dropIfExists('play_profiles');
    }
};
