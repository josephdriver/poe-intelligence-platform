<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('signals', fn (Blueprint $t) => $t->string('origin')->default('retrospective'));
        Schema::table('evaluations', function (Blueprint $t) {
            $t->timestamp('entry_time')->nullable();
            $t->decimal('entry_price', 20, 8)->nullable();
            $t->boolean('within_entry_limit')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('evaluations', fn (Blueprint $t) => $t->dropColumn(['entry_time', 'entry_price', 'within_entry_limit']));
        Schema::table('signals', fn (Blueprint $t) => $t->dropColumn('origin'));
    }
};
