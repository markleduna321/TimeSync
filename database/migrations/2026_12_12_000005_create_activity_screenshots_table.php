<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Metadata for AsuraTrack screenshots stored in a private Cloudflare R2 bucket.
        // Only rows with status "uploaded" are shown in the web app.
        Schema::create('activity_screenshots', function (Blueprint $table) {
            $table->id();
            $table->uuid('client_uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('time_log_id')->nullable()->index()->constrained('time_logs')->nullOnDelete();
            $table->date('date');
            $table->timestamp('captured_at');
            $table->unsignedTinyInteger('screen_index')->default(0);
            $table->string('storage_key', 500);
            $table->string('mime_type', 50);
            $table->unsignedInteger('file_size_bytes')->nullable();
            $table->boolean('is_blurred')->default(false);
            $table->unsignedTinyInteger('activity_percent')->default(0);
            $table->enum('status', ['pending', 'uploaded', 'failed'])->default('pending');
            $table->timestamps();

            $table->index(['user_id', 'date', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_screenshots');
    }
};
