<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companion_filter_versions', function (Blueprint $table) {
            $table->id();
            $table->string('game');
            $table->string('league');
            $table->string('patch');
            $table->text('targets');
            $table->timestamp('created_at');
            $table->index(['game', 'league', 'patch']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('companion_filter_versions');
    }
};
