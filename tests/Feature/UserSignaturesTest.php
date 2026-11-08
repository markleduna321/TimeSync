<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Models\UserSignature;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class UserSignaturesTest extends TestCase
{
    private User $owner;

    private User $other;

    private string $disk;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.foreign_key_constraints' => true,
        ]);
        DB::purge('sqlite');
        foreach ([
            '0001_01_01_000000_create_users_table.php',
            '2026_05_05_000001_add_name_parts_to_users_table.php',
            '2026_05_04_060000_create_roles_table.php',
            '2026_05_04_060001_create_role_user_table.php',
            '2026_11_08_000002_create_user_signatures_table.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        $this->disk = 'signature-qa-'.Str::uuid();
        Storage::fake($this->disk, ['throw' => true]);
        config(['filesystems.disks.signatures' => config('filesystems.disks.'.$this->disk)]);
        Storage::set('signatures', Storage::disk($this->disk));
        $this->owner = User::factory()->create();
        $this->other = User::factory()->create();
    }

    protected function tearDown(): void
    {
        Storage::disk($this->disk)->deleteDirectory('');
        DB::purge('sqlite');
        parent::tearDown();
    }

    private function save(?string $expected = null, ?UploadedFile $file = null)
    {
        return $this->actingAs($this->owner)->post('/api/profile/signature', [
            'signature' => $file ?? UploadedFile::fake()->image('signature.png', 500, 150),
            'expected_signature' => $expected,
        ], ['Accept' => 'application/json']);
    }

    public function test_authentication_and_empty_signature_response(): void
    {
        $this->getJson('/api/profile/signature')->assertUnauthorized();
        $this->actingAs($this->owner)->getJson('/api/profile/signature')->assertOk()
            ->assertExactJson(['data' => null])->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_save_png_returns_private_preview_without_exposing_storage_path(): void
    {
        $response = $this->save()->assertCreated()->assertJsonPath('data.version', 1)
            ->assertJsonPath('data.mime_type', 'image/png')->assertJsonMissingPath('data.file_path')
            ->assertJsonMissingPath('data.user_id')->assertHeader('Cache-Control', 'no-store, private');
        $signature = UserSignature::firstOrFail();
        Storage::disk('signatures')->assertExists($signature->file_path);
        $bytes = Storage::disk('signatures')->get($signature->file_path);
        $this->assertSame(hash('sha256', $bytes), $response->json('data.content_hash'));
        $this->assertSame('data:image/png;base64,'.base64_encode($bytes), $response->json('data.preview_data_url'));
        $this->actingAs($this->owner)->getJson('/api/profile/signature')
            ->assertOk()->assertJsonPath('data.uuid', $signature->uuid);
        $this->assertStringNotContainsString('/public/', Storage::disk('signatures')->path($signature->file_path));
    }

    public function test_jpeg_is_normalized_to_png(): void
    {
        $this->save(null, UploadedFile::fake()->image('signature.jpg', 300, 100))->assertCreated()
            ->assertJsonPath('data.mime_type', 'image/png');
        $signature = UserSignature::firstOrFail();
        $dimensions = getimagesizefromstring(Storage::disk('signatures')->get($signature->file_path));
        $this->assertSame('image/png', $dimensions['mime']);
    }

    public function test_replacement_retires_old_version_and_preserves_image_evidence(): void
    {
        $this->save()->assertCreated();
        $old = UserSignature::firstOrFail();
        $oldBytes = Storage::disk('signatures')->get($old->file_path);
        $this->save($old->uuid)->assertCreated()->assertJsonPath('data.version', 2);
        $this->assertNotNull($old->fresh()->retired_at);
        $this->assertSame($oldBytes, Storage::disk('signatures')->get($old->file_path));
        $this->assertSame(1, UserSignature::whereNull('retired_at')->count());
        $this->assertSame(2, UserSignature::count());
    }

    public function test_removal_retires_image_and_next_save_continues_version_sequence(): void
    {
        $this->save()->assertCreated();
        $old = UserSignature::firstOrFail();
        $this->actingAs($this->owner)->deleteJson('/api/profile/signature', ['expected_signature' => $old->uuid])->assertNoContent();
        $this->getJson('/api/profile/signature')->assertExactJson(['data' => null]);
        Storage::disk('signatures')->assertExists($old->file_path);
        $this->assertNotNull($old->fresh()->retired_at);
        $this->save()->assertCreated()->assertJsonPath('data.version', 2);
    }

    public function test_other_users_including_privileged_roles_cannot_access_or_remove_owner_signature(): void
    {
        $this->save()->assertCreated();
        $signature = UserSignature::firstOrFail();
        foreach (['employee', 'manager', 'admin', 'super_admin'] as $slug) {
            $role = Role::firstOrCreate(['slug' => $slug], ['name' => $slug]);
            $this->other->roles()->sync([$role->id]);
            $other = $this->other->fresh();
            $this->assertFalse($other->can('view', $signature));
            $this->assertFalse($other->can('delete', $signature));
            $this->actingAs($other)->getJson('/api/profile/signature')->assertExactJson(['data' => null]);
            $this->deleteJson('/api/profile/signature', ['expected_signature' => $signature->uuid])->assertStatus(409);
        }
        $this->assertNull($signature->fresh()->retired_at);
    }

    public function test_stale_replacements_and_removals_do_not_change_records_or_files(): void
    {
        $this->save()->assertCreated();
        $old = UserSignature::firstOrFail();
        $this->save($old->uuid)->assertCreated();
        $before = Storage::disk('signatures')->allFiles();
        $this->save($old->uuid)->assertStatus(409);
        $this->save()->assertStatus(409);
        $this->deleteJson('/api/profile/signature', ['expected_signature' => $old->uuid])->assertStatus(409);
        $this->assertSame($before, Storage::disk('signatures')->allFiles());
        $this->assertSame(2, UserSignature::count());
        $this->assertSame(1, UserSignature::whereNull('retired_at')->count());
    }

    public function test_invalid_images_sizes_dimensions_and_expected_tokens_are_rejected(): void
    {
        foreach ([
            UploadedFile::fake()->createWithContent('signature.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'),
            UploadedFile::fake()->createWithContent('signature.png', 'not an image'),
            UploadedFile::fake()->image('signature.gif', 300, 100),
            UploadedFile::fake()->image('signature.png', 2001, 10),
            UploadedFile::fake()->image('signature.png', 19, 10),
            UploadedFile::fake()->image('signature.png', 20, 9),
            UploadedFile::fake()->image('signature.png', 300, 100)->size(513),
        ] as $file) {
            $this->save(null, $file)->assertUnprocessable()->assertJsonValidationErrors('signature');
        }
        $this->save('not-a-uuid')->assertUnprocessable()->assertJsonValidationErrors('expected_signature');
        $this->actingAs($this->owner)->post('/api/profile/signature', [
            'signature' => UploadedFile::fake()->image('signature.png', 100, 50),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('expected_signature');
        $this->assertSame(0, UserSignature::count());
        $this->assertSame([], Storage::disk('signatures')->allFiles());
    }

    public function test_failed_storage_write_rolls_back_replacement_and_surfaces_error(): void
    {
        $this->save()->assertCreated();
        $old = UserSignature::firstOrFail();
        $disk = Storage::disk('signatures');
        $mock = \Mockery::mock($disk)->makePartial();
        $mock->shouldReceive('put')->once()->andReturn(false);
        Storage::set('signatures', $mock);
        $this->save($old->uuid)->assertStatus(500);
        $this->assertNull($old->fresh()->retired_at);
        $this->assertSame(1, UserSignature::count());
    }

    public function test_corrupt_preview_is_an_explicit_failure_not_a_successful_empty_image(): void
    {
        $this->save()->assertCreated();
        $signature = UserSignature::firstOrFail();
        Storage::disk('signatures')->put($signature->file_path, 'tampered bytes');
        $this->actingAs($this->owner)->getJson('/api/profile/signature')->assertStatus(500);
    }

    public function test_retired_signature_policy_denies_reuse(): void
    {
        $this->save()->assertCreated();
        $signature = UserSignature::firstOrFail();
        $this->deleteJson('/api/profile/signature', ['expected_signature' => $signature->uuid])->assertNoContent();
        $this->assertFalse($this->owner->can('view', $signature->fresh()));
        $this->assertFalse($this->owner->can('delete', $signature->fresh()));
    }

    public function test_migration_is_reversible(): void
    {
        $migration = require database_path('migrations/2026_11_08_000002_create_user_signatures_table.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('user_signatures'));
        $migration->up();
        $this->assertTrue(Schema::hasTable('user_signatures'));
    }
}
