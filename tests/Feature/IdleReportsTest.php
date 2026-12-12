<?php

namespace Tests\Feature;

use App\Models\ActivityInterval;
use App\Models\Department;
use App\Models\IdleLog;
use App\Models\Role;
use App\Models\Team;
use App\Models\TimeLog;
use App\Models\User;
use Database\Seeders\TrackerDemoSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class IdleReportsTest extends TestCase
{
    /** MySQL-only raw ALTER statements; the columns they adjust are not needed here. */
    private const SKIPPED_MIGRATIONS = [
        '2026_05_26_025950_add_thirteenth_month_to_payslips_cutoff_type.php',
        '2026_06_05_200001_expand_user_documents_type_enum.php',
        '2026_06_08_000001_add_method_to_payslips_table.php',
    ];

    private const RANGE = ['date_from' => '2026-12-01', 'date_to' => '2026-12-31'];

    private User $superAdmin;

    private User $admin;

    private User $manager;

    private User $teamLead;

    private User $alice;

    private User $bob;

    private User $carol;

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

        $this->superAdmin = $this->user('super_admin', 'Sam');
        $this->admin = $this->user('admin', 'Ada');
        $this->manager = $this->user('manager', 'Mia');
        $this->teamLead = $this->user('team_lead', 'Leo');
        $this->alice = $this->user('employee', 'Alice');
        $this->bob = $this->user('employee', 'Bob');
        $this->carol = $this->user('employee', 'Carol');

        // Mia manages Alpha (Alice, Bob); Leo leads Beta (Carol).
        Team::create(['name' => 'Alpha', 'manager_id' => $this->manager->id])->members()->attach([$this->alice->id, $this->bob->id]);
        Team::create(['name' => 'Beta', 'leader_id' => $this->teamLead->id])->members()->attach([$this->carol->id]);
    }

    protected function tearDown(): void
    {
        DB::purge('sqlite');
        parent::tearDown();
    }

    private function user(string $role, string $first): User
    {
        $user = User::factory()->create(['first_name' => $first, 'last_name' => 'Test']);
        $user->roles()->attach(Role::firstOrCreate(['slug' => $role], ['name' => $role]));

        return $user;
    }

    /** 08:00–17:00 Manila (00:00–09:00 UTC) with a 60-minute lunch → 480 worked minutes. */
    private function timeLog(User $user, string $date): TimeLog
    {
        return TimeLog::create([
            'user_id' => $user->id,
            'date' => $date,
            'clock_in' => "{$date} 00:00:00",
            'lunch_start' => "{$date} 04:00:00",
            'lunch_end' => "{$date} 05:00:00",
            'clock_out' => "{$date} 09:00:00",
            'status' => 'clocked_out',
        ]);
    }

    private function idle(User $user, string $date, int $minutes, string $resolution = 'resumed', ?string $note = null, string $at = '02:00:00'): IdleLog
    {
        $start = \Carbon\Carbon::parse("{$date} {$at}");

        return IdleLog::create([
            'client_uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'date' => $date,
            'started_at' => $start,
            'ended_at' => $start->copy()->addMinutes($minutes),
            'duration_minutes' => $minutes,
            'resolution' => $resolution,
            'note' => $note,
        ]);
    }

    private function activity(User $user, string $date, int $percent): void
    {
        ActivityInterval::create([
            'client_uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'date' => $date,
            'recorded_at' => "{$date} 01:00:00",
            'activity_percent' => $percent,
        ]);
    }

    private function names(array $json): array
    {
        return collect($json['data'])->pluck('employee_name')->unique()->sort()->values()->all();
    }

    private function seedEveryone(): void
    {
        foreach ([$this->superAdmin, $this->admin, $this->manager, $this->teamLead, $this->alice, $this->bob, $this->carol] as $user) {
            $this->idle($user, '2026-12-10', 10);
        }
    }

    public function test_rows_are_limited_by_role(): void
    {
        $this->seedEveryone();
        $url = '/api/idle-reports?'.http_build_query(self::RANGE);

        $this->getJson($url)->assertUnauthorized();

        $everyone = ['Ada Test', 'Alice Test', 'Bob Test', 'Carol Test', 'Leo Test', 'Mia Test', 'Sam Test'];
        $this->assertSame($everyone, $this->names($this->actingAs($this->superAdmin)->getJson($url)->assertOk()->json()));
        // Admins do not see super admins (same as the timesheet employee list).
        $this->assertSame(array_values(array_diff($everyone, ['Sam Test'])), $this->names($this->actingAs($this->admin)->getJson($url)->json()));
        $this->assertSame(['Alice Test', 'Bob Test', 'Mia Test'], $this->names($this->actingAs($this->manager)->getJson($url)->json()));
        $this->assertSame(['Carol Test', 'Leo Test'], $this->names($this->actingAs($this->teamLead)->getJson($url)->json()));

        // Employees only ever see themselves, whatever filter they send.
        $this->assertSame(['Alice Test'], $this->names($this->actingAs($this->alice)->getJson($url.'&user_id='.$this->bob->id)->json()));
        // A manager cannot reach outside their teams by filtering.
        $this->actingAs($this->manager)->getJson($url.'&user_id='.$this->carol->id)->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_row_totals_percentages_blocks_and_kpis(): void
    {
        $this->timeLog($this->alice, '2026-12-10');
        $this->idle($this->alice, '2026-12-10', 24, 'resumed', 'Phone call', '02:00:00');
        $this->idle($this->alice, '2026-12-10', 24, 'auto_paused', null, '07:00:00');
        $this->activity($this->alice, '2026-12-10', 80);
        $this->activity($this->alice, '2026-12-10', 61);
        // No time log that day: idle % cannot be computed.
        $this->idle($this->bob, '2026-12-11', 30, 'switched_to_break');

        $response = $this->actingAs($this->admin)->getJson('/api/idle-reports?'.http_build_query(self::RANGE))->assertOk();

        $response->assertJsonPath('data.0.employee_name', 'Bob Test')   // newest date first
            ->assertJsonPath('data.0.worked_minutes', null)
            ->assertJsonPath('data.0.idle_percent', null)
            ->assertJsonPath('data.1.employee_name', 'Alice Test')
            ->assertJsonPath('data.1.worked_minutes', 480)
            ->assertJsonPath('data.1.total_idle_minutes', 48)
            ->assertJsonPath('data.1.idle_percent', 10)
            ->assertJsonPath('data.1.avg_activity_percent', 70.5)
            ->assertJsonPath('data.1.block_count', 2)
            ->assertJsonPath('data.1.blocks.0.resolution', 'resumed')
            ->assertJsonPath('data.1.blocks.0.note', 'Phone call')
            ->assertJsonPath('data.1.blocks.0.started_at', '2026-12-10T02:00:00.000000Z')
            ->assertJsonPath('data.1.blocks.1.resolution', 'auto_paused')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.kpis.total_idle_hours', 1.3)   // 78 min
            ->assertJsonPath('meta.kpis.avg_idle_percent', 10)    // only days with a time log
            ->assertJsonPath('meta.kpis.auto_paused_count', 1);
        $this->assertArrayHasKey('links', $response->json());
    }

    public function test_filters_and_pagination(): void
    {
        $dept = Department::create(['name' => 'Ops', 'code' => 'OPS']);
        $this->carol->update(['department_id' => $dept->id]);
        $this->idle($this->alice, '2026-12-10', 10, 'resumed');
        $this->idle($this->alice, '2026-12-10', 10, 'auto_paused', null, '05:30:00');
        $this->idle($this->bob, '2026-12-10', 10, 'resumed');
        $this->idle($this->carol, '2026-12-10', 10, 'switched_to_break');
        $this->idle($this->carol, '2026-11-30', 10, 'resumed'); // outside the range
        $this->actingAs($this->admin);
        $base = '/api/idle-reports?'.http_build_query(self::RANGE);

        // Resolution keeps days with a matching block; totals still cover the whole day.
        $this->getJson($base.'&resolution=auto_paused')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.employee_name', 'Alice Test')
            ->assertJsonPath('data.0.total_idle_minutes', 20);
        $team = Team::where('name', 'Alpha')->first();
        $this->assertSame(['Alice Test', 'Bob Test'], $this->names($this->getJson($base.'&team_id='.$team->id)->json()));
        $this->assertSame(['Carol Test'], $this->names($this->getJson($base.'&department_id='.$dept->id)->json()));

        // 21 employee-days → two pages; KPIs cover all of them.
        foreach (range(1, 18) as $day) {
            $this->idle($this->bob, sprintf('2026-12-%02d', $day + 11), 5);
        }
        $this->getJson($base)->assertJsonCount(20, 'data')
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.kpis.days', 21);
        $this->getJson($base.'&page=2')->assertJsonCount(1, 'data');
    }

    public function test_date_range_is_validated(): void
    {
        $this->actingAs($this->admin);

        $this->getJson('/api/idle-reports')->assertStatus(422)->assertJsonValidationErrors(['date_from', 'date_to']);
        $this->getJson('/api/idle-reports?date_from=2026-12-10&date_to=2026-12-01')->assertStatus(422)->assertJsonValidationErrors('date_to');
        $this->getJson('/api/idle-reports?date_from=2026-01-01&date_to=2026-12-31')->assertStatus(422)
            ->assertJsonValidationErrors(['date_to' => '93 days or fewer']);
        $this->getJson('/api/idle-reports?'.http_build_query(self::RANGE + ['resolution' => 'asleep']))->assertStatus(422)
            ->assertJsonValidationErrors('resolution');
    }

    public function test_export_returns_every_row_with_blocks_and_has_a_cap(): void
    {
        foreach (range(1, 25) as $day) {
            $this->idle($this->alice, sprintf('2026-12-%02d', $day), 5);
        }
        $url = '/api/idle-reports/export?'.http_build_query(self::RANGE);

        $this->actingAs($this->alice)->getJson($url)->assertOk()
            ->assertJsonCount(25, 'data')
            ->assertJsonPath('data.0.blocks.0.duration_minutes', 5);

        $rows = collect(range(1, 5000))->map(fn ($i) => [
            'client_uuid' => (string) Str::uuid(), 'user_id' => $this->alice->id, 'date' => '2026-12-26',
            'started_at' => '2026-12-26 01:00:00', 'ended_at' => '2026-12-26 01:05:00',
            'duration_minutes' => 5, 'resolution' => 'resumed',
        ]);
        foreach ($rows->chunk(500) as $chunk) {
            DB::table('idle_logs')->insert($chunk->all());
        }
        $this->getJson($url)->assertStatus(422)->assertJsonValidationErrors(['date_to' => 'more than 5,000 idle blocks']);
    }

    public function test_demo_seeder_never_touches_time_logs(): void
    {
        $date = now()->subDays(2)->toDateString();
        $log = $this->timeLog($this->alice, $date);
        $before = DB::table('time_logs')->get()->toArray();

        $this->seed(TrackerDemoSeeder::class);
        $this->seed(TrackerDemoSeeder::class); // re-run is skipped for days that already have data

        $this->assertEquals($before, DB::table('time_logs')->get()->toArray());
        $intervals = ActivityInterval::where('time_log_id', $log->id)->count();
        $this->assertSame(480, $intervals); // one per worked minute, lunch excluded
        $this->assertSame(0, ActivityInterval::where('user_id', '!=', $this->alice->id)->count());
    }

    public function test_migrations_are_reversible(): void
    {
        foreach (['000005_create_activity_screenshots', '000004_create_idle_logs', '000003_create_activity_intervals'] as $name) {
            (require database_path("migrations/2026_12_12_{$name}_table.php"))->down();
        }

        foreach (['activity_screenshots', 'idle_logs', 'activity_intervals'] as $table) {
            $this->assertFalse(Schema::hasTable($table));
        }
        $this->assertTrue(Schema::hasTable('time_logs'));
    }
}
