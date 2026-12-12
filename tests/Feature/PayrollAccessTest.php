<?php

namespace Tests\Feature;

use App\Models\DeductionType;
use App\Models\Role;
use App\Models\User;
use App\Models\UserDeduction;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Payroll-affecting settings are admin-only: never the user themselves, never managers. */
class PayrollAccessTest extends TestCase
{
    /** MySQL-only raw ALTER statements; the columns they adjust are not needed here. */
    private const SKIPPED_MIGRATIONS = [
        '2026_05_26_025950_add_thirteenth_month_to_payslips_cutoff_type.php',
        '2026_06_05_200001_expand_user_documents_type_enum.php',
        '2026_06_08_000001_add_method_to_payslips_table.php',
    ];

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
        $user = User::factory()->create(['monthly_salary' => 30000]);
        $user->roles()->attach(Role::firstOrCreate(['slug' => $role], ['name' => $role]));

        return $user;
    }

    /** @return array<int, array{0: string, 1: string, 2: array}> method, uri, body */
    private function payrollRequests(User $target, ?int $deductionId = null): array
    {
        $id = $target->id;

        return array_filter([
            ['GET', "/api/users/{$id}/pay-settings", []],
            ['PATCH', "/api/users/{$id}/pay-settings/HOLIDAY_PAY", ['is_enabled' => false]],
            ['PATCH', "/api/users/{$id}/pay-settings/NIGHT_DIFF", ['is_enabled' => false]],
            ['GET', "/api/users/{$id}/government-deductions", []],
            ['PATCH', "/api/users/{$id}/government-deductions/SSS", ['is_enabled' => false]],
            ['GET', "/api/users/{$id}/deductions", []],
            $deductionId ? ['DELETE', "/api/users/{$id}/deductions/{$deductionId}", []] : null,
            ['GET', "/api/admin/users/{$id}/leave-credits", []],
            ['POST', "/api/admin/users/{$id}/leave-credits/assign", ['leave_type_id' => 1]],
            ['PATCH', "/api/admin/users/{$id}", ['monthly_salary' => 999999]],
        ]);
    }

    private function loan(User $user): UserDeduction
    {
        $type = DeductionType::create(['code' => 'LOAN'.$user->id, 'name' => 'Loan', 'is_assignable' => true, 'is_active' => true]);

        return UserDeduction::create([
            'user_id' => $user->id, 'deduction_type_id' => $type->id, 'amount' => 1000,
            'effective_from' => '2026-12-01', 'is_active' => true, 'added_by' => $this->admin->id,
        ]);
    }

    public function test_employees_cannot_change_their_own_payroll_settings(): void
    {
        $loan = $this->loan($this->employee);
        $this->actingAs($this->employee);

        foreach ($this->payrollRequests($this->employee, $loan->id) as [$method, $uri, $body]) {
            $this->json($method, $uri, $body)->assertForbidden();
        }

        $this->assertDatabaseCount('user_pay_settings', 0);
        $this->assertDatabaseCount('user_government_deduction_settings', 0);
        $this->assertDatabaseHas('user_deductions', ['id' => $loan->id, 'is_active' => true]);
        $this->assertSame('30000.00', number_format((float) $this->employee->fresh()->monthly_salary, 2, '.', ''));

        // Self-service that does not affect pay still works.
        $this->patchJson("/api/admin/users/{$this->employee->id}", ['first_name' => 'Renamed'])->assertOk();
        $this->getJson('/api/leave/credits/me')->assertOk();
        $this->getJson("/api/users/{$this->employee->id}/allowances")->assertOk();
    }

    public function test_managers_cannot_change_anyones_payroll_settings(): void
    {
        $loan = $this->loan($this->employee);
        $this->actingAs($this->manager);

        foreach ($this->payrollRequests($this->employee, $loan->id) as [$method, $uri, $body]) {
            $this->json($method, $uri, $body)->assertForbidden();
        }
        // Allowances were admin-only in their policy but managers bypassed it.
        $this->getJson("/api/users/{$this->employee->id}/allowances")->assertForbidden();

        $this->assertDatabaseCount('user_pay_settings', 0);
        $this->assertDatabaseHas('user_deductions', ['id' => $loan->id, 'is_active' => true]);
    }

    public function test_admins_manage_payroll_but_not_super_admins(): void
    {
        $loan = $this->loan($this->employee);

        foreach ([$this->admin, $this->superAdmin] as $actor) {
            $this->actingAs($actor);
            $this->getJson("/api/users/{$this->employee->id}/pay-settings")->assertOk();
            $this->patchJson("/api/users/{$this->employee->id}/pay-settings/HOLIDAY_PAY", ['is_enabled' => false])->assertOk();
            $this->patchJson("/api/users/{$this->employee->id}/government-deductions/SSS", ['is_enabled' => false])->assertOk();
            $this->getJson("/api/users/{$this->employee->id}/deductions")->assertOk();
            $this->getJson("/api/admin/users/{$this->employee->id}/leave-credits")->assertOk();
            $this->patchJson("/api/admin/users/{$this->employee->id}", ['monthly_salary' => 35000])->assertOk();
        }
        $this->deleteJson("/api/users/{$this->employee->id}/deductions/{$loan->id}")->assertNoContent();
        $this->assertDatabaseHas('user_pay_settings', ['user_id' => $this->employee->id, 'code' => 'HOLIDAY_PAY', 'is_enabled' => false]);

        // A deduction can only be removed through its own user.
        $other = $this->loan($this->manager);
        $this->deleteJson("/api/users/{$this->employee->id}/deductions/{$other->id}")->assertNotFound();

        // Admins cannot change a super admin's pay; super admins can.
        $this->actingAs($this->admin)
            ->patchJson("/api/users/{$this->superAdmin->id}/pay-settings/HOLIDAY_PAY", ['is_enabled' => false])->assertForbidden();
        $this->actingAs($this->superAdmin)
            ->patchJson("/api/users/{$this->superAdmin->id}/pay-settings/HOLIDAY_PAY", ['is_enabled' => false])->assertOk();
    }
}
