<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stash_lots', function (Blueprint $t) {
            $t->id();
            $t->foreignId('quote_id')->constrained('quotes');
            $t->unsignedInteger('quantity');
            $t->unsignedInteger('remaining');
            $t->decimal('unit_cost', 20, 8)->nullable();
            $t->date('acquired_on');
        });
        Schema::create('stash_sales', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lot_id')->constrained('stash_lots');
            $t->uuid('receipt')->unique();
            $t->unsignedInteger('quantity');
            $t->decimal('proceeds', 16, 4);
            $t->timestamp('recorded_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stash_sales');
        Schema::dropIfExists('stash_lots');
    }
};
