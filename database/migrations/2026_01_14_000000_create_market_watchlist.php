<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('market_watchlist', function (Blueprint $table) {
            $table->char('identity', 64)->primary();
            $table->foreignId('quote_id')->constrained('quotes');
        });
        Schema::table('quotes', function (Blueprint $table) {
            $table->index(['league', 'source', 'denomination', 'observed_at'], 'quotes_market_hour');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('market_watchlist');
        Schema::table('quotes', fn (Blueprint $table) => $table->dropIndex('quotes_market_hour'));
    }
};
