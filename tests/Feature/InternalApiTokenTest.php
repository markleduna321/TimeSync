<?php

namespace Tests\Feature;

use App\Models\AddonPlan;
use App\Models\Role;
use App\Models\User;
use App\Models\UserClockInMethod;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Bearer tokens only work on their own API; internal /api/* routes are for the web session. */
class InternalApiTokenTest extends TestCase
{
    /** MySQL-only raw ALTER statements; the columns they adjust are not needed here. */
    private const SKIPPED_MIGRATIONS = [
        '2026_05_26_025950_add_thirteenth_month_to_payslips_cutoff_type.php',
        '2026_06_05_200001_expand_user_documents_type_enum.php',
        '2026_06_08_000001_add_method_to_payslips_table.php',
    ];

    private const INTERNAL = ['/api/user', '/api/payslips', '/api/admin/users', '/api/time-log/today'];

    private User $admin;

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
        $this->employee = $this->user('employee');
        UserClockInMethod::create(['user_id' => $this->employee->id, 'allow_web' => true, 'allow_biometric' => true, 'allow_desktop' => true]);
        AddonPlan::where('code', 'asuratrack')->update(['is_enabled' => true]);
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

    private function bearer(string $token, string $method, string $uri): \Illuminate\Testing\TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->json($method, $uri);
    }

    public function test_kiosk_and_desktop_tokens_are_refused_on_internal_routes(): void
    {
        // A kiosk token for an admin account must not reach admin endpoints.
        $kiosk = $this->postJson('/api/external/auth/token', ['email' => $this->admin->email, 'password' => 'secret123', 'device_name' => 'Lobby'])
            ->assertOk()->json('token');
        $desktop = $this->postJson('/api/tracker/auth/token', ['email' => $this->employee->email, 'password' => 'secret123', 'device_name' => 'PC'])
            ->assertOk()->json('token');

        foreach ([$kiosk, $desktop] as $token) {
            foreach (self::INTERNAL as $uri) {
                $this->bearer($token, 'GET', $uri)->assertForbidden()->assertJsonPath('code', 'api_token_not_allowed');
            }
            $this->bearer($token, 'POST', '/api/time-log/clock-in')->assertForbidden();
        }
        $this->assertDatabaseCount('time_logs', 0);

        // Each token still works on its own API.
        $this->bearer($kiosk, 'GET', '/api/external/users')->assertOk();
        $this->bearer($desktop, 'GET', '/api/tracker/bootstrap')->assertOk();
    }

    public function test_the_web_session_is_unaffected(): void
    {
        $this->actingAs($this->admin, 'web')->withHeader('Referer', 'http://localhost');

        $this->getJson('/api/user')->assertOk();
        $this->getJson('/api/admin/users')->assertOk();
    }

    public function test_web_clock_in_still_works_with_a_session(): void
    {
        $this->actingAs($this->employee, 'web')->withHeader('Referer', 'http://localhost')
            ->postJson('/api/time-log/clock-in')->assertCreated();
    }
}
