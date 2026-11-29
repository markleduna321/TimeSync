<?php

namespace Tests\Feature;

use App\Models\Holiday;
use App\Models\HolidayCountry;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class HolidayCountriesTest extends TestCase
{
    private const MIGRATIONS = [
        '0001_01_01_000000_create_users_table.php',
        '2026_05_05_000001_add_name_parts_to_users_table.php',
        '2026_05_04_060000_create_roles_table.php',
        '2026_05_04_060001_create_role_user_table.php',
        '2026_05_05_000002_create_holidays_table.php',
        '2026_11_29_000001_create_holiday_countries_table.php',
        '2026_11_29_000002_add_country_to_holidays_table.php',
        '2026_11_29_000003_add_holiday_settings_to_users_table.php',
    ];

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
        foreach (self::MIGRATIONS as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        Notification::fake();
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

    private function country(string $code = 'US', string $name = 'United States'): HolidayCountry
    {
        return HolidayCountry::create(['code' => $code, 'name' => $name]);
    }

    private function holiday(array $overrides = []): array
    {
        return ['date' => '2026-12-25', 'name' => 'Christmas Day', 'type' => 'regular', ...$overrides];
    }

    public function test_countries_are_readable_by_everyone_but_writable_only_by_admins(): void
    {
        $this->getJson('/api/holiday-countries')->assertUnauthorized();
        $country = $this->country();

        foreach ([$this->employee, $this->manager] as $user) {
            $this->actingAs($user)->getJson('/api/holiday-countries')->assertOk()->assertJsonCount(1, 'data');
            $this->postJson('/api/holiday-countries', ['name' => 'Japan', 'code' => 'JP'])->assertForbidden();
            $this->patchJson('/api/holiday-countries/US', ['name' => 'USA'])->assertForbidden();
            $this->deleteJson('/api/holiday-countries/US')->assertForbidden();
        }

        $this->actingAs($this->admin)->postJson('/api/holiday-countries', ['name' => 'Japan', 'code' => 'jp'])
            ->assertCreated()
            ->assertJsonPath('data.code', 'JP')
            ->assertJsonPath('data.holidays_count', 0)
            ->assertJsonPath('data.users_count', 0);

        $this->postJson('/api/holiday-countries', ['name' => 'Nippon', 'code' => 'JP'])
            ->assertStatus(422)->assertJsonValidationErrors('code');
        $this->postJson('/api/holiday-countries', ['name' => 'Japan', 'code' => 'JA'])
            ->assertStatus(422)->assertJsonValidationErrors('name');
        $this->postJson('/api/holiday-countries', ['name' => 'Nowhere', 'code' => 'N1'])
            ->assertStatus(422)->assertJsonValidationErrors('code');

        // Addressed by code, never by primary key; the code itself is immutable.
        $this->patchJson('/api/holiday-countries/'.$country->id, ['name' => 'USA'])->assertNotFound();
        $this->patchJson('/api/holiday-countries/US', ['name' => 'USA', 'code' => 'XX'])
            ->assertOk()->assertJsonPath('data.name', 'USA')->assertJsonPath('data.code', 'US');
    }

    public function test_a_country_in_use_cannot_be_deleted(): void
    {
        $country = $this->country();
        $holiday = Holiday::create($this->holiday(['holiday_country_id' => $country->id]));
        $this->employee->forceFill([
            'holiday_international_enabled' => true, 'holiday_country_id' => $country->id,
        ])->save();

        $this->actingAs($this->admin)->deleteJson('/api/holiday-countries/US')
            ->assertStatus(422)->assertJsonValidationErrors('country');

        $holiday->delete();
        $this->deleteJson('/api/holiday-countries/US')->assertStatus(422);

        $this->putJson("/api/users/{$this->employee->id}/holiday-settings", [
            'holiday_local_enabled' => true, 'holiday_international_enabled' => false,
        ])->assertOk();
        $this->deleteJson('/api/holiday-countries/US')->assertNoContent();
        $this->assertDatabaseCount('holiday_countries', 0);
    }

    public function test_a_date_holds_one_holiday_per_calendar(): void
    {
        $us = $this->country();
        $jp = $this->country('JP', 'Japan');
        $this->actingAs($this->admin);

        // Payload from the pre-existing client (no country) still creates a local holiday.
        $localId = $this->postJson('/api/holidays', $this->holiday())
            ->assertCreated()
            ->assertJsonPath('data.scope', 'local')
            ->assertJsonPath('data.country', null)
            ->json('data.id');
        $this->postJson('/api/holidays', $this->holiday(['name' => 'Duplicate']))
            ->assertStatus(422)->assertJsonValidationErrors('date');

        $usId = $this->postJson('/api/holidays', $this->holiday(['holiday_country_id' => $us->id]))
            ->assertCreated()
            ->assertJsonPath('data.scope', 'international')
            ->assertJsonPath('data.country.code', 'US')
            ->json('data.id');
        $this->postJson('/api/holidays', $this->holiday(['holiday_country_id' => $jp->id]))->assertCreated();
        $this->postJson('/api/holidays', $this->holiday(['holiday_country_id' => $us->id]))
            ->assertStatus(422)->assertJsonValidationErrors('date');
        $this->postJson('/api/holidays', $this->holiday(['holiday_country_id' => 999]))
            ->assertStatus(422)->assertJsonValidationErrors('holiday_country_id');

        // Editing a holiday in place is not a conflict with itself.
        $this->patchJson("/api/holidays/{$usId}", $this->holiday(['name' => 'Xmas', 'holiday_country_id' => $us->id]))
            ->assertOk()->assertJsonPath('data.name', 'Xmas');
        // Omitting the country keeps the holiday in its calendar.
        $this->patchJson("/api/holidays/{$usId}", ['name' => 'Christmas'])
            ->assertOk()->assertJsonPath('data.scope', 'international');
        // Moving it into a calendar where the date is taken is rejected, even without a date in the payload.
        $this->patchJson("/api/holidays/{$usId}", ['holiday_country_id' => null])
            ->assertStatus(422)->assertJsonValidationErrors('date');
        $this->patchJson("/api/holidays/{$localId}", ['holiday_country_id' => $jp->id])
            ->assertStatus(422)->assertJsonValidationErrors('date');

        $this->getJson('/api/holidays?year=2026')->assertOk()->assertJsonCount(3, 'data');
        $this->getJson('/api/holidays?year=2026&scope=local')->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $localId);
        $this->getJson('/api/holidays?year=2026&scope=international')->assertJsonCount(2, 'data');
        $this->getJson('/api/holidays?year=2026&country=JP')->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.country.name', 'Japan');
        $this->getJson('/api/holidays?year=2026&scope=everything')->assertStatus(422);
    }

    public function test_users_default_to_local_holidays_and_only_admins_change_that(): void
    {
        $country = $this->country();
        $url = "/api/users/{$this->employee->id}/holiday-settings";

        // Users must not manage their own calendar, and managers get no bypass.
        foreach ([$this->employee, $this->manager] as $user) {
            $this->actingAs($user)->getJson($url)->assertForbidden();
            $this->putJson($url, ['holiday_local_enabled' => false, 'holiday_international_enabled' => false])
                ->assertForbidden();
        }

        $newHire = User::factory()->create();
        foreach ([$this->employee, $newHire] as $user) {
            $this->actingAs($this->admin)->getJson("/api/users/{$user->id}/holiday-settings")
                ->assertOk()
                ->assertExactJson(['data' => [
                    'user_id' => $user->id,
                    'holiday_local_enabled' => true,
                    'holiday_international_enabled' => false,
                    'holiday_country_id' => null,
                    'country' => null,
                ]]);
        }

        $this->putJson($url, ['holiday_local_enabled' => true, 'holiday_international_enabled' => true])
            ->assertStatus(422)->assertJsonValidationErrors('holiday_country_id');
        $this->putJson($url, [
            'holiday_local_enabled' => true, 'holiday_international_enabled' => true, 'holiday_country_id' => 999,
        ])->assertStatus(422)->assertJsonValidationErrors('holiday_country_id');
        $this->putJson($url, ['holiday_international_enabled' => false])
            ->assertStatus(422)->assertJsonValidationErrors('holiday_local_enabled');

        $this->putJson($url, [
            'holiday_local_enabled' => true, 'holiday_international_enabled' => true, 'holiday_country_id' => $country->id,
        ])->assertOk()
            ->assertJsonPath('data.holiday_local_enabled', true)
            ->assertJsonPath('data.holiday_international_enabled', true)
            ->assertJsonPath('data.country.code', 'US');

        $this->putJson($url, [
            'holiday_local_enabled' => false, 'holiday_international_enabled' => true, 'holiday_country_id' => $country->id,
        ])->assertOk()->assertJsonPath('data.holiday_local_enabled', false);

        // Turning international off (here: both off) drops the stale country.
        $this->putJson($url, [
            'holiday_local_enabled' => false, 'holiday_international_enabled' => false, 'holiday_country_id' => $country->id,
        ])->assertOk()
            ->assertJsonPath('data.holiday_international_enabled', false)
            ->assertJsonPath('data.holiday_country_id', null);
        $this->assertNull($this->employee->fresh()->holiday_country_id);
    }

    public function test_migrations_roll_back_to_a_unique_local_calendar(): void
    {
        $country = $this->country();
        Holiday::create($this->holiday());
        Holiday::create($this->holiday(['holiday_country_id' => $country->id]));

        foreach (array_reverse(array_slice(self::MIGRATIONS, -3)) as $file) {
            (require database_path('migrations/'.$file))->down();
        }

        $this->assertFalse(Schema::hasTable('holiday_countries'));
        $this->assertFalse(Schema::hasColumn('holidays', 'holiday_country_id'));
        $this->assertFalse(Schema::hasColumn('users', 'holiday_local_enabled'));
        $this->assertFalse(Schema::hasColumn('users', 'holiday_country_id'));
        $this->assertSame(1, DB::table('holidays')->count());
        $this->assertTrue(collect(Schema::getIndexes('holidays'))
            ->contains(fn ($index) => $index['columns'] === ['date'] && $index['unique']));
    }
}
