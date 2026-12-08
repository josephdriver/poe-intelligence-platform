<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_bug_reports', function (Blueprint $table) {
            $table->id();
            $table->uuid('reference')->unique();
            $table->string('group_fingerprint', 64)->unique();
            $table->timestamp('reported_at')->nullable();
            $table->timestamp('expires_at')->index();
        });

        Schema::create('telegram_bug_report_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_id')->constrained('telegram_bug_reports')->cascadeOnDelete();
            $table->string('message_fingerprint', 64);
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->unique(['report_id', 'message_fingerprint']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_bug_report_photos');
        Schema::dropIfExists('telegram_bug_reports');
    }
};
