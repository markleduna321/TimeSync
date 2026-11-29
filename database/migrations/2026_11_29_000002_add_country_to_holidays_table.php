<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('holidays', function (Blueprint $table) {
            // NULL = local holiday. A value = international holiday for that country.
            $table->foreignId('holiday_country_id')
                ->nullable()
                ->after('date')
                ->constrained('holiday_countries')
                ->restrictOnDelete();
        });

        // A local and an international holiday may now share a date, so date alone
        // is no longer unique. Per-calendar uniqueness is enforced in the Form Requests.
        Schema::table('holidays', function (Blueprint $table) {
            $table->dropUnique(['date']);
            $table->index(['date', 'holiday_country_id']);
        });
    }

    public function down(): void
    {
        // International rows cannot exist without the country column and would
        // collide with the restored unique date index.
        DB::table('holidays')->whereNotNull('holiday_country_id')->delete();

        Schema::table('holidays', function (Blueprint $table) {
            $table->dropForeign(['holiday_country_id']);
            $table->dropIndex(['date', 'holiday_country_id']);
        });

        Schema::table('holidays', function (Blueprint $table) {
            $table->dropColumn('holiday_country_id');
            $table->unique('date');
        });
    }
};
