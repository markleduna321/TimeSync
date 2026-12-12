<?php

namespace Tests\Feature;

use App\Models\ActivityInterval;
use App\Models\ActivityScreenshot;
use App\Models\IdleLog;
use App\Models\Role;
use App\Models\Team;
use App\Models\TimeLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class WorkActivityTest extends TestCase
{
    /** MySQL-only raw ALTER statements; the columns they adjust are not needed here. */
    private const SKIPPED_MIGRATIONS = [
        '2026_05_26_025950_add_thirteenth_month_to_payslips_cutoff_type.php',
        '2026_06_05_200001_expand_user_documents_type_enum.php',
        '2026_06_08_000001_add_method_to_payslips_table.php',
    ];

    private const DATE = '2026-12-10';

    private User $superAdmin;

    private User $admin;

    private User $manager;

    private User $otherManager;

    private User $teamLead;

    private User $alice;

    private User $bob;

    private TimeLog $log;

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
        $this->otherManager = $this->user('manager');
        $this->teamLead = $this->user('team_lead');
        $this->alice = $this->user('employee');
        $this->bob = $this->user('employee');

        Team::create(['name' => 'Alpha', 'manager_id' => $this->manager->id, 'leader_id' => $this->teamLead->id])
            ->members()->attach($this->alice->id);

        $this->log = $this->timeLog($this->alice);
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

    private function timeLog(User $user): TimeLog
    {
        return TimeLog::create([
            'user_id' => $user->id, 'date' => self::DATE,
            'clock_in' => self::DATE.' 00:00:00', 'clock_out' => self::DATE.' 09:00:00', 'status' => 'clocked_out',
        ]);
    }

    private function url(TimeLog $log): string
    {
        return "/api/time-logs/{$log->id}/work-activity";
    }

    private function interval(string $utc, int $percent, ?string $app, ?int $timeLogId = null): void
    {
        ActivityInterval::create([
            'client_uuid' => (string) Str::uuid(), 'user_id' => $this->alice->id, 'time_log_id' => $timeLogId ?? $this->log->id,
            'date' => self::DATE, 'recorded_at' => self::DATE." {$utc}", 'activity_percent' => $percent, 'active_app' => $app,
        ]);
    }

    private function screenshot(string $status, int $screen = 0): ActivityScreenshot
    {
        return ActivityScreenshot::create([
            'client_uuid' => $uuid = (string) Str::uuid(), 'user_id' => $this->alice->id, 'time_log_id' => $this->log->id,
            'date' => self::DATE, 'captured_at' => self::DATE.' 01:10:00', 'screen_index' => $screen,
            'storage_key' => "tenants/test/screenshots/{$this->alice->id}/".self::DATE."/{$uuid}.webp",
            'mime_type' => 'image/webp', 'is_blurred' => true, 'activity_percent' => 70, 'status' => $status,
        ]);
    }

    private function configureR2(): void
    {
        config(['filesystems.disks.r2' => [
            'driver' => 's3', 'key' => 'k', 'secret' => 's', 'region' => 'auto',
            'bucket' => 'shots', 'endpoint' => 'https://example.r2.cloudflarestorage.com', 'use_path_style_endpoint' => true,
        ]]);
        Storage::fake('r2');
        Storage::disk('r2')->buildTemporaryUrlsUsing(
            fn ($path, $expiration) => 'https://signed.example/'.$path.'?expires='.$expiration->getTimestamp()
        );
    }

    public function test_only_people_who_may_see_the_employee_can_open_their_day(): void
    {
        $this->getJson($this->url($this->log))->assertUnauthorized();

        foreach ([$this->alice, $this->manager, $this->teamLead, $this->admin, $this->superAdmin] as $viewer) {
            $this->actingAs($viewer)->getJson($this->url($this->log))->assertOk()
                ->assertJsonPath('data.time_log.id', $this->log->id);
        }
        foreach ([$this->bob, $this->otherManager] as $viewer) {
            $this->actingAs($viewer)->getJson($this->url($this->log))->assertForbidden();
        }

        // Admins cannot open a super admin's day; super admins can.
        $superLog = $this->timeLog($this->superAdmin);
        $this->actingAs($this->admin)->getJson($this->url($superLog))->assertForbidden();
        $this->actingAs($this->superAdmin)->getJson($this->url($superLog))->assertOk();
    }

    public function test_hourly_activity_uses_local_time_and_top_apps_are_capped(): void
    {
        // 00:xx UTC = 08:xx Manila; 01:xx UTC = 09:xx Manila.
        $this->interval('00:00:00', 80, 'Chrome');
        $this->interval('00:01:00', 60, 'Chrome');
        $this->interval('01:00:00', 40, 'Excel');
        foreach (['Slack', 'Zoom', 'Outlook', 'Teams', 'Notepad'] as $i => $app) {
            $this->interval(sprintf('01:%02d:00', $i + 1), 40, $app);
        }

        $this->actingAs($this->alice)->getJson($this->url($this->log))->assertOk()
            ->assertJsonPath('data.hourly.0', ['hour' => '08:00', 'minutes' => 2, 'activity_percent' => 70])
            ->assertJsonPath('data.hourly.1', ['hour' => '09:00', 'minutes' => 6, 'activity_percent' => 40])
            ->assertJsonPath('data.tracked_minutes', 8)
            ->assertJsonPath('data.overall_activity_percent', 47.5)
            ->assertJsonCount(5, 'data.top_apps')
            ->assertJsonPath('data.top_apps.0', ['app' => 'Chrome', 'minutes' => 2, 'percent' => 25]);
    }

    public function test_rows_synced_before_the_time_log_existed_are_matched_by_user_and_date(): void
    {
        ActivityInterval::create([
            'client_uuid' => (string) Str::uuid(), 'user_id' => $this->alice->id, 'time_log_id' => null,
            'date' => self::DATE, 'recorded_at' => self::DATE.' 02:00:00', 'activity_percent' => 90,
        ]);
        IdleLog::create([
            'client_uuid' => (string) Str::uuid(), 'user_id' => $this->alice->id, 'time_log_id' => null, 'date' => self::DATE,
            'started_at' => self::DATE.' 03:00:00', 'ended_at' => self::DATE.' 03:10:00', 'duration_minutes' => 10, 'resolution' => 'resumed',
        ]);
        // Another day's unlinked data must not leak in.
        ActivityInterval::create([
            'client_uuid' => (string) Str::uuid(), 'user_id' => $this->alice->id, 'time_log_id' => null,
            'date' => '2026-12-11', 'recorded_at' => '2026-12-11 02:00:00', 'activity_percent' => 10,
        ]);

        $this->actingAs($this->alice)->getJson($this->url($this->log))->assertOk()
            ->assertJsonPath('data.tracked_minutes', 1)
            ->assertJsonPath('data.overall_activity_percent', 90)
            ->assertJsonPath('data.idle_blocks.0.duration_minutes', 10);
    }

    public function test_only_uploaded_screenshots_are_returned_with_signed_urls(): void
    {
        $this->configureR2();
        $uploaded = $this->screenshot('uploaded');
        $second = $this->screenshot('uploaded', screen: 1);
        $this->screenshot('pending');
        $this->screenshot('failed');

        $response = $this->actingAs($this->manager)->getJson($this->url($this->log))->assertOk()
            ->assertJsonPath('data.screenshots_available', true)
            ->assertJsonCount(2, 'data.screenshots')
            ->assertJsonPath('data.screenshots.0.id', $uploaded->id)
            ->assertJsonPath('data.screenshots.0.is_blurred', true)
            ->assertJsonPath('data.screenshots.1.screen_index', 1);

        $url = $response->json('data.screenshots.0.url');
        $this->assertStringStartsWith('https://signed.example/'.$uploaded->storage_key, $url);
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        $this->assertEqualsWithDelta(now()->addMinutes(15)->getTimestamp(), (int) $query['expires'], 5);
        // The storage key itself is never exposed.
        $this->assertArrayNotHasKey('storage_key', $response->json('data.screenshots.0'));
        $this->assertNotNull($second->fresh());
    }

    public function test_screenshots_are_reported_unavailable_without_r2_and_nothing_is_written(): void
    {
        config(['filesystems.disks.r2.bucket' => null]);
        $this->screenshot('uploaded');
        $before = DB::table('time_logs')->get()->toArray();

        $this->actingAs($this->alice)->getJson($this->url($this->log))->assertOk()
            ->assertJsonPath('data.screenshots_available', false)
            ->assertJsonCount(0, 'data.screenshots')
            ->assertJsonPath('data.overall_activity_percent', null)
            ->assertJsonPath('data.time_log.total_worked_minutes', 540);

        $this->assertEquals($before, DB::table('time_logs')->get()->toArray());
    }
}
