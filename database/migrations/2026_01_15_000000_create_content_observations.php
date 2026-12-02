<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('content_observations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_id')->constrained('source_content')->cascadeOnDelete();
            $table->foreignId('quote_id')->constrained('quotes');
            $table->foreignId('signal_id')->nullable()->constrained('signals');
            $table->text('excerpt');
            $table->timestamp('analysed_at');
            $table->unique(['content_id','quote_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_observations');
    }
};
