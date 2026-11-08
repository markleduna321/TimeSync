<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_signatures', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('file_path');
            $table->string('mime_type', 30);
            $table->unsignedInteger('file_size');
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->char('content_hash', 64);
            $table->timestamp('retired_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'version']);
            $table->index(['user_id', 'retired_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_signatures');
    }
};
