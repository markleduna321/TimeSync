<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // AsuraTrack desktop monitoring settings: one company row plus optional team/user overrides.
        // A null setting on an override means "inherit" (resolved user → team → company).
        Schema::create('tracker_settings', function (Blueprint $table) {
            $table->id();
            $table->enum('scope_type', ['company', 'team', 'user']);
            $table->unsignedBigInteger('scope_id')->nullable();
            $table->unsignedSmallInteger('screenshot_interval_minutes')->nullable();
            $table->boolean('screenshot_blur')->nullable();
            $table->enum('multi_monitor_mode', ['active', 'all'])->nullable();
            $table->unsignedSmallInteger('idle_threshold_minutes')->nullable();
            $table->unsignedSmallInteger('auto_pause_minutes')->nullable();
            $table->unsignedSmallInteger('early_clock_in_minutes')->nullable();
            $table->timestamps();

            $table->unique(['scope_type', 'scope_id']);
        });

        DB::table('tracker_settings')->insert([
            'scope_type'                  => 'company',
            'scope_id'                    => null,
            'screenshot_interval_minutes' => 10,
            'screenshot_blur'             => false,
            'multi_monitor_mode'          => 'active',
            'idle_threshold_minutes'      => 5,
            'auto_pause_minutes'          => 15,
            'early_clock_in_minutes'      => 30,
            'created_at'                  => now(),
            'updated_at'                  => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('tracker_settings');
    }
};
