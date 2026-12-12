<?php

namespace Tests\Feature;

use App\Models\AddonPlan;
use App\Models\Role;
use App\Models\TimeLog;
use App\Models\User;
use App\Models\UserClockInMethod;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ClockInMethodTest extends TestCase
{
    /** MySQL-only raw ALTER statements; the columns they adjust are not needed here. */
    private const SKIPPED_MIGRATIONS = [
        '2026_05_26_025950_add_thirteenth_month_to_payslips_cutoff_type.php',
        '2026_06_05_200001_expand_user_documents_type_enum.php',
        '2026_06_08_000001_add_method_to_payslips_table.php',
    ];

    private const CLOCK_ACTIONS = ['clock-in', 'clock-out', 'lunch-start', 'lunch-end', 'break-start', 'break-end'];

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
        $user = User::factory()->create();
        $user->roles()->attach(Role::firstOrCreate(['slug' => $role], ['name' => $role]));

        return $user;
    }

    private function url(User $user): string
    {
        return "/api/users/{$user->id}/clock-in-methods";
    }

    private function setMethods(User $user, bool $web, bool $biometric, bool $desktop): void
    {
        UserClockInMethod::updateOrCreate(
            ['user_id' => $user->id],
            ['allow_web' => $web, 'allow_biometric' => $biometric, 'allow_desktop' => $desktop],
        );
    }

    public function test_users_without_a_row_only_have_web(): void
    {
        $this->getJson('/api/clock-in-methods/me')->assertUnauthorized();

        $this->actingAs($this->employee)->getJson('/api/clock-in-methods/me')->assertOk()
            ->assertExactJson(['data' => [
                'user_id' => $this->employee->id,
                'allow_web' => true,
                'allow_biometric' => false,
                'allow_desktop' => false,
                'updated_at' => null,
            ]]);
        $this->assertDatabaseCount('user_clock_in_methods', 0);
    }

    public function test_only_admins_can_change_methods_and_users_only_read_their_own(): void
    {
        AddonPlan::where('code', 'asuratrack')->update(['is_enabled' => true]);
        $body = ['allow_web' => false, 'allow_biometric' => true, 'allow_desktop' => true];

        foreach ([$this->manager, $this->employee] as $user) {
            $this->actingAs($user)->putJson($this->url($this->employee), $body)->assertForbidden();
        }
        $this->actingAs($this->manager)->getJson($this->url($this->employee))->assertForbidden();
        $this->actingAs($this->employee)->getJson($this->url($this->manager))->assertForbidden();
        $this->actingAs($this->employee)->getJson($this->url($this->employee))->assertOk();
        $this->assertDatabaseCount('user_clock_in_methods', 0);

        $this->actingAs($this->admin)->putJson($this->url($this->employee), $body)->assertOk()
            ->assertJsonPath('data.allow_web', false)
            ->assertJsonPath('data.allow_desktop', true);
        $this->actingAs($this->employee)->getJson('/api/clock-in-methods/me')
            ->assertJsonPath('data.allow_web', false)
            ->assertJsonPath('data.allow_biometric', true)
            ->assertJsonPath('data.allow_desktop', true);
    }

    public function test_at_least_one_method_is_required(): void
    {
        $this->actingAs($this->admin);

        $this->putJson($this->url($this->employee), [])->assertStatus(422)
            ->assertJsonValidationErrors(['allow_web', 'allow_biometric', 'allow_desktop']);
        $this->putJson($this->url($this->employee), ['allow_web' => false, 'allow_biometric' => false, 'allow_desktop' => false])
            ->assertStatus(422)->assertJsonValidationErrors(['methods' => 'at least one']);
        $this->assertDatabaseCount('user_clock_in_methods', 0);
    }

    public function test_web_clock_actions_are_blocked_only_when_web_is_not_allowed(): void
    {
        $this->setMethods($this->employee, web: false, biometric: true, desktop: true);
        $this->actingAs($this->employee);

        foreach (self::CLOCK_ACTIONS as $action) {
            $this->postJson("/api/time-log/{$action}")->assertForbidden()
                ->assertJsonPath('code', 'web_clock_in_disabled')
                ->assertJsonPath('message', 'Web clock-in is disabled for your account. Please use the biometric terminal or the AsuraTrack desktop app.');
        }
        $this->assertDatabaseCount('time_logs', 0);

        // Reading today's log and history is unaffected.
        $this->getJson('/api/time-log/today')->assertOk();
        $this->getJson('/api/time-log/history')->assertOk();

        // Turning web back on restores the existing behaviour unchanged.
        $this->setMethods($this->employee, web: true, biometric: true, desktop: false);
        $this->postJson('/api/time-log/clock-in')->assertCreated()->assertJsonPath('data.status', 'active');
        $this->postJson('/api/time-log/clock-in')->assertStatus(409);
    }

    public function test_default_users_clock_in_on_the_web_as_before(): void
    {
        $this->actingAs($this->employee)->postJson('/api/time-log/clock-in')->assertCreated()
            ->assertJsonPath('data.status', 'active');
        $this->assertSame(1, TimeLog::where('user_id', $this->employee->id)->count());
    }

    public function test_biometric_punches_need_biometric_ticked(): void
    {
        $punch = fn () => [
            'device_log_id' => (string) Str::uuid(),
            'user_id' => $this->employee->id,
            'date' => '2026-12-12',
            'timestamp' => '2026-12-12T00:02:00Z',
            'log_type' => 'clock_in',
        ];
        Sanctum::actingAs($this->admin, ['external:timekeeping']);

        // Biometric unticked (the default for new users): refused, nothing written.
        $this->postJson('/api/external/time-logs/punch', $punch())->assertForbidden()
            ->assertJsonPath('code', 'biometric_not_allowed');
        $this->assertDatabaseCount('time_logs', 0);

        // Web is irrelevant to the kiosk; only the Biometric tick counts.
        $this->setMethods($this->employee, web: false, biometric: true, desktop: false);
        $this->postJson('/api/external/time-logs/punch', $punch())->assertCreated()->assertJsonPath('result', 'applied');

        $this->assertDatabaseHas('time_logs', ['user_id' => $this->employee->id, 'status' => 'active']);
    }

    public function test_migration_is_reversible(): void
    {
        (require database_path('migrations/2026_12_12_000002_create_user_clock_in_methods_table.php'))->down();

        $this->assertFalse(Schema::hasTable('user_clock_in_methods'));
    }
}
