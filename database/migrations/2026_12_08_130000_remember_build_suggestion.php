<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companion_play_sessions', fn (Blueprint $table) => $table->string('suggested_build')->nullable());
    }

    public function down(): void
    {
        Schema::table('companion_play_sessions', fn (Blueprint $table) => $table->dropColumn('suggested_build'));
    }
};
