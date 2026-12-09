<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seat_plans', function (Blueprint $table) {
            $table->id();
            // Maximum number of users, not counting super admins.
            $table->unsignedInteger('seats')->default(10);
            $table->decimal('price_per_seat', 10, 2)->default(50);
            $table->unsignedInteger('min_seats')->default(10);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // The application has exactly one plan.
        DB::table('seat_plans')->insert([
            'seats' => 10,
            'price_per_seat' => 50,
            'min_seats' => 10,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('seat_plans');
    }
};
