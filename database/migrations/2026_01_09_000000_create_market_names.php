<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('market_names', function (Blueprint $t) {
            $t->string('item')->primary();
            $t->string('name');
            $t->string('revision', 40);
        });
        Schema::table('quotes', fn (Blueprint $t) => $t->index(['source', 'league', 'denomination', 'observed_at'], 'quotes_series_hour'));
    }

    public function down(): void
    {
        Schema::table('quotes', fn (Blueprint $t) => $t->dropIndex('quotes_series_hour'));
        Schema::dropIfExists('market_names');
    }
};
