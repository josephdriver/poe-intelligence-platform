<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->unsignedSmallInteger('position_percent')->default(100);
            $table->string('rank_by')->default('gap');
            $table->unsignedInteger('minimum_units')->default(0);
            $table->boolean('require_source')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('accounts', fn (Blueprint $table) => $table->dropColumn(['position_percent','rank_by','minimum_units','require_source']));
    }
};
