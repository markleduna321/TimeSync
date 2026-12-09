<?php

namespace Tests\Feature;

use App\Mail\WelcomeEmail;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Every test starts with one super admin (no seat) and an admin, a manager
 * and an employee (three seats used of the default ten).
 */
class SeatPlanTest extends TestCase
{
    /** MySQL-only raw ALTER statements; the columns they adjust are not needed here. */
    private const SKIPPED_MIGRATIONS = [
        '2026_05_26_025950_add_thirteenth_month_to_payslips_cutoff_type.php',
        '2026_06_05_200001_expand_user_documents_type_enum.php',
        '2026_06_08_000001_add_method_to_payslips_table.php',
    ];

    private const LIMIT_MESSAGE = 'Your current plan only allows up to 10 users.';

    private const SERVER_FULL = 'Server full. Upgrade your server to add more users.';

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
        Mail::fake();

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

    private function role(string $slug): Role
    {
        return Role::firstOrCreate(['slug' => $slug], ['name' => $slug]);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->roles()->attach($this->role($role));

        return $user;
    }

    /** Bring the number of seat-occupying users up to the default limit of ten. */
    private function fillSeats(): void
    {
        User::factory()->count(7)->create();
    }

    private function newUser(string $role = 'employee'): array
    {
        static $sequence = 0;

        return [
            'first_name' => 'New',
            'last_name' => 'Hire',
            'email' => 'new.hire'.(++$sequence).'@example.com',
            'password' => 'password123',
            'roles' => [$this->role($role)->id],
        ];
    }

    private function plan(array $overrides = []): array
    {
        return ['is_enabled' => true, 'seats' => 10, 'price_per_seat' => 50, 'min_seats' => 10, ...$overrides];
    }

    public function test_plan_defaults_to_ten_seats_and_only_super_admins_see_pricing(): void
    {
        $this->getJson('/api/seat-plan')->assertUnauthorized();
        $usage = [
            'seats' => 10, 'used' => 3, 'remaining' => 7,
            'limit_title' => 'User limit reached', 'limit_message' => self::LIMIT_MESSAGE,
        ];

        $response = $this->actingAs($this->superAdmin)->getJson('/api/seat-plan')->assertOk();
        $this->assertEquals(
            [...$usage, 'is_enabled' => true, 'plan_seats' => 10, 'base_seats' => 10, 'min_seats' => 10, 'price_per_seat' => 50, 'total' => 500],
            collect($response->json('data'))->except('updated_at')->all()
        );

        // Admins add users, so they see usage and the prompt wording — but not the switch or pricing.
        $this->actingAs($this->admin)->getJson('/api/seat-plan')->assertOk()->assertExactJson(['data' => $usage]);

        foreach ([$this->manager, $this->employee] as $user) {
            $this->actingAs($user)->getJson('/api/seat-plan')->assertForbidden();
        }
    }

    public function test_the_eleventh_user_is_rejected_until_the_limit_is_raised(): void
    {
        $this->fillSeats();
        $count = User::count();

        // The limit applies to whoever adds the user, super admin included.
        foreach ([$this->admin, $this->superAdmin] as $actor) {
            $this->actingAs($actor)->postJson('/api/admin/users', $this->newUser())
                ->assertStatus(422)
                ->assertJsonPath('message', self::LIMIT_MESSAGE)
                ->assertJsonValidationErrors(['seat_limit' => self::LIMIT_MESSAGE]);
        }
        $this->assertSame($count, User::count());
        Mail::assertNothingSent();

        // Super admins never occupy a seat.
        $this->actingAs($this->superAdmin)->postJson('/api/admin/users', $this->newUser('super_admin'))->assertCreated();
        $this->getJson('/api/seat-plan')->assertJsonPath('data.used', 10)->assertJsonPath('data.remaining', 0);

        $this->putJson('/api/seat-plan', $this->plan(['seats' => 11]))->assertOk()->assertJsonPath('data.seats', 11);

        $created = $this->actingAs($this->admin)->postJson('/api/admin/users', $this->newUser())->assertCreated();
        Mail::assertSent(WelcomeEmail::class, 2);
        $this->postJson('/api/admin/users', $this->newUser())
            ->assertStatus(422)
            ->assertJsonValidationErrors(['seat_limit' => 'Your current plan only allows up to 11 users.']);

        // Deleting a user frees their seat.
        $this->deleteJson('/api/admin/users/'.$created->json('data.id'))->assertNoContent();
        $this->postJson('/api/admin/users', $this->newUser())->assertCreated();
    }

    public function test_only_super_admins_change_seats_and_pricing(): void
    {
        foreach ([$this->admin, $this->manager, $this->employee] as $user) {
            $this->actingAs($user)->putJson('/api/seat-plan', $this->plan(['seats' => 500, 'price_per_seat' => 1]))
                ->assertForbidden();
        }
        $this->assertDatabaseHas('seat_plans', ['seats' => 10, 'min_seats' => 10, 'updated_by' => null]);

        $this->actingAs($this->superAdmin);
        $this->putJson('/api/seat-plan', [])
            ->assertStatus(422)->assertJsonValidationErrors(['is_enabled', 'seats', 'price_per_seat', 'min_seats']);
        $this->putJson('/api/seat-plan', $this->plan(['is_enabled' => 'maybe']))
            ->assertStatus(422)->assertJsonValidationErrors('is_enabled');

        // Seats can never be below the minimum, nor below the users that already exist.
        $this->putJson('/api/seat-plan', $this->plan(['seats' => 9]))
            ->assertStatus(422)->assertJsonValidationErrors(['seats' => 'minimum of 10 seats']);
        $this->putJson('/api/seat-plan', $this->plan(['min_seats' => 20]))
            ->assertStatus(422)->assertJsonValidationErrors(['seats' => 'minimum of 20 seats']);
        $this->putJson('/api/seat-plan', $this->plan(['seats' => 2, 'min_seats' => 1]))
            ->assertStatus(422)->assertJsonValidationErrors(['seats' => 'already 3 users']);

        foreach ([-1, 49.999, 'free'] as $price) {
            $this->putJson('/api/seat-plan', $this->plan(['price_per_seat' => $price]))
                ->assertStatus(422)->assertJsonValidationErrors('price_per_seat');
        }
        foreach ([0, 2.5] as $minimum) {
            $this->putJson('/api/seat-plan', $this->plan(['min_seats' => $minimum]))
                ->assertStatus(422)->assertJsonValidationErrors('min_seats');
        }
        $this->assertDatabaseHas('seat_plans', ['seats' => 10, 'min_seats' => 10, 'updated_by' => null]);

        $response = $this->putJson('/api/seat-plan', $this->plan(['seats' => 25, 'price_per_seat' => 75.5, 'min_seats' => 20]))->assertOk();
        $this->assertEquals(
            ['seats' => 25, 'used' => 3, 'remaining' => 22, 'plan_seats' => 25, 'min_seats' => 20, 'price_per_seat' => 75.5, 'total' => 1887.5],
            collect($response->json('data'))->only(['seats', 'used', 'remaining', 'plan_seats', 'min_seats', 'price_per_seat', 'total'])->all()
        );
        $this->assertDatabaseHas('seat_plans', ['seats' => 25, 'updated_by' => $this->superAdmin->id]);
        $this->assertDatabaseCount('seat_plans', 1);

        // The minimum can be lowered, and a seat can be free of charge.
        $response = $this->putJson('/api/seat-plan', $this->plan(['seats' => 3, 'price_per_seat' => 0, 'min_seats' => 3]))->assertOk();
        $this->assertEquals(0, $response->json('data.total'));
        $this->assertSame(0, $response->json('data.remaining'));
    }

    public function test_a_super_admin_cannot_be_moved_into_a_seat_when_none_is_free(): void
    {
        $this->fillSeats();
        $other = $this->user('super_admin');
        $employeeRole = [$this->role('employee')->id];
        $superAdminRole = [$this->role('super_admin')->id];

        $this->actingAs($this->superAdmin)
            ->patchJson("/api/admin/users/{$other->id}", ['first_name' => 'Changed', 'roles' => $employeeRole])
            ->assertStatus(422)->assertJsonValidationErrors(['seat_limit' => self::LIMIT_MESSAGE]);
        $other->refresh();
        $this->assertTrue($other->hasRole('super_admin'));
        $this->assertNotSame('Changed', $other->first_name);

        // Edits that do not need a seat are unaffected by a full plan.
        $this->patchJson("/api/admin/users/{$other->id}", ['first_name' => 'Changed', 'roles' => $superAdminRole])
            ->assertOk()->assertJsonPath('data.first_name', 'Changed');
        $this->patchJson("/api/admin/users/{$this->employee->id}", ['roles' => [$this->role('manager')->id]])->assertOk();

        // Promoting someone out of a seat frees it for the demotion.
        $this->patchJson("/api/admin/users/{$this->employee->id}", ['roles' => $superAdminRole])->assertOk();
        $this->patchJson("/api/admin/users/{$other->id}", ['roles' => $employeeRole])->assertOk();
        $this->getJson('/api/seat-plan')->assertJsonPath('data.used', 10);
    }

    public function test_public_registration_cannot_bypass_the_limit(): void
    {
        $this->fillSeats();

        $this->post('/register', [
            'name' => 'Walk In',
            'email' => 'walk.in@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertSessionHasErrors(['seat_limit' => self::LIMIT_MESSAGE]);

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'walk.in@example.com']);
    }

    public function test_switching_the_plan_off_caps_users_at_ten_with_a_server_full_message(): void
    {
        // Twenty-five seats bought, eleven in use.
        $this->actingAs($this->superAdmin)->putJson('/api/seat-plan', $this->plan(['seats' => 25]))->assertOk();
        $this->fillSeats();
        $this->actingAs($this->admin)->postJson('/api/admin/users', $this->newUser())->assertCreated();
        $off = $this->plan(['is_enabled' => false, 'seats' => 25]);

        foreach ([$this->admin, $this->manager, $this->employee] as $user) {
            $this->actingAs($user)->putJson('/api/seat-plan', $off)->assertForbidden();
        }
        $this->assertDatabaseHas('seat_plans', ['is_enabled' => true]);

        // Switching off above the base limit is allowed: nobody is removed, nobody can be added.
        $response = $this->actingAs($this->superAdmin)->putJson('/api/seat-plan', $off)->assertOk();
        $this->assertEquals(
            [
                'seats' => 10, 'used' => 11, 'remaining' => 0,
                'limit_title' => 'Server full', 'limit_message' => 'Upgrade your server to add more users.',
                'is_enabled' => false, 'plan_seats' => 25, 'base_seats' => 10, 'min_seats' => 10, 'price_per_seat' => 50, 'total' => 1250,
            ],
            collect($response->json('data'))->except('updated_at')->all()
        );
        $this->assertSame(12, User::count());

        foreach ([$this->superAdmin, $this->admin] as $actor) {
            $this->actingAs($actor)->postJson('/api/admin/users', $this->newUser())
                ->assertStatus(422)
                ->assertJsonPath('message', self::SERVER_FULL)
                ->assertJsonValidationErrors(['seat_limit' => self::SERVER_FULL]);
        }

        // Admins see the limit in force and the wording, not the switch or the purchased seats.
        $this->actingAs($this->admin)->getJson('/api/seat-plan')->assertOk()->assertExactJson(['data' => [
            'seats' => 10, 'used' => 11, 'remaining' => 0,
            'limit_title' => 'Server full', 'limit_message' => 'Upgrade your server to add more users.',
        ]]);

        // While off, the stored seats are not held against current usage...
        $this->actingAs($this->superAdmin)
            ->putJson('/api/seat-plan', $this->plan(['is_enabled' => false, 'price_per_seat' => 60]))->assertOk();
        // ...but the plan cannot be switched back on with fewer seats than users.
        $this->putJson('/api/seat-plan', $this->plan())
            ->assertStatus(422)->assertJsonValidationErrors(['seats' => 'already 11 users']);
        $this->assertDatabaseHas('seat_plans', ['is_enabled' => false, 'seats' => 10]);

        $this->putJson('/api/seat-plan', $this->plan(['seats' => 12]))->assertOk()
            ->assertJsonPath('data.seats', 12)
            ->assertJsonPath('data.remaining', 1)
            ->assertJsonPath('data.limit_message', 'Your current plan only allows up to 12 users.');
        $this->actingAs($this->admin)->postJson('/api/admin/users', $this->newUser())->assertCreated();
        $this->postJson('/api/admin/users', $this->newUser())
            ->assertStatus(422)
            ->assertJsonValidationErrors(['seat_limit' => 'Your current plan only allows up to 12 users.']);
    }

    public function test_the_base_limit_still_lets_users_in_below_ten(): void
    {
        $this->actingAs($this->superAdmin)
            ->putJson('/api/seat-plan', $this->plan(['is_enabled' => false, 'seats' => 50]))->assertOk();

        // Three seats used: seven more fit, the eleventh does not — fifty purchased seats notwithstanding.
        foreach (range(1, 7) as $ignored) {
            $this->actingAs($this->admin)->postJson('/api/admin/users', $this->newUser())->assertCreated();
        }
        $this->postJson('/api/admin/users', $this->newUser())
            ->assertStatus(422)->assertJsonValidationErrors(['seat_limit' => self::SERVER_FULL]);
    }

    public function test_migration_is_reversible(): void
    {
        (require database_path('migrations/2026_12_09_000001_add_is_enabled_to_seat_plans_table.php'))->down();

        $this->assertFalse(Schema::hasColumn('seat_plans', 'is_enabled'));
        $this->assertDatabaseHas('seat_plans', ['seats' => 10]);

        (require database_path('migrations/2026_11_29_000004_create_seat_plans_table.php'))->down();

        $this->assertFalse(Schema::hasTable('seat_plans'));
    }
}
