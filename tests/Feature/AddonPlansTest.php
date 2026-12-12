<?php

namespace Tests\Feature;

use App\Models\AddonPlan;
use App\Models\Role;
use App\Models\User;
use App\Models\UserClockInMethod;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AddonPlansTest extends TestCase
{
    /** MySQL-only raw ALTER statements; the columns they adjust are not needed here. */
    private const SKIPPED_MIGRATIONS = [
        '2026_05_26_025950_add_thirteenth_month_to_payslips_cutoff_type.php',
        '2026_06_05_200001_expand_user_documents_type_enum.php',
        '2026_06_08_000001_add_method_to_payslips_table.php',
    ];

    private const MIGRATION = '2026_12_12_000007_create_addon_plans_table.php';

    private User $superAdmin;

    private User $admin;

    private User $manager;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();
        // Use only a fresh in-memory database, never the workspace application's database.
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.foreign_key_constraints' => true,
        ]);
        DB::purge('sqlite');
        $migrations = glob(database_path('migrations/*.php'));
        sort($migrations);
        foreach ($migrations as $file) {
            if (! in_array(basename($file), self::SKIPPED_MIGRATIONS, true)) {
                (require $file)->up();
            }
        }

        $this->superAdmin = $this->user('super_admin');
        $this->admin = $this->user('admin');
        $this->manager = $this->user('manager');
        $this->employee = $this->user('employee');
    }

    protected function tearDown(): void
    {
        DB::purge('sqlite');
        parent::tearDown();
    }

    private function user(string $role): User
    {
        $user = User::factory()->create(['password' => Hash::make('secret123'), 'must_change_password' => false]);
        $user->roles()->attach(Role::firstOrCreate(['slug' => $role], ['name' => $role]));

        return $user;
    }

    private function plan(array $overrides = []): array
    {
        return ['is_enabled' => true, 'seats' => 10, 'price_per_seat' => 59, 'min_seats' => 10, ...$overrides];
    }

    private function methods(bool $biometric = false, bool $desktop = false): array
    {
        return ['allow_web' => true, 'allow_biometric' => $biometric, 'allow_desktop' => $desktop];
    }

    private function tick(User $user, bool $biometric = false, bool $desktop = false): void
    {
        UserClockInMethod::updateOrCreate(['user_id' => $user->id], $this->methods($biometric, $desktop));
    }

    private function punch(User $user): array
    {
        return ['device_log_id' => (string) Str::uuid(), 'user_id' => $user->id, 'date' => '2026-12-12',
            'timestamp' => '2026-12-12T00:02:00Z', 'log_type' => 'clock_in'];
    }

    public function test_defaults_and_who_can_see_them(): void
    {
        $this->getJson('/api/addon-plans')->assertUnauthorized();

        $this->actingAs($this->superAdmin)->getJson('/api/addon-plans')->assertOk()
            ->assertJsonPath('data.0.code', 'biometric')
            ->assertJsonPath('data.0.is_enabled', true)
            ->assertJsonPath('data.0.seats', 10)
            ->assertJsonPath('data.0.price_per_seat', 59)
            ->assertJsonPath('data.0.min_seats', 10)
            ->assertJsonPath('data.0.total', 590)
            ->assertJsonPath('data.1.code', 'asuratrack')
            ->assertJsonPath('data.1.is_enabled', false)
            ->assertJsonPath('data.1.remaining', 0);

        // Admins see usage (they tick the methods) but not pricing.
        $admin = $this->actingAs($this->admin)->getJson('/api/addon-plans')->assertOk()->json('data.0');
        $this->assertSame(['code', 'name', 'is_enabled', 'seats', 'used', 'remaining'], array_keys($admin));

        foreach ([$this->manager, $this->employee] as $user) {
            $this->actingAs($user)->getJson('/api/addon-plans')->assertForbidden();
        }
    }

    public function test_migration_keeps_existing_users_on_biometric_and_sizes_the_seats(): void
    {
        User::factory()->count(11)->create()->each(fn ($u) => $u->roles()->attach(Role::where('slug', 'employee')->first()));
        (require database_path('migrations/'.self::MIGRATION))->down();
        UserClockInMethod::query()->delete();

        (require database_path('migrations/'.self::MIGRATION))->up();

        // Every existing user keeps web + biometric; super admins hold no seat (15 users − 1).
        $this->assertSame(15, UserClockInMethod::where('allow_biometric', true)->count());
        $this->assertDatabaseHas('addon_plans', ['code' => 'biometric', 'is_enabled' => true, 'seats' => 14]);
        $this->assertDatabaseHas('addon_plans', ['code' => 'asuratrack', 'is_enabled' => false, 'seats' => 10]);

        // A user created afterwards starts without biometric.
        $this->actingAs($this->admin)->getJson('/api/clock-in-methods/me')->assertJsonPath('data.allow_biometric', true);
        $newcomer = $this->user('employee');
        $this->actingAs($newcomer)->getJson('/api/clock-in-methods/me')->assertJsonPath('data.allow_biometric', false);
    }

    public function test_only_super_admins_change_add_ons_with_seat_plan_rules(): void
    {
        foreach ([$this->admin, $this->manager, $this->employee] as $user) {
            $this->actingAs($user)->putJson('/api/addon-plans/asuratrack', $this->plan())->assertForbidden();
        }
        $this->assertDatabaseHas('addon_plans', ['code' => 'asuratrack', 'is_enabled' => false, 'updated_by' => null]);

        $this->actingAs($this->superAdmin);
        $this->putJson('/api/addon-plans/unknown', $this->plan())->assertNotFound();
        $this->putJson('/api/addon-plans/asuratrack', [])->assertStatus(422)
            ->assertJsonValidationErrors(['is_enabled', 'seats', 'price_per_seat', 'min_seats']);
        $this->putJson('/api/addon-plans/asuratrack', $this->plan(['seats' => 9]))->assertStatus(422)
            ->assertJsonValidationErrors(['seats' => 'minimum of 10 seats']);

        $this->putJson('/api/addon-plans/asuratrack', $this->plan(['seats' => 20, 'price_per_seat' => 75.5]))->assertOk()
            ->assertJsonPath('data.is_enabled', true)
            ->assertJsonPath('data.total', 1510);
        $this->assertDatabaseHas('addon_plans', ['code' => 'asuratrack', 'seats' => 20, 'updated_by' => $this->superAdmin->id]);

        // While on, seats cannot drop below the users already using it; switching off is always allowed.
        foreach (User::factory()->count(3)->create() as $u) {
            $this->tick($u, biometric: true);
        }
        $this->putJson('/api/addon-plans/biometric', $this->plan(['seats' => 2, 'min_seats' => 1]))->assertStatus(422)
            ->assertJsonValidationErrors(['seats' => '3 users already use Biometric']);
        $this->putJson('/api/addon-plans/biometric', $this->plan(['is_enabled' => false, 'seats' => 2, 'min_seats' => 1]))->assertOk();
    }

    public function test_ticking_needs_the_add_on_on_and_a_free_seat(): void
    {
        $url = "/api/users/{$this->employee->id}/clock-in-methods";
        $this->actingAs($this->admin);

        $this->putJson($url, $this->methods(desktop: true))->assertStatus(422)
            ->assertJsonValidationErrors(['allow_desktop' => 'AsuraTrack add-on is not active']);

        // Fill all 10 biometric seats; the next tick is refused, super admins never need a seat.
        foreach (User::factory()->count(10)->create() as $u) {
            $this->tick($u, biometric: true);
        }
        $this->putJson($url, $this->methods(biometric: true))->assertStatus(422)
            ->assertJsonValidationErrors(['allow_biometric' => 'All 10 Biometric seats are in use']);
        $this->putJson("/api/users/{$this->superAdmin->id}/clock-in-methods", $this->methods(biometric: true))->assertOk();

        // Saving someone who already holds a seat, or unticking, always works.
        $holder = UserClockInMethod::where('allow_biometric', true)->where('user_id', '!=', $this->superAdmin->id)->first()->user;
        $this->putJson("/api/users/{$holder->id}/clock-in-methods", ['allow_web' => false] + $this->methods(biometric: true))->assertOk();
        $this->putJson("/api/users/{$holder->id}/clock-in-methods", $this->methods())->assertOk();
        $this->putJson($url, $this->methods(biometric: true))->assertOk()->assertJsonPath('data.allow_biometric', true);

        $this->getJson('/api/addon-plans')->assertJsonPath('data.0.used', 10)->assertJsonPath('data.0.remaining', 0);
    }

    public function test_kiosk_api_follows_the_biometric_add_on_and_per_user_ticks(): void
    {
        $ticked = $this->user('employee');
        $this->tick($ticked, biometric: true);
        Sanctum::actingAs($this->admin, ['external:timekeeping']);

        $this->postJson('/api/external/time-logs/punch', $this->punch($this->employee))->assertForbidden()
            ->assertJsonPath('code', 'biometric_not_allowed');
        $this->postJson('/api/external/time-logs', ['user_id' => $this->employee->id, 'date' => '2026-12-12',
            'clock_in' => '2026-12-12T00:00:00Z'])->assertForbidden()->assertJsonPath('code', 'biometric_not_allowed');

        // In batches only the unticked entries fail.
        $this->postJson('/api/external/time-logs/punches', ['punches' => [$this->punch($ticked), $this->punch($this->employee)]])->assertOk()
            ->assertJsonPath('applied', 1)
            ->assertJsonPath('failed', 1);
        $this->postJson('/api/external/time-logs/batch', ['logs' => [
            ['user_id' => $ticked->id, 'date' => '2026-12-11', 'clock_in' => '2026-12-11T00:00:00Z'],
            ['user_id' => $this->employee->id, 'date' => '2026-12-11', 'clock_in' => '2026-12-11T00:00:00Z'],
        ]])->assertOk()->assertJsonPath('accepted', 1)->assertJsonPath('failed', 1)
            ->assertJsonPath('results.1.code', 'biometric_not_allowed');
        $this->assertDatabaseMissing('time_logs', ['user_id' => $this->employee->id]);

        // Add-on off: the whole kiosk API is refused, except signing in/out.
        AddonPlan::where('code', 'biometric')->update(['is_enabled' => false]);
        $this->getJson('/api/external/users')->assertForbidden()->assertJsonPath('code', 'biometric_addon_disabled');
        $this->postJson('/api/external/time-logs/punch', $this->punch($ticked))->assertForbidden()
            ->assertJsonPath('code', 'biometric_addon_disabled');
        $this->postJson('/api/external/auth/token', ['email' => $this->admin->email, 'password' => 'secret123', 'device_name' => 'Kiosk'])
            ->assertOk();
    }

    public function test_desktop_app_follows_the_asuratrack_add_on(): void
    {
        $this->tick($this->employee, desktop: true);
        $signIn = fn () => $this->postJson('/api/tracker/auth/token', ['email' => $this->employee->email, 'password' => 'secret123', 'device_name' => 'PC']);

        $signIn()->assertForbidden()->assertJsonPath('message', 'The AsuraTrack add-on is not active. Ask your super admin to turn it on.');

        AddonPlan::where('code', 'asuratrack')->update(['is_enabled' => true]);
        $token = $signIn()->assertOk()->json('token');

        AddonPlan::where('code', 'asuratrack')->update(['is_enabled' => false]);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/tracker/bootstrap')->assertForbidden()
            ->assertJsonPath('code', 'asuratrack_addon_disabled');
    }

    public function test_migration_is_reversible(): void
    {
        (require database_path('migrations/'.self::MIGRATION))->down();

        $this->assertFalse(Schema::hasTable('addon_plans'));
        $this->assertTrue(Schema::hasTable('user_clock_in_methods'));
    }
}
