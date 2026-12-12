<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Audit row for every punch sent by the AsuraTrack desktop app (clock-skew review).
        // Companion to time_log_punches so that table stays unchanged.
        Schema::create('tracker_punch_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('time_log_punch_id')->unique()->constrained('time_log_punches')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_realtime')->default(false);
            $table->timestamp('client_timestamp');
            $table->timestamp('received_at');
            $table->integer('skew_seconds')->nullable();
            $table->boolean('flagged')->default(false)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tracker_punch_audits');
    }
};
