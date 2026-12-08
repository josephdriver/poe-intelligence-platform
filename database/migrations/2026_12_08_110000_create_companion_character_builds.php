<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companion_character_builds', function (Blueprint $table) {
            $table->id();
            $table->string('game', 8);
            $table->string('league', 100);
            $table->string('character_key', 32);
            $table->string('character_name', 32);
            $table->string('build', 80);
            $table->timestamp('updated_at');
            $table->unique(['game', 'league', 'character_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('companion_character_builds');
    }
};
