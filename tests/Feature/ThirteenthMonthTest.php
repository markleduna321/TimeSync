<?php

namespace Tests\Feature;

use App\Models\Payslip;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ThirteenthMonthTest extends TestCase
{
    /** MySQL-only raw ALTER statements; the columns they adjust are not needed here. */
    private const SKIPPED_MIGRATIONS = [
        '2026_05_26_025950_add_thirteenth_month_to_payslips_cutoff_type.php',
        '2026_06_05_200001_expand_user_documents_type_enum.php',
        '2026_06_08_000001_add_method_to_payslips_table.php',
    ];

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
        // The skipped MySQL migration adds '13th_month' to the enum; SQLite keeps the old CHECK, so widen it here.
        Schema::table('payslips', fn (Blueprint $t) => $t->dropColumn('cutoff_type'));
        Schema::table('payslips', fn (Blueprint $t) => $t->string('cutoff_type')->nullable());
        Notification::fake();

        $this->admin = $this->user('admin');
        $this->employee = $this->user('employee');
    }

    protected function tearDown(): void
    {
        DB::purge('sqlite');
        parent::tearDown();
    }

    private function user(string $role): User
    {
        $user = User::factory()->create(['monthly_salary' => 20000]);
        $user->roles()->attach(Role::firstOrCreate(['slug' => $role], ['name' => $role]));

        return $user;
    }

    private function payslip(string $start, string $cutoff, float $basic, string $status = 'released'): Payslip
    {
        return Payslip::create([
            'user_id' => $this->employee->id, 'period_start' => $start, 'period_end' => $start,
            'monthly_salary' => 20000, 'daily_rate' => 0, 'basic_pay' => $basic, 'gross_pay' => $basic,
            'total_deductions' => 0, 'net_pay' => $basic, 'taxable_income' => 0,
            'status' => $status, 'cutoff_type' => $cutoff, 'generated_by' => $this->admin->id,
        ]);
    }

    private function generate(): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->admin)->postJson('/api/13th-month/generate', ['year' => 2026]);
    }

    private function thirteenth(): Payslip
    {
        return Payslip::where('user_id', $this->employee->id)->where('cutoff_type', '13th_month')->sole();
    }

    public function test_drafts_are_recalculated_with_payslips_released_after_generation(): void
    {
        // The production case: generated mid-August with only June, July and one August cutoff released.
        $this->payslip('2026-06-16', 'second', 10909.09);
        $this->payslip('2026-07-01', 'first', 10000);
        $this->payslip('2026-07-16', 'second', 9090.91);
        $this->payslip('2026-08-01', 'first', 10000);

        $this->generate()->assertOk()->assertJsonPath('generated', 1);
        $this->assertSame('3333.33', number_format((float) $this->thirteenth()->basic_pay, 2, '.', ''));

        // The rest of the year is released afterwards; the stored draft is now out of date.
        foreach (['2026-08-16', '2026-09-01', '2026-09-16', '2026-10-01', '2026-10-16', '2026-11-01'] as $start) {
            $this->payslip($start, str_ends_with($start, '01') ? 'first' : 'second', 10000);
        }
        $this->payslip('2026-11-16', 'second', 5000, 'draft'); // drafts are not counted

        $this->getJson('/api/payslips/'.$this->thirteenth()->id)->assertOk()
            ->assertJsonPath('data.computed_basic_total', 100000)
            ->assertJsonPath('data.computed_amount', 8333.33)
            ->assertJsonPath('data.is_outdated', true);

        // Generating again updates the same draft instead of skipping it.
        $this->generate()->assertOk()->assertJsonPath('generated', 0)->assertJsonPath('recalculated', 1);
        $draft = $this->thirteenth();
        $this->assertSame('8333.33', number_format((float) $draft->basic_pay, 2, '.', ''));
        $this->assertSame('8333.33', number_format((float) $draft->net_pay, 2, '.', ''));
        $this->assertSame(1, $draft->lines()->count());
        $this->assertSame('8333.33', number_format((float) $draft->lines()->value('amount'), 2, '.', ''));

        $this->getJson('/api/payslips/'.$draft->id)->assertOk()
            ->assertJsonPath('data.is_outdated', false)
            ->assertJsonPath('data.basic_pay', fn ($v) => (float) $v === 8333.33);
        $this->assertNotNull($this->getJson('/api/payslips/'.$draft->id)->json('data.updated_at'));
    }

    public function test_released_13th_month_payslips_are_never_changed_or_counted(): void
    {
        $this->payslip('2026-01-01', 'first', 12000);
        $this->generate()->assertOk();
        $this->thirteenth()->update(['status' => 'released']);
        $this->payslip('2026-01-16', 'second', 12000);

        $this->generate()->assertOk()->assertJsonPath('recalculated', 0)->assertJsonPath('skipped', 2); // employee + admin
        $this->assertSame('1000.00', number_format((float) $this->thirteenth()->basic_pay, 2, '.', ''));
        $this->getJson('/api/payslips/'.$this->thirteenth()->id)->assertJsonPath('data.is_outdated', false);

        // The released 13th month payslip is not part of the basic pay total.
        $this->getJson('/api/payslips/13th-month?user_id='.$this->employee->id.'&year=2026')->assertOk()
            ->assertJsonPath('sum_basic_pay', 24000)
            ->assertJsonPath('amount', 2000);
    }

    public function test_amounts_above_90000_split_into_taxable_excess(): void
    {
        $this->payslip('2026-01-01', 'first', 1200000);

        $this->generate()->assertOk();
        $lines = $this->thirteenth()->lines()->orderBy('sort_order')->pluck('amount', 'code');

        $this->assertSame('90000.00', number_format((float) $lines['13TH_NONTAX'], 2, '.', ''));
        $this->assertSame('10000.00', number_format((float) $lines['13TH_TAXABLE'], 2, '.', ''));
        $this->assertSame('10000.00', number_format((float) $this->thirteenth()->taxable_income, 2, '.', ''));
    }
}
