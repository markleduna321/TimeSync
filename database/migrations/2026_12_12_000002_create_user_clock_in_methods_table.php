<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Which clock-in methods each user may use. A user without a row gets the
        // defaults (web + biometric, no desktop app), i.e. today's behaviour.
        Schema::create('user_clock_in_methods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('allow_web')->default(true);
            $table->boolean('allow_biometric')->default(true);
            $table->boolean('allow_desktop')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_clock_in_methods');
    }
};
