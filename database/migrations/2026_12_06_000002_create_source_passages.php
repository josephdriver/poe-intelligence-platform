<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('video_transcripts', function (Blueprint $t) {
            $t->foreignId('content_id')->primary()->constrained('source_content')->cascadeOnDelete();
            $t->text('body');
            $t->string('permission');
            $t->boolean('remote_allowed');
            $t->timestamp('imported_at');
        });
        Schema::create('source_passages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('content_id')->constrained('source_content')->cascadeOnDelete();
            $t->string('league');
            $t->string('section');
            $t->string('item');
            $t->string('role');
            $t->text('excerpt');
            $t->string('extractor');
            $t->unique(['content_id', 'league', 'section', 'item']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('source_passages');
        Schema::dropIfExists('video_transcripts');
    }
};
