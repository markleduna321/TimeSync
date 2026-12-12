<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Team;
use App\Models\TrackerSetting;
use App\Models\User;
use App\Services\TrackerSettingService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TrackerSettingsTest extends TestCase
{
    /** MySQL-only raw ALTER statements; the columns they adjust are not needed here. */
    private const SKIPPED_MIGRATIONS = [
        '2026_05_26_025950_add_thirteenth_month_to_payslips_cutoff_type.php',
        '2026_06_05_200001_expand_user_documents_type_enum.php',
        '2026_06_08_000001_add_method_to_payslips_table.php',
    ];

    private const URL = '/api/admin/tracker-settings';

    private User $superAdmin;

    private User $admin;

    private User $manager;

    private User $teamLead;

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
        $this->teamLead = $this->user('team_lead');
        $this->employee = $this->user('employee');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        DB::purge('sqlite');
        parent::tearDown();
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::firstOrCreate(['slug' => $role], ['name' => $role]));

        return $user;
    }

    private function company(array $overrides = []): array
    {
        return ['scope_type' => 'company', ...TrackerSetting::DEFAULTS, ...$overrides];
    }

    public function test_only_admins_can_view_and_change_tracker_settings(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();

        $override = TrackerSetting::create(['scope_type' => 'user', 'scope_id' => $this->employee->id, 'screenshot_blur' => true]);

        foreach ([$this->manager, $this->teamLead, $this->employee] as $user) {
            $this->actingAs($user)->getJson(self::URL)->assertForbidden();
            $this->putJson(self::URL, $this->company(['screenshot_interval_minutes' => 5]))->assertForbidden();
            $this->deleteJson(self::URL."/{$override->id}")->assertForbidden();
            $this->get('/admin/tracker-settings')->assertForbidden();
        }
        $this->assertDatabaseHas('tracker_settings', ['scope_type' => 'company', 'screenshot_interval_minutes' => 10]);
        $this->assertDatabaseHas('tracker_settings', ['id' => $override->id]);

        // The new exclusion leaves managers' existing access through Gate::before untouched.
        $this->actingAs($this->manager)->getJson('/api/teams')->assertOk();

        foreach ([$this->superAdmin, $this->admin] as $user) {
            $this->actingAs($user)->getJson(self::URL)->assertOk()
                ->assertJsonPath('data.company.target_name', 'Company')
                ->assertJsonPath('data.company.screenshot_interval_minutes', 10)
                ->assertJsonPath('data.company.screenshot_blur', false)
                ->assertJsonPath('data.company.multi_monitor_mode', 'active')
                ->assertJsonPath('data.company.idle_threshold_minutes', 5)
                ->assertJsonPath('data.company.auto_pause_minutes', 15)
                ->assertJsonPath('data.company.early_clock_in_minutes', 30)
                ->assertJsonPath('data.overrides.0.target_name', $this->employee->name)
                ->assertJsonPath('data.overrides.0.overridden_fields', ['screenshot_blur']);
        }
    }

    public function test_company_defaults_require_every_valid_field(): void
    {
        $this->actingAs($this->admin);

        $this->putJson(self::URL, ['scope_type' => 'company'])->assertStatus(422)
            ->assertJsonValidationErrors(TrackerSetting::fields());
        $this->putJson(self::URL, $this->company(['screenshot_interval_minutes' => 7]))->assertStatus(422)
            ->assertJsonValidationErrors(['screenshot_interval_minutes' => 'Choose Off, 5, 10, 15 or 30 minutes.']);
        $this->putJson(self::URL, $this->company(['multi_monitor_mode' => 'primary']))->assertStatus(422)
            ->assertJsonValidationErrors('multi_monitor_mode');
        $this->putJson(self::URL, $this->company(['idle_threshold_minutes' => 0]))->assertStatus(422)
            ->assertJsonValidationErrors('idle_threshold_minutes');
        $this->putJson(self::URL, $this->company(['idle_threshold_minutes' => 20, 'auto_pause_minutes' => 10]))->assertStatus(422)
            ->assertJsonValidationErrors(['auto_pause_minutes' => 'cannot be shorter than the idle threshold']);
        $this->putJson(self::URL, $this->company(['scope_id' => $this->employee->id]))->assertStatus(422)
            ->assertJsonValidationErrors('scope_id');

        $this->putJson(self::URL, $this->company(['screenshot_interval_minutes' => 0, 'screenshot_blur' => true]))->assertOk()
            ->assertJsonPath('data.screenshot_interval_minutes', 0)
            ->assertJsonPath('data.screenshot_blur', true);
        $this->assertDatabaseCount('tracker_settings', 1);
    }

    public function test_overrides_need_an_existing_target_and_at_least_one_setting(): void
    {
        $this->actingAs($this->admin);

        $this->putJson(self::URL, ['scope_type' => 'team', 'screenshot_blur' => true])->assertStatus(422)
            ->assertJsonValidationErrors('scope_id');
        $this->putJson(self::URL, ['scope_type' => 'user', 'scope_id' => 99999, 'screenshot_blur' => true])->assertStatus(422)
            ->assertJsonValidationErrors('scope_id');
        $this->putJson(self::URL, ['scope_type' => 'user', 'scope_id' => $this->employee->id])->assertStatus(422)
            ->assertJsonValidationErrors('settings');
        // An inherited idle threshold (5) still bounds an overridden auto-pause.
        $this->putJson(self::URL, ['scope_type' => 'user', 'scope_id' => $this->employee->id, 'auto_pause_minutes' => 3])
            ->assertStatus(422)->assertJsonValidationErrors('auto_pause_minutes');

        $this->putJson(self::URL, ['scope_type' => 'user', 'scope_id' => $this->employee->id, 'screenshot_blur' => true])
            ->assertCreated()
            ->assertJsonPath('data.target_name', $this->employee->name)
            ->assertJsonPath('data.screenshot_interval_minutes', null)
            ->assertJsonPath('data.overridden_fields', ['screenshot_blur']);

        // Saving again for the same target updates the one override; omitted fields go back to inheriting.
        $this->putJson(self::URL, ['scope_type' => 'user', 'scope_id' => $this->employee->id, 'screenshot_interval_minutes' => 5])
            ->assertOk()
            ->assertJsonPath('data.overridden_fields', ['screenshot_interval_minutes']);
        $this->assertDatabaseCount('tracker_settings', 2);
    }

    public function test_settings_resolve_user_then_team_then_company(): void
    {
        $service = app(TrackerSettingService::class);
        $alpha = Team::create(['name' => 'Alpha']);
        $beta = Team::create(['name' => 'Beta']);
        $alpha->members()->attach($this->employee);
        $beta->members()->attach($this->employee);

        $this->assertSame(TrackerSetting::DEFAULTS, $service->resolveForUser($this->employee));

        Carbon::setTestNow('2026-12-12 08:00:00');
        $this->actingAs($this->admin)->putJson(self::URL, ['scope_type' => 'team', 'scope_id' => $alpha->id, 'screenshot_interval_minutes' => 5, 'screenshot_blur' => true])->assertCreated();
        Carbon::setTestNow('2026-12-12 09:00:00');
        $this->putJson(self::URL, ['scope_type' => 'team', 'scope_id' => $beta->id, 'screenshot_interval_minutes' => 30])->assertCreated();
        $this->putJson(self::URL, ['scope_type' => 'user', 'scope_id' => $this->employee->id, 'early_clock_in_minutes' => 0])->assertCreated();

        $resolved = $service->resolveForUser($this->employee);
        $this->assertSame(30, $resolved['screenshot_interval_minutes']); // Beta, updated last, wins the conflict
        $this->assertTrue($resolved['screenshot_blur']);                // only Alpha sets it
        $this->assertSame(0, $resolved['early_clock_in_minutes']);      // user override
        $this->assertSame(5, $resolved['idle_threshold_minutes']);      // company default

        // The overlapping team overrides are flagged for the admin.
        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.overrides.0.target_name', 'Alpha')
            ->assertJsonPath('data.overrides.0.conflicts', ['Beta'])
            ->assertJsonPath('data.overrides.1.conflicts', ['Alpha']);

        // Someone outside both teams only gets the company defaults.
        $this->assertSame(TrackerSetting::DEFAULTS, $service->resolveForUser($this->manager));
    }

    public function test_overrides_for_deleted_targets_are_ignored_and_company_cannot_be_deleted(): void
    {
        $team = Team::create(['name' => 'Gone']);
        $teamOverride = TrackerSetting::create(['scope_type' => 'team', 'scope_id' => $team->id, 'screenshot_blur' => true]);
        $userOverride = TrackerSetting::create(['scope_type' => 'user', 'scope_id' => $this->employee->id, 'screenshot_blur' => true]);
        $team->delete();

        $this->actingAs($this->admin)->getJson(self::URL)->assertOk()
            ->assertJsonCount(1, 'data.overrides')
            ->assertJsonPath('data.overrides.0.id', $userOverride->id);
        $this->assertDatabaseHas('tracker_settings', ['id' => $teamOverride->id]);

        $companyId = TrackerSetting::where('scope_type', 'company')->value('id');
        $this->deleteJson(self::URL."/{$companyId}")->assertStatus(422)->assertJsonValidationErrors('scope_type');
        $this->deleteJson(self::URL."/{$userOverride->id}")->assertNoContent();
        $this->assertDatabaseMissing('tracker_settings', ['id' => $userOverride->id]);
    }

    public function test_migration_is_reversible(): void
    {
        (require database_path('migrations/2026_12_12_000001_create_tracker_settings_table.php'))->down();

        $this->assertFalse(Schema::hasTable('tracker_settings'));
    }
}
