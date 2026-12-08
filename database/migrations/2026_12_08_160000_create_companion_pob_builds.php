<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companion_pob_builds', function (Blueprint $table) {
            $table->id();
            $table->string('game');
            $table->string('league');
            $table->string('character_key');
            $table->longText('export');
            $table->timestamp('imported_at');
            $table->unique(['game', 'league', 'character_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('companion_pob_builds');
    }
};
