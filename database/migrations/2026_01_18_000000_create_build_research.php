<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guide_dependencies', function (Blueprint $t) {
            $t->id();
            $t->char('identity', 64)->unique();
            $t->string('league');
            $t->string('build');
            $t->string('creator');
            $t->string('publisher');
            $t->text('url');
            $t->text('evidence');
            $t->string('role');
            $t->foreignId('quote_id')->constrained('quotes');
            $t->timestamp('published_at');
            $t->timestamp('observed_at');
            $t->index(['league', 'published_at']);
        });
        Schema::create('build_predictions', function (Blueprint $t) {
            $t->id();
            $t->char('identity', 64)->unique();
            $t->string('league');
            $t->string('build');
            $t->string('item');
            $t->foreignId('quote_id')->constrained('quotes');
            $t->timestamp('detected_at');
            $t->json('evidence');
            $t->decimal('movement_24h', 18, 6)->nullable();
            $t->timestamp('evaluated_at')->nullable();
        });
        Schema::create('session_briefs', function (Blueprint $t) {
            $t->string('league')->primary();
            $t->string('timezone');
            $t->string('days');
            $t->unsignedTinyInteger('hour');
            $t->string('denomination');
            $t->decimal('entry_cap', 18, 6);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('session_briefs');
        Schema::dropIfExists('build_predictions');
        Schema::dropIfExists('guide_dependencies');
    }
};
