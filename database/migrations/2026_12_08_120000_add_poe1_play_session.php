<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companion_character_builds', function (Blueprint $table) {
            $table->unsignedSmallInteger('act')->nullable();
            $table->boolean('early_maps')->default(false);
            $table->unsignedSmallInteger('level')->nullable();
            $table->string('active_skill')->nullable();
            $table->string('target_status')->nullable();
            $table->unsignedSmallInteger('captured_level')->nullable();
            $table->timestamp('captured_at')->nullable();
            $table->timestamp('level_reported_at')->nullable();
        });
        DB::table('companion_character_builds')->where(['game' => 'poe1', 'league' => 'Covens of Umbra'])->update(['league' => 'Covens']);
        Schema::create('companion_play_sessions', function (Blueprint $table) {
            $table->string('owner')->primary();
            $table->string('game');
            $table->string('league');
            $table->string('build')->nullable();
            $table->string('character_key')->nullable();
            $table->string('lookup_request')->nullable();
            $table->boolean('lookup_approved')->default(false);
            $table->text('lookup_result')->nullable();
        });
        Schema::create('companion_league_captures', function (Blueprint $table) {
            $table->string('game')->primary();
            $table->string('source');
            $table->text('leagues');
            $table->string('etag')->nullable();
            $table->timestamp('retrieved_at');
        });
    }

    public function down(): void
    {
        DB::table('companion_character_builds')->where(['game' => 'poe1', 'league' => 'Covens'])->update(['league' => 'Covens of Umbra']);
        Schema::dropIfExists('companion_league_captures');
        Schema::dropIfExists('companion_play_sessions');
        Schema::table('companion_character_builds', fn (Blueprint $table) => $table->dropColumn([
            'act', 'early_maps', 'level', 'active_skill', 'target_status', 'captured_level', 'captured_at', 'level_reported_at',
        ]));
    }
};
