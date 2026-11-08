<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_document_releases', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_document_id')->constrained()->restrictOnDelete();
            $table->foreignId('company_document_version_id')->constrained()->restrictOnDelete();
            $table->foreignId('released_by')->constrained('users')->restrictOnDelete();
            $table->char('content_hash', 64);
            $table->text('consent_text');
            $table->timestamp('released_at')->index();
            $table->timestamps();
            $table->unique('company_document_version_id');
        });
        Schema::create('company_document_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_document_release_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('recipient_name');
            $table->timestamp('signed_at')->nullable()->index();
            $table->foreignId('user_signature_id')->nullable()->constrained()->restrictOnDelete();
            $table->char('signature_hash', 64)->nullable();
            $table->longText('signature_image')->nullable();
            $table->text('accepted_consent')->nullable();
            $table->string('signer_name')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->char('evidence_hash', 64)->nullable();
            $table->timestamps();
            $table->unique(['company_document_release_id', 'user_id'], 'document_release_recipient_unique');
            $table->index(['user_id', 'signed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_document_recipients');
        Schema::dropIfExists('company_document_releases');
    }
};
