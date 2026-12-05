<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('signals', fn (Blueprint $table) => $table->decimal('entry_budget', 20, 8)->nullable());
    }

    public function down(): void
    {
        Schema::table('signals', fn (Blueprint $table) => $table->dropColumn('entry_budget'));
    }
};
