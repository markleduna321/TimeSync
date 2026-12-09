<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seat_plans', function (Blueprint $table) {
            // On: the limit is `seats`. Off: the limit is the fixed base of 10 users.
            $table->boolean('is_enabled')->default(true)->after('id');
        });
    }

    public function down(): void
    {
        Schema::table('seat_plans', function (Blueprint $table) {
            $table->dropColumn('is_enabled');
        });
    }
};
