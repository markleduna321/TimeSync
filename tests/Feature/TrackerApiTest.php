<?php

namespace Tests\Feature;

use App\Models\ActivityInterval;
use App\Models\ActivityScreenshot;
use App\Models\AddonPlan;
use App\Models\IdleLog;
use App\Models\Role;
use App\Models\TimeLog;
use App\Models\TimeLogPunch;
use App\Models\TrackerPunchAudit;
use App\Models\TrackerSetting;
use App\Models\User;
use App\Models\UserClockInMethod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TrackerApiTest extends TestCase
{
    /** MySQL-only raw ALTER statements; the columns they adjust are not needed here. */
    private const SKIPPED_MIGRATIONS = [
        '2026_05_26_025950_add_thirteenth_month_to_payslips_cutoff_type.php',
        '2026_06_05_200001_expand_user_documents_type_enum.php',
        '2026_06_08_000001_add_method_to_payslips_table.php',
    ];

    private User $employee;

    private User $other;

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
        config(['filesystems.disks.r2.bucket' => null]);
        AddonPlan::where('code', 'asuratrack')->update(['is_enabled' => true]);

        $this->employee = $this->user('employee', desktop: true);
        $this->other = $this->user('employee', desktop: true);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        DB::purge('sqlite');
        parent::tearDown();
    }

    private function user(string $role, bool $desktop = false, bool $mustChange = false): User
    {
        $user = User::factory()->create(['password' => Hash::make('secret123'), 'must_change_password' => $mustChange]);
        $user->roles()->attach(Role::firstOrCreate(['slug' => $role], ['name' => $role]));
        if ($desktop) {
            UserClockInMethod::create(['user_id' => $user->id, 'allow_web' => true, 'allow_biometric' => true, 'allow_desktop' => true]);
        }

        return $user;
    }

    private function asTracker(User $user): void
    {
        Sanctum::actingAs($user, ['tracker:employee']);
    }

    private function token(User $user, string $device = 'LAPTOP'): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/tracker/auth/token', ['email' => $user->email, 'password' => 'secret123', 'device_name' => $device]);
    }

    private function punch(string $type, string $timestamp, string $date, bool $realtime = false): array
    {
        return ['device_log_id' => (string) Str::uuid(), 'date' => $date, 'timestamp' => $timestamp, 'log_type' => $type, 'is_realtime' => $realtime];
    }

    private function configureR2(): void
    {
        config(['filesystems.disks.r2' => [
            'driver' => 's3', 'key' => 'test-key', 'secret' => 'test-secret', 'region' => 'auto',
            'bucket' => 'shots', 'endpoint' => 'https://acct.r2.cloudflarestorage.com',
            'use_path_style_endpoint' => true, 'key_prefix' => 'tenants/acme',
        ]]);
        Storage::forgetDisk('r2');
    }

    public function test_token_issuance_rules_and_single_session(): void
    {
        $this->token($this->employee)->assertOk(); // warm-up so counts below are explicit
        $this->postJson('/api/tracker/auth/token', ['email' => $this->employee->email, 'password' => 'wrong', 'device_name' => 'X'])
            ->assertStatus(422)->assertJsonValidationErrors('email');

        $this->token($this->user('manager', desktop: true))->assertForbidden()->assertJsonPath('message', 'Only employees can sign in to the AsuraTrack desktop app.');
        $this->token($this->user('employee', desktop: true, mustChange: true))->assertForbidden()
            ->assertJsonPath('message', 'Sign in to the TimeSync web app first to set a permanent password, then try again.');
        $this->token($this->user('employee'))->assertForbidden(); // desktop not ticked (the default)

        // A kiosk token of the same user survives; earlier desktop tokens do not.
        $this->employee->createToken('Lobby Kiosk', ['external:timekeeping']);
        $second = $this->token($this->employee, 'OTHER-PC')->assertOk()->assertJsonPath('user.id', $this->employee->id);
        $abilities = $this->employee->tokens()->pluck('abilities')->map(fn ($a) => $a[0])->sort()->values()->all();
        $this->assertSame(['external:timekeeping', 'tracker:employee'], $abilities);

        // The issued token works, then is revoked on sign-out.
        $plain = $second->json('token');
        $this->withToken($plain)->getJson('/api/tracker/bootstrap')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($plain)->deleteJson('/api/tracker/auth/token')->assertNoContent();
        $this->app['auth']->forgetGuards();
        $this->withToken($plain)->getJson('/api/tracker/bootstrap')->assertUnauthorized();
    }

    public function test_tracker_and_kiosk_tokens_are_kept_apart(): void
    {
        Sanctum::actingAs($this->employee, ['external:timekeeping']);
        $this->getJson('/api/tracker/bootstrap')->assertForbidden();

        $this->asTracker($this->employee);
        $this->postJson('/api/external/time-logs/punch', $this->punch('clock_in', '2026-12-10T00:00:00Z', '2026-12-10') + ['user_id' => $this->other->id])
            ->assertForbidden();

        // A web session (SPA cookie, TransientToken) is not a desktop token either.
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->employee->fresh(), 'web')->withHeader('Referer', 'http://localhost')
            ->getJson('/api/tracker/bootstrap')->assertForbidden()
            ->assertJsonPath('code', 'tracker_token_required');
    }

    public function test_unticking_desktop_app_blocks_an_existing_token(): void
    {
        $this->asTracker($this->employee);
        $this->getJson('/api/tracker/bootstrap')->assertOk()
            ->assertJsonPath('data.user.id', $this->employee->id)
            ->assertJsonPath('data.tracker_settings.screenshot_interval_minutes', 10)
            ->assertJsonPath('data.clock_in_methods.allow_desktop', true)
            ->assertJsonPath('data.has_stale_open_time_log', false)
            ->assertJsonPath('data.app_local_timezone', 'Asia/Manila');

        UserClockInMethod::where('user_id', $this->employee->id)->update(['allow_desktop' => false]);
        $this->getJson('/api/tracker/bootstrap')->assertForbidden()->assertJsonPath('code', 'desktop_clock_in_disabled');
    }

    public function test_bootstrap_flags_an_open_log_older_than_sixteen_hours(): void
    {
        Carbon::setTestNow('2026-12-12 12:00:00');
        TimeLog::create([
            'user_id' => $this->employee->id,
            'date' => '2026-12-10',
            'clock_in' => '2026-12-11 19:59:59',
            'status' => 'active',
        ]);
        $this->asTracker($this->employee);

        $this->getJson('/api/tracker/bootstrap')->assertOk()
            ->assertJsonPath('data.open_time_log', null)
            ->assertJsonPath('data.has_stale_open_time_log', true);
    }

    public function test_bootstrap_returns_an_open_log_inside_the_sixteen_hour_window(): void
    {
        Carbon::setTestNow('2026-12-12 12:00:00');
        TimeLog::create([
            'user_id' => $this->employee->id,
            'date' => '2026-12-12',
            'clock_in' => '2026-12-11 20:00:01',
            'status' => 'active',
        ]);
        $this->asTracker($this->employee);

        $this->getJson('/api/tracker/bootstrap')->assertOk()
            ->assertJsonPath('data.open_time_log.status', 'active')
            ->assertJsonPath('data.has_stale_open_time_log', false);
    }

    public function test_punches_fold_into_the_day_log_including_overnight_shifts(): void
    {
        Carbon::setTestNow('2026-12-11 00:00:00');
        $this->asTracker($this->employee);
        $date = '2026-12-10'; // 22:00–06:00 Manila shift; every punch keeps the shift-start date
        $punches = [
            $this->punch('clock_out', '2026-12-10T22:00:00Z', $date),
            $this->punch('clock_in', '2026-12-10T14:00:00Z', $date),
            $this->punch('break_out', '2026-12-10T18:00:00Z', $date),
            $this->punch('break_in', '2026-12-10T19:00:00Z', $date),
            $this->punch('break_out', '2026-12-10T20:00:00Z', $date),
            $this->punch('break_in', '2026-12-10T20:15:00Z', $date),
        ];

        $this->postJson('/api/tracker/punches', ['punches' => $punches + []] + ['user_id' => $this->other->id])
            ->assertStatus(422)->assertJsonValidationErrors('user_id');

        $this->postJson('/api/tracker/punches', ['punches' => $punches])->assertOk()
            ->assertJsonPath('applied', 6)
            ->assertJsonPath('results.0.log_type', 'clock_in') // processed in time order
            ->assertJsonPath('current_time_log', null);         // shift closed, not today

        $log = TimeLog::where('user_id', $this->employee->id)->sole();
        $this->assertSame($date, $log->date->toDateString());
        $this->assertSame('2026-12-10 14:00:00', $log->clock_in->toDateTimeString());
        $this->assertSame('2026-12-10 18:00:00', $log->lunch_start->toDateTimeString());
        $this->assertSame('2026-12-10 19:00:00', $log->lunch_end->toDateTimeString());
        $this->assertSame('2026-12-10 22:00:00', $log->clock_out->toDateTimeString());
        $this->assertCount(1, $log->breaks);
        $this->assertSame('clocked_out', $log->status);
        $this->assertSame(405, $log->total_worked_minutes); // 480 − 60 lunch − 15 break
        $this->assertSame(6, TimeLogPunch::where('user_id', $this->employee->id)->count());
        $this->assertSame(0, TimeLog::where('user_id', $this->other->id)->count());

        // Retries are skipped; a date that is not the shift-start date is refused per entry.
        $retry = $this->postJson('/api/tracker/punches', ['punches' => [
            ...$punches,
            $this->punch('clock_in', '2026-12-10T14:00:00Z', '2026-12-08'),
        ]])->assertOk()
            ->assertJsonPath('skipped', 6)
            ->assertJsonPath('failed', 1);
        $this->assertSame('invalid_date', collect($retry->json('results'))->firstWhere('status', 'error')['code']);
    }

    public function test_explicit_breaks_remain_separate_from_lunch_and_clock_out_closes_an_open_break(): void
    {
        Carbon::setTestNow('2026-12-10 03:00:00');
        $this->asTracker($this->employee);

        $punches = [
            $this->punch('clock_in', '2026-12-10T00:00:00Z', '2026-12-10'),
            $this->punch('break_start', '2026-12-10T00:30:00Z', '2026-12-10'),
            $this->punch('break_end', '2026-12-10T00:40:00Z', '2026-12-10'),
            $this->punch('lunch_start', '2026-12-10T01:00:00Z', '2026-12-10'),
            $this->punch('lunch_end', '2026-12-10T02:00:00Z', '2026-12-10'),
            $this->punch('break_start', '2026-12-10T02:30:00Z', '2026-12-10'),
            $this->punch('clock_out', '2026-12-10T03:00:00Z', '2026-12-10'),
        ];

        $this->postJson('/api/tracker/punches', ['punches' => $punches])->assertOk()
            ->assertJsonPath('applied', 7);

        $log = TimeLog::where('user_id', $this->employee->id)->sole();
        $this->assertSame('2026-12-10 01:00:00', $log->lunch_start->toDateTimeString());
        $this->assertSame('2026-12-10 02:00:00', $log->lunch_end->toDateTimeString());
        $this->assertCount(2, $log->breaks);
        $this->assertSame('2026-12-10T00:40:00.000000Z', $log->breaks[0]['end']);
        $this->assertSame('2026-12-10T03:00:00.000000Z', $log->breaks[1]['end']);
        $this->assertSame(
            ['break_out', 'break_in', 'break_out', 'break_in', 'break_out'],
            TimeLogPunch::where('user_id', $this->employee->id)
                ->whereIn('log_type', ['break_out', 'break_in'])
                ->orderBy('punched_at')
                ->pluck('log_type')
                ->all()
        );
    }

    public function test_punch_validation_accepts_explicit_types_and_rejects_unknown_types(): void
    {
        $this->asTracker($this->employee);

        $this->postJson('/api/tracker/punches', [
            'punches' => [$this->punch('lunch_start', '2026-12-10T00:00:00Z', '2026-12-10')],
        ])->assertOk()->assertJsonPath('applied', 1);

        $this->postJson('/api/tracker/punches', [
            'punches' => [$this->punch('meal_break', '2026-12-10T00:00:00Z', '2026-12-10')],
        ])->assertUnprocessable()->assertJsonValidationErrors('punches.0.log_type');
    }

    public function test_real_time_clock_skew_is_rejected_and_offline_drift_is_flagged(): void
    {
        Carbon::setTestNow('2026-12-10 01:00:00');
        $this->asTracker($this->employee);

        $this->postJson('/api/tracker/punches', ['punches' => [$this->punch('clock_in', '2026-12-10T00:55:00Z', '2026-12-10', realtime: true)]])
            ->assertOk()->assertJsonPath('failed', 1)->assertJsonPath('results.0.code', 'clock_skew');
        $this->assertSame(0, TimeLogPunch::count());

        $this->postJson('/api/tracker/punches', ['punches' => [$this->punch('clock_in', '2026-12-10T00:59:30Z', '2026-12-10', realtime: true)]])
            ->assertOk()->assertJsonPath('results.0.flagged', false)
            ->assertJsonPath('current_time_log.status', 'active');

        // Offline punch sent from a computer whose clock is 10 minutes fast.
        $this->postJson('/api/tracker/punches', [
            'client_time' => '2026-12-10T01:10:00Z',
            'punches' => [$this->punch('break_out', '2026-12-10T00:40:00Z', '2026-12-10')],
        ])->assertOk()->assertJsonPath('results.0.flagged', true);

        $this->assertSame(1, TrackerPunchAudit::where('flagged', true)->count());
        $this->assertSame(600, TrackerPunchAudit::where('flagged', true)->value('skew_seconds'));

        $log = TimeLog::where('user_id', $this->employee->id)->sole();
        // The drawer is an internal (web session) route.
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->employee->fresh(), 'web')->withHeader('Referer', 'http://localhost')
            ->getJson("/api/time-logs/{$log->id}/work-activity")->assertOk()->assertJsonPath('data.flagged_punches', 1);
    }

    public function test_activity_and_idle_batches_skip_duplicates_and_link_the_time_log(): void
    {
        Carbon::setTestNow('2026-12-10 03:00:00');
        $log = TimeLog::create(['user_id' => $this->employee->id, 'date' => '2026-12-10', 'clock_in' => '2026-12-10 00:00:00', 'status' => 'active']);
        $this->asTracker($this->employee);

        $intervals = collect(range(0, 2))->map(fn ($i) => [
            'client_uuid' => (string) Str::uuid(), 'date' => '2026-12-10', 'recorded_at' => "2026-12-10T01:0{$i}:00Z",
            'keyboard_count' => 40, 'mouse_count' => 20, 'activity_percent' => 75, 'active_app' => 'Chrome', 'window_title' => 'TimeSync', 'is_idle' => false,
        ])->all();

        $this->postJson('/api/tracker/activity/batch', ['intervals' => [['user_id' => $this->other->id] + $intervals[0]]])
            ->assertStatus(422)->assertJsonValidationErrors('intervals.0.user_id');
        $this->postJson('/api/tracker/activity/batch', ['intervals' => $intervals])->assertOk()
            ->assertJsonPath('accepted', 3)->assertJsonPath('skipped', 0)
            ->assertJsonPath('current_time_log.status', 'active');
        $this->postJson('/api/tracker/activity/batch', ['intervals' => $intervals])->assertOk()->assertJsonPath('accepted', 0)->assertJsonPath('skipped', 3);
        $this->assertSame(3, ActivityInterval::where('time_log_id', $log->id)->where('user_id', $this->employee->id)->count());

        $idle = ['client_uuid' => (string) Str::uuid(), 'date' => '2026-12-10', 'started_at' => '2026-12-10T02:00:00Z',
            'ended_at' => '2026-12-10T02:12:00Z', 'duration_minutes' => 12, 'resolution' => 'resumed', 'note' => 'Phone call'];
        $this->postJson('/api/tracker/idle-logs', ['idle_logs' => [['ended_at' => '2026-12-10T01:00:00Z'] + $idle]])
            ->assertStatus(422)->assertJsonValidationErrors('idle_logs.0.ended_at');
        $this->postJson('/api/tracker/idle-logs', ['idle_logs' => [$idle]])->assertOk()->assertJsonPath('accepted', 1);
        $this->postJson('/api/tracker/idle-logs', ['idle_logs' => [$idle]])->assertOk()->assertJsonPath('skipped', 1);
        $this->assertDatabaseHas('idle_logs', ['user_id' => $this->employee->id, 'time_log_id' => $log->id, 'note' => 'Phone call']);
        $this->assertSame('active', $log->fresh()->status); // monitoring data never changes the time log
    }

    public function test_screenshot_presign_and_confirm(): void
    {
        $this->asTracker($this->employee);
        $body = ['client_uuid' => $uuid = (string) Str::uuid(), 'date' => '2026-12-10', 'captured_at' => '2026-12-10T01:10:00Z',
            'screen_index' => 0, 'mime_type' => 'image/webp', 'is_blurred' => true, 'activity_percent' => 70];

        $this->postJson('/api/tracker/screenshots/presign', $body)->assertStatus(503);

        $this->configureR2();
        TrackerSetting::where('scope_type', 'company')->update(['screenshot_interval_minutes' => 0]);
        $this->postJson('/api/tracker/screenshots/presign', $body)->assertStatus(422);
        TrackerSetting::where('scope_type', 'company')->update(['screenshot_interval_minutes' => 10]);

        $this->postJson('/api/tracker/screenshots/presign', $body + ['storage_key' => 'evil/key.webp'])->assertStatus(422);
        $response = $this->postJson('/api/tracker/screenshots/presign', $body)->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.upload_headers', ['Content-Type' => 'image/webp']);
        $key = "tenants/acme/screenshots/{$this->employee->id}/2026-12-10/{$uuid}.webp";
        $this->assertStringContainsString("/shots/{$key}", $response->json('data.upload_url'));
        $this->assertStringContainsString('X-Amz-Signature=', $response->json('data.upload_url'));
        $this->assertStringNotContainsString('storage_key', $response->getContent());
        $id = $response->json('data.screenshot_id');

        // Retrying presign returns the same row; another employee cannot reuse the uuid.
        $this->postJson('/api/tracker/screenshots/presign', $body)->assertOk()->assertJsonPath('data.screenshot_id', $id);
        $this->asTracker($this->other);
        $this->postJson('/api/tracker/screenshots/presign', $body)->assertStatus(422)->assertJsonValidationErrors('client_uuid');
        $this->postJson('/api/tracker/screenshots/confirm', ['screenshot_id' => $id])->assertNotFound();

        Storage::fake('r2');
        $this->asTracker($this->employee);
        $this->postJson('/api/tracker/screenshots/confirm', ['screenshot_id' => $id])->assertStatus(422);
        Storage::disk('r2')->put($key, str_repeat('x', 2048));
        $this->postJson('/api/tracker/screenshots/confirm', ['screenshot_id' => $id])->assertOk()->assertJsonPath('data.status', 'uploaded');
        $this->assertDatabaseHas('activity_screenshots', ['id' => $id, 'status' => 'uploaded', 'file_size_bytes' => 2048, 'storage_key' => $key]);
        $this->assertSame(1, ActivityScreenshot::count());
    }

    public function test_migration_is_reversible(): void
    {
        (require database_path('migrations/2026_12_12_000006_create_tracker_punch_audits_table.php'))->down();

        $this->assertFalse(Schema::hasTable('tracker_punch_audits'));
        $this->assertTrue(Schema::hasTable('time_log_punches'));
    }
}
