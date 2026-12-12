<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // AsuraTrack 1-minute activity buckets. Counts only — never keystrokes or typed text.
        // Linked to time_logs for reference only; deleting a time log never cascades here.
        Schema::create('activity_intervals', function (Blueprint $table) {
            $table->id();
            $table->uuid('client_uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('time_log_id')->nullable()->index()->constrained('time_logs')->nullOnDelete();
            $table->date('date');
            $table->timestamp('recorded_at');
            $table->unsignedInteger('keyboard_count')->default(0);
            $table->unsignedInteger('mouse_count')->default(0);
            $table->unsignedTinyInteger('activity_percent')->default(0);
            $table->string('active_app', 150)->nullable();
            $table->string('window_title', 255)->nullable();
            $table->boolean('is_idle')->default(false);
            $table->timestamps();

            $table->index(['user_id', 'date', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_intervals');
    }
};
