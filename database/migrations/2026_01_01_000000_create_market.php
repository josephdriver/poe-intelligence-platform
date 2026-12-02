<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotes', function (Blueprint $t) {
            $t->id();
            foreach (['league', 'source', 'item', 'category', 'denomination'] as $key) {
                $t->string($key);
            }
            $t->timestamp('observed_at');
            $t->decimal('price', 20, 8);
            $t->decimal('volume', 20, 4)->nullable();
            $t->unique(['league', 'source', 'item', 'denomination', 'observed_at']);
        });
        Schema::create('signals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('quote_id')->constrained('quotes');
            $t->string('strategy');
            $t->string('version');
            $t->decimal('target', 20, 8);
            $t->string('status')->default('Available');
            $t->timestamp('review_at');
            $t->unique(['quote_id', 'strategy', 'version']);
        });
        Schema::create('evaluations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('signal_id')->constrained('signals');
            $t->integer('hours');
            foreach (['movement', 'favourable', 'adverse'] as $key) {
                $t->double($key);
            }
            $t->boolean('target_seen');
            $t->unique(['signal_id', 'hours']);
        });
    }

    public function down(): void
    {
        foreach (['evaluations', 'signals', 'quotes'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
