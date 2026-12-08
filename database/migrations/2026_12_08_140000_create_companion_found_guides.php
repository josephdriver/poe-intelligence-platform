<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companion_found_guides', function (Blueprint $table) {
            $table->id();
            $table->string('league');
            $table->string('patch');
            $table->string('name', 80);
            $table->string('source');
            $table->text('pitch');
            $table->timestamp('checked_at');
            $table->unique(['league', 'patch', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('companion_found_guides');
    }
};
