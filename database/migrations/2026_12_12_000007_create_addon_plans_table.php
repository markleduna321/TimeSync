<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Paid add-ons managed by super admins: biometric terminals and the AsuraTrack desktop app.
        // One seat = one non-super-admin user with that clock-in method ticked.
        Schema::create('addon_plans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->boolean('is_enabled')->default(false);
            $table->unsignedInteger('seats')->default(10);
            $table->decimal('price_per_seat', 10, 2)->default(59);
            $table->unsignedInteger('min_seats')->default(10);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // New users now default to Biometric unticked, so save today's defaults
        // (web + biometric) for every existing user who has never been edited.
        $now = now();
        $missing = DB::table('users')
            ->whereNotIn('id', DB::table('user_clock_in_methods')->select('user_id'))
            ->pluck('id');
        foreach ($missing->chunk(500) as $chunk) {
            DB::table('user_clock_in_methods')->insert($chunk->map(fn ($id) => [
                'user_id'         => $id,
                'allow_web'       => true,
                'allow_biometric' => true,
                'allow_desktop'   => false,
                'created_at'      => $now,
                'updated_at'      => $now,
            ])->all());
        }

        $superAdmins = DB::table('role_user')
            ->join('roles', 'roles.id', '=', 'role_user.role_id')
            ->where('roles.slug', 'super_admin')
            ->select('role_user.user_id');
        $count = fn (string $column) => DB::table('user_clock_in_methods')
            ->where($column, true)
            ->whereNotIn('user_id', $superAdmins)
            ->count();

        // Biometric keeps working for everyone who has it today: seats cover them (at least 10).
        DB::table('addon_plans')->insert([
            ['code' => 'biometric', 'is_enabled' => true, 'seats' => max(10, $count('allow_biometric')),
                'price_per_seat' => 59, 'min_seats' => 10, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'asuratrack', 'is_enabled' => false, 'seats' => max(10, $count('allow_desktop')),
                'price_per_seat' => 59, 'min_seats' => 10, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        // Saved clock-in method rows are kept: they hold the same values the old defaults gave.
        Schema::dropIfExists('addon_plans');
    }
};
