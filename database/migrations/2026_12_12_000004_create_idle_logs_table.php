<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // AsuraTrack idle blocks shown on /time/idle-reports. Visibility only — never deducted from payroll.
        Schema::create('idle_logs', function (Blueprint $table) {
            $table->id();
            $table->uuid('client_uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('time_log_id')->nullable()->index()->constrained('time_logs')->nullOnDelete();
            $table->date('date');
            $table->timestamp('started_at');
            $table->timestamp('ended_at');
            $table->unsignedSmallInteger('duration_minutes');
            $table->enum('resolution', ['resumed', 'switched_to_break', 'auto_paused']);
            $table->string('note', 255)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'date']);
            $table->index('date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idle_logs');
    }
};
