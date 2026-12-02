<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('intelligence', function (Blueprint $t) {
            $t->id();
            $t->string('league');
            $t->string('source');
            $t->string('item');
            $t->string('title');
            $t->text('evidence');
            $t->text('url')->nullable();
            $t->timestamp('published_at');
            $t->unique(['league', 'source', 'item', 'published_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('intelligence');
    }
};
