<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guide_dependencies', fn (Blueprint $t) => $t->string('origin')->default('manual'));
    }

    public function down(): void
    {
        Schema::table('guide_dependencies', fn (Blueprint $t) => $t->dropColumn('origin'));
    }
};
