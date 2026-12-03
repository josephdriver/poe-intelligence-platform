<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('research_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('signal_id')->constrained('signals')->cascadeOnDelete();
            $table->string('ticket', 64)->unique();
            $table->string('role');
            $table->foreignId('content_id')->nullable()->constrained('source_content');
            $table->string('verification');
            $table->timestamp('reviewed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('research_reviews');
    }
};
