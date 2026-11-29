<?php

namespace Tests\Feature;

use App\Models\Holiday;
use App\Models\HolidayCountry;
use App\Models\LeaveCredit;
use App\Models\LeaveType;
use App\Models\Role;
use App\Models\Schedule;
use App\Models\TimeLog;
use App\Models\User;
use App\Notifications\HolidayAddedNotification;
use App\Services\HolidayService;
use App\Services\PayslipComputationService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Period under test: 1–15 June 2026, Mon–Fri schedule = 11 scheduled days.
 * Daily rate is 1,000 (22,000 / 22). Every employee worked only on 3 June.
 *
 *   3 Jun (Wed)  US regular                     — worked
 *   9 Jun (Tue)  local regular
 *  11 Jun (Thu)  local special  + US regular    — collision: regular wins
 *  12 Jun (Fri)  local regular  + US regular    — collision: tie goes to local
 */
class HolidayResolutionTest extends TestCase
{
    /** MySQL-only raw ALTER statements; the columns they adjust are not needed here. */
    private const SKIPPED_MIGRATIONS = [
        '2026_05_26_025950_add_thirteenth_month_to_payslips_cutoff_type.php',
        '2026_06_05_200001_expand_user_documents_type_enum.php',
        '2026_06_08_000001_add_method_to_payslips_table.php',
    ];

    private User $admin;

    private User $local;

    private User $international;

    private User $both;

    private User $neither;

    private HolidayCountry $us;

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
        Notification::fake();

        $this->us = HolidayCountry::create(['code' => 'US', 'name' => 'United States']);
        $this->admin = $this->user('admin');
        $this->local = $this->employee();
        $this->international = $this->employee(local: false, country: $this->us);
        $this->both = $this->employee(country: $this->us);
        $this->neither = $this->employee(local: false);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        DB::purge('sqlite');
        parent::tearDown();
    }

    private function user(string $role): User
    {
        $user = User::factory()->create(['monthly_salary' => 22000]);
        $user->roles()->attach(Role::firstOrCreate(['slug' => $role], ['name' => $role]));

        return $user;
    }

    private function employee(bool $local = true, ?HolidayCountry $country = null): User
    {
        $user = $this->user('employee');
        $user->forceFill([
            'holiday_local_enabled' => $local,
            'holiday_international_enabled' => (bool) $country,
            'holiday_country_id' => $country?->id,
        ])->save();
        Schedule::create([
            'user_id' => $user->id,
            'work_days' => ['Mon', 'Tue', 'Wed', 'Thu', 'Fri'],
            'shift_start' => '08:00',
            'shift_end' => '17:00',
        ]);
        // 08:00–17:00 Asia/Manila on 3 June, stored in UTC.
        TimeLog::create([
            'user_id' => $user->id,
            'date' => '2026-06-03',
            'clock_in' => '2026-06-03 00:00:00',
            'clock_out' => '2026-06-03 09:00:00',
        ]);

        return $user->fresh();
    }

    private function localHolidays(): void
    {
        Holiday::create(['date' => '2026-06-09', 'name' => 'Local Regular', 'type' => 'regular']);
        Holiday::create(['date' => '2026-06-11', 'name' => 'Local Special', 'type' => 'special']);
        Holiday::create(['date' => '2026-06-12', 'name' => 'Independence Day', 'type' => 'regular']);
    }

    private function internationalHolidays(): void
    {
        foreach (['2026-06-03' => 'US Memorial', '2026-06-11' => 'US Regular', '2026-06-12' => 'US Flag Day'] as $date => $name) {
            Holiday::create(['date' => $date, 'name' => $name, 'type' => 'regular', 'holiday_country_id' => $this->us->id]);
        }
        // Another country's holiday must never leak into anyone's calendar here.
        $japan = HolidayCountry::create(['code' => 'JP', 'name' => 'Japan']);
        Holiday::create(['date' => '2026-06-08', 'name' => 'JP Holiday', 'type' => 'regular', 'holiday_country_id' => $japan->id]);
    }

    private function payslip(User $employee): array
    {
        $result = app(PayslipComputationService::class)->compute(
            $employee->fresh(), Carbon::parse('2026-06-01'), Carbon::parse('2026-06-15')
        );
        $summary = $result['summary'];

        return [
            'days_worked' => (float) $summary['days_worked'],
            'days_absent' => (float) $summary['days_absent'],
            'holiday_days' => $summary['holiday_days'],
            'holiday_days_worked' => $summary['holiday_days_worked'],
            'holiday_pay' => (float) (collect($result['earnings'])->firstWhere('code', 'HOLIDAY_PAY')['amount'] ?? 0.0),
        ];
    }

    public function test_each_user_resolves_only_their_own_calendars(): void
    {
        $this->localHolidays();
        $this->internationalHolidays();
        $service = app(HolidayService::class);
        $dates = fn (User $user) => $service->forUser($user, '2026-06-01', '2026-06-15')->keys()->sort()->values()->all();

        $this->assertSame(['2026-06-09', '2026-06-11', '2026-06-12'], $dates($this->local));
        $this->assertSame(['2026-06-03', '2026-06-11', '2026-06-12'], $dates($this->international));
        $this->assertSame(['2026-06-03', '2026-06-09', '2026-06-11', '2026-06-12'], $dates($this->both));
        $this->assertSame([], $dates($this->neither));

        // Collisions: a regular holiday beats a special one; local wins a tie.
        $resolved = $service->forUser($this->both, '2026-06-01', '2026-06-15');
        $this->assertSame('US Regular', $resolved['2026-06-11']->name);
        $this->assertSame('Independence Day', $resolved['2026-06-12']->name);

        // A partially selected model must not silently fall back to "local only".
        $partial = User::query()->select(['id', 'monthly_salary'])->find($this->international->id);
        $this->assertSame(['2026-06-03', '2026-06-11', '2026-06-12'], $dates($partial));

        $today = $service->onDateForUsers([$this->local, $this->international, $this->both, $this->neither], '2026-06-09');
        $this->assertSame('Local Regular', $today[$this->local->id]->name);
        $this->assertNull($today[$this->international->id]);
        $this->assertSame('Local Regular', $today[$this->both->id]->name);
        $this->assertNull($today[$this->neither->id]);
    }

    public function test_payroll_pays_only_the_holidays_on_the_employees_calendar(): void
    {
        $this->localHolidays();
        $localOnlyBefore = $this->payslip($this->local);
        $fullBefore = app(PayslipComputationService::class)
            ->compute($this->local->fresh(), Carbon::parse('2026-06-01'), Carbon::parse('2026-06-15'));

        $this->internationalHolidays();

        // Adding international holidays changes nothing for a local-only employee.
        $this->assertSame($localOnlyBefore, $this->payslip($this->local));
        $this->assertEquals($fullBefore, app(PayslipComputationService::class)
            ->compute($this->local->fresh(), Carbon::parse('2026-06-01'), Carbon::parse('2026-06-15')));

        $this->assertSame([
            'days_worked' => 1.0, 'days_absent' => 7.0, 'holiday_days' => 3, 'holiday_days_worked' => 0,
            'holiday_pay' => 2000.0, // two unworked regular holidays; the special one is unpaid
        ], $this->payslip($this->local));

        $this->assertSame([
            'days_worked' => 1.0, 'days_absent' => 8.0, 'holiday_days' => 2, 'holiday_days_worked' => 1,
            'holiday_pay' => 3000.0, // worked US regular + two unworked US regular; 9 June is an ordinary absence
        ], $this->payslip($this->international));

        $this->assertSame([
            'days_worked' => 1.0, 'days_absent' => 7.0, 'holiday_days' => 3, 'holiday_days_worked' => 1,
            'holiday_pay' => 4000.0, // one holiday per date even where both calendars collide
        ], $this->payslip($this->both));

        $this->assertSame([
            'days_worked' => 1.0, 'days_absent' => 10.0, 'holiday_days' => 0, 'holiday_days_worked' => 0,
            'holiday_pay' => 0.0,
        ], $this->payslip($this->neither));
    }

    public function test_attendance_calendar_matches_what_payroll_pays(): void
    {
        $this->localHolidays();
        $this->internationalHolidays();

        $days = fn (User $user) => collect($this->actingAs($this->admin)
            ->getJson("/api/attendance?month=2026-06&user_id={$user->id}")->assertOk()->json('data'))
            ->keyBy('date');

        $local = $days($this->local);
        $this->assertNull($local['2026-06-03']['holiday']);
        $this->assertSame('holiday', $local['2026-06-09']['status']);
        $this->assertSame('local', $local['2026-06-09']['holiday']['scope']);
        $this->assertNull($local['2026-06-09']['holiday']['country']);
        $this->assertNull($local['2026-06-08']['holiday']);

        $international = $days($this->international);
        $this->assertSame('US Memorial', $international['2026-06-03']['holiday']['name']);
        $this->assertSame('absent', $international['2026-06-09']['status']);
        $this->assertNull($international['2026-06-09']['holiday']);
        $this->assertSame('holiday', $international['2026-06-11']['status']);
        $this->assertSame('international', $international['2026-06-11']['holiday']['scope']);
        $this->assertSame('United States', $international['2026-06-11']['holiday']['country']);

        $both = $days($this->both);
        $this->assertSame('international', $both['2026-06-11']['holiday']['scope']);
        $this->assertSame('local', $both['2026-06-12']['holiday']['scope']);

        $neither = $days($this->neither);
        $this->assertSame('absent', $neither['2026-06-09']['status']);
        $this->assertNull($neither['2026-06-12']['holiday']);
    }

    public function test_live_status_shows_a_holiday_only_to_users_observing_it(): void
    {
        $this->localHolidays();
        $this->internationalHolidays();
        Carbon::setTestNow(Carbon::parse('2026-06-09 02:00:00'));

        $states = collect($this->actingAs($this->admin)->getJson('/api/admin/users?per_page=50')->assertOk()->json('data'))
            ->mapWithKeys(fn ($user) => [$user['id'] => $user['current_status']['state']]);

        $this->assertSame('holiday', $states[$this->local->id]);
        $this->assertSame('holiday', $states[$this->both->id]);
        $this->assertNotSame('holiday', $states[$this->international->id]);
        $this->assertNotSame('holiday', $states[$this->neither->id]);
    }

    public function test_leave_days_skip_only_the_filers_holidays(): void
    {
        $this->localHolidays();
        $this->internationalHolidays();
        $leaveType = LeaveType::create(['name' => 'Vacation', 'code' => 'VL', 'is_paid' => true, 'is_active' => true]);

        // Mon 8 – Fri 12 June: five scheduled days before holidays are removed.
        // Local: 9, 11, 12 June. US: 11, 12 June. Japan's 8 June belongs to nobody here.
        foreach ([[$this->local, 2.0], [$this->international, 3.0], [$this->both, 2.0], [$this->neither, 5.0]] as [$filer, $expected]) {
            LeaveCredit::create([
                'user_id' => $filer->id, 'leave_type_id' => $leaveType->id, 'year' => 2026,
                'total_credits' => 10, 'used_credits' => 0, 'carried_over' => 0,
            ]);
            // The response is not asserted: its follow-up lookup compares a date string
            // exactly, which only matches on MySQL. The stored day count is what matters.
            $this->actingAs($filer)->postJson('/api/leave/applications', [
                'leave_type_id' => $leaveType->id, 'start_date' => '2026-06-08', 'end_date' => '2026-06-12',
            ]);
            $this->assertEquals(
                $expected,
                DB::table('leave_applications')->where('user_id', $filer->id)->value('days_requested'),
                "Leave days for user {$filer->id}"
            );
        }
    }

    public function test_new_holidays_notify_only_the_users_observing_them(): void
    {
        $this->actingAs($this->admin)->postJson('/api/holidays', [
            'date' => '2026-07-01', 'name' => 'Local Day', 'type' => 'regular',
        ])->assertCreated();

        Notification::assertSentTo([$this->local, $this->both, $this->admin], HolidayAddedNotification::class);
        Notification::assertNotSentTo([$this->international, $this->neither], HolidayAddedNotification::class);

        Notification::fake();
        $this->postJson('/api/holidays', [
            'date' => '2026-07-04', 'name' => 'Independence Day', 'type' => 'regular', 'holiday_country_id' => $this->us->id,
        ])->assertCreated();

        Notification::assertSentTo(
            [$this->international, $this->both],
            HolidayAddedNotification::class,
            fn ($notification, $channels, $user) => str_contains($notification->toDatabase($user)['message'], '(United States)')
        );
        Notification::assertNotSentTo([$this->local, $this->neither, $this->admin], HolidayAddedNotification::class);
    }
}
