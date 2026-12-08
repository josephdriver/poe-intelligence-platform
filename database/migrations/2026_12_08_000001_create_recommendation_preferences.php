<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recommendation_preferences', function (Blueprint $table) {
            $table->id();
            $table->string('game', 8);
            $table->string('strategy', 80);
            $table->string('mode', 8);
            $table->timestamp('created_at');
            $table->timestamp('undone_at')->nullable();
            $table->index(['game', 'undone_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recommendation_preferences');
    }
};
