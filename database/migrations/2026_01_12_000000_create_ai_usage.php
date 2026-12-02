<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_days', function (Blueprint $t) {
            $t->date('day')->primary();
            $t->unsignedBigInteger('allocated_microusd')->default(0);
        });
        Schema::create('ai_extractions', function (Blueprint $t) {
            $t->string('fingerprint', 64)->primary();
            $t->date('day');
            $t->string('model');
            $t->string('prompt_version');
            $t->string('status');
            $t->unsignedBigInteger('allocated_microusd');
            $t->unsignedInteger('input_tokens')->nullable();
            $t->unsignedInteger('output_tokens')->nullable();
            $t->json('result')->nullable();
            $t->timestamp('started_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_extractions');
        Schema::dropIfExists('ai_days');
    }
};
