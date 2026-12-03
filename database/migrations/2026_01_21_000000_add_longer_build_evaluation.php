<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('build_predictions', function (Blueprint $t) {
            $t->decimal('movement_72h', 18, 6)->nullable();
            $t->timestamp('evaluated_72h_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('build_predictions', fn (Blueprint $t) => $t->dropColumn(['movement_72h', 'evaluated_72h_at']));
    }
};
