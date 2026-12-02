<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('signal_evidence', function (Blueprint $t) {
            $t->id();
            $t->foreignId('signal_id')->unique()->constrained('signals');
            $t->text('url');
            $t->text('reason');
            $t->text('risk');
        });
        Schema::create('source_content', function (Blueprint $t) {
            $t->id();
            $t->string('creator');
            $t->text('url');
            $t->string('fingerprint', 64)->unique();
            $t->string('title');
            $t->text('body');
            $t->timestamp('published_at');
            $t->timestamp('discovered_at');
        });
        Schema::create('provider_runs', function (Blueprint $t) {
            $t->id();
            $t->string('provider');
            $t->string('result');
            $t->unsignedInteger('inserted')->default(0);
            $t->timestamp('checked_at');
        });
    }

    public function down(): void
    {
        foreach (['provider_runs', 'source_content', 'signal_evidence'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
