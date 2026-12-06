<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('guide_changes', function (Blueprint $t) {
            $t->id();
            $t->char('fingerprint', 64)->unique();
            $t->string('league');
            $t->string('item');
            $t->string('creator');
            $t->string('build');
            $t->string('role');
            $t->text('url');
            $t->text('excerpt');
            $t->timestamp('published_at');
            $t->string('immediate')->default('pending');
            $t->string('brief')->default('pending');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guide_changes');
    }
};
