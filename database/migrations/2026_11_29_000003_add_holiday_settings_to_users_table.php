<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Column defaults make every existing and future user local-only.
            $table->boolean('holiday_local_enabled')->default(true);
            $table->boolean('holiday_international_enabled')->default(false);
            $table->foreignId('holiday_country_id')
                ->nullable()
                ->constrained('holiday_countries')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['holiday_country_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'holiday_local_enabled',
                'holiday_international_enabled',
                'holiday_country_id',
            ]);
        });
    }
};
