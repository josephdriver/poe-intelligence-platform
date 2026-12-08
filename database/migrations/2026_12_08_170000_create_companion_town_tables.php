<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('telegram_bug_reports', function (Blueprint $t) {
            $t->text('expected_private')->nullable();
            $t->string('area')->nullable();
        });
        Schema::create('companion_play_facts', function (Blueprint $t) {
            $t->id();
            $t->string('game');
            $t->string('league');
            $t->string('character_key');
            $t->string('build');
            $t->string('fact');
            $t->string('value');
            $t->timestamp('reported_at');
            $t->unique(['game','league','character_key','build','fact'], 'companion_play_fact_identity');
        });
        Schema::create('companion_holdings', function (Blueprint $t) {
            $t->id();
            $t->string('game');
            $t->string('league');
            $t->string('item');
            $t->unsignedInteger('quantity');
            $t->timestamp('reported_at');
            $t->unique(['game','league','item']);
        });
        Schema::create('companion_watch_bases', function (Blueprint $t) {
            $t->id();
            $t->string('game');
            $t->string('league');
            $t->string('character_key');
            $t->string('base');
            $t->unique(['game','league','character_key','base']);
        });
        Schema::create('companion_market_observations', function (Blueprint $t) {
            $t->id();
            $t->string('game');
            $t->string('league');
            $t->string('kind');
            $t->string('source');
            $t->string('denomination');
            $t->string('item');
            $t->double('price');
            $t->double('volume_value');
            $t->timestamp('observed_at');
            $t->unique(['game','league','source','kind','item','denomination','observed_at'], 'companion_observation_identity');
        });
    }

    public function down(): void
    {
        Schema::table('telegram_bug_reports', function (Blueprint $t) {
            $t->dropColumn(['expected_private', 'area']);
        });
        Schema::dropIfExists('companion_market_observations');
        Schema::dropIfExists('companion_watch_bases');
        Schema::dropIfExists('companion_holdings');
        Schema::dropIfExists('companion_play_facts');
    }
};
