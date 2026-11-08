<?php

namespace Tests\Feature;

use App\Models\CompanyDocument;
use App\Models\CompanyDocumentRecipient;
use App\Models\CompanyDocumentRelease;
use App\Models\Role;
use App\Models\User;
use App\Models\UserSignature;
use App\Notifications\CompanyDocumentReleasedMailNotification;
use App\Services\CompanyDocumentReleaseService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CompanyDocumentReleasesTest extends TestCase
{
    private User $admin;

    private User $employee;

    private User $manager;

    private string $disk;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.foreign_key_constraints' => true,
            'queue.connections.database.connection' => null,
            'queue.connections.database.driver' => 'database',
            'mail.default' => 'array',
        ]);
        DB::purge('sqlite');
        foreach ([
            '0001_01_01_000000_create_users_table.php', '2026_05_05_000001_add_name_parts_to_users_table.php',
            '0001_01_01_000002_create_jobs_table.php',
            '2026_05_04_060000_create_roles_table.php', '2026_05_04_060001_create_role_user_table.php',
            '2026_05_07_042926_create_notifications_table.php',
            '2026_11_08_000001_create_company_documents_tables.php', '2026_11_08_000002_create_user_signatures_table.php',
            '2026_11_08_000003_create_company_document_releases_tables.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        $this->disk = 'release-qa-'.Str::uuid();
        Storage::fake($this->disk, ['throw' => true]);
        config(['filesystems.disks.signatures' => config('filesystems.disks.'.$this->disk)]);
        Storage::set('signatures', Storage::disk($this->disk));
        $this->admin = $this->user('admin');
        $this->employee = $this->user('employee');
        $this->manager = $this->user('manager');
    }

    protected function tearDown(): void
    {
        Storage::disk($this->disk)->deleteDirectory('');
        DB::purge('sqlite');
        parent::tearDown();
    }

    private function user(string $slug): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::firstOrCreate(['slug' => $slug], ['name' => $slug]));

        return $user;
    }

    private function document(): CompanyDocument
    {
        $response = $this->actingAs($this->admin)->postJson('/api/company-documents', [
            'title' => 'Company Policy', 'category' => 'Policy', 'header' => 'TimeSync',
            'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Read this policy.']]]]],
        ])->assertCreated();
        $document = CompanyDocument::where('uuid', $response->json('data.uuid'))->firstOrFail();
        $this->postJson('/api/company-documents/'.$document->uuid.'/assign', [
            'lock_version' => 1, 'reviewer_id' => $this->admin->id, 'approver_id' => $this->admin->id,
        ])->assertOk();
        foreach (['submit_review', 'review', 'submit_approval', 'approve'] as $action) {
            $this->postJson('/api/company-documents/'.$document->uuid.'/workflow', [
                'action' => $action, 'lock_version' => $document->fresh()->lock_version,
            ])->assertOk();
        }

        return $document->fresh();
    }

    private function release(?CompanyDocument $document = null): CompanyDocumentRelease
    {
        $document ??= $this->document();
        $response = $this->actingAs($this->admin)->postJson('/api/company-documents/'.$document->uuid.'/release', [
            'lock_version' => $document->fresh()->lock_version, 'confirm_release' => true,
        ])->assertCreated()->assertJsonPath('data.recipients_count', 3)->assertJsonPath('data.signed_count', 0);

        return CompanyDocumentRelease::where('uuid', $response->json('data.uuid'))->firstOrFail();
    }

    private function signature(User $user, ?string $expected = null): UserSignature
    {
        $response = $this->actingAs($user)->post('/api/profile/signature', [
            'signature' => UploadedFile::fake()->image('signature.png', 300, 100), 'expected_signature' => $expected,
        ], ['Accept' => 'application/json'])->assertCreated();

        return UserSignature::where('uuid', $response->json('data.uuid'))->firstOrFail();
    }

    private function signingBody(CompanyDocumentRelease $release, UserSignature $signature): array
    {
        return ['consent' => true, 'password' => 'password', 'signature_uuid' => $signature->uuid, 'content_hash' => $release->content_hash];
    }

    public function test_release_snapshots_all_registered_users_and_sends_database_notifications(): void
    {
        $release = $this->release();
        $this->assertSame('released', $release->document->status);
        $this->assertSame(3, $release->recipients()->count());
        foreach ([$this->admin, $this->employee, $this->manager] as $user) {
            $notification = $user->notifications()->firstOrFail();
            $this->assertSame($release->uuid, $notification->data['release_uuid']);
            $this->assertSame('/company-documents?release='.$release->uuid, $notification->data['url']);
        }
        $late = $this->user('employee');
        $this->actingAs($late)->getJson('/api/company-document-releases')->assertJsonCount(0, 'data');
        $this->getJson('/api/company-document-releases/'.$release->uuid)->assertForbidden();
        $this->assertFalse($late->can('sign', $release));
        $lateAdmin = $this->user('admin');
        $this->assertTrue($lateAdmin->can('track', $release));
        $this->assertFalse($lateAdmin->can('sign', $release));
    }

    public function test_only_admin_can_release_approved_versions_with_explicit_confirmation(): void
    {
        $document = $this->document();
        $this->actingAs($this->manager)->postJson('/api/company-documents/'.$document->uuid.'/release', [
            'lock_version' => $document->lock_version, 'confirm_release' => true,
        ])->assertForbidden();
        $this->actingAs($this->admin)->postJson('/api/company-documents/'.$document->uuid.'/release', [
            'lock_version' => $document->lock_version, 'confirm_release' => false,
        ])->assertUnprocessable()->assertJsonValidationErrors('confirm_release');
        $this->postJson('/api/company-documents/'.$document->uuid.'/release', [
            'lock_version' => 1, 'confirm_release' => true,
        ])->assertStatus(409);
        $document->update(['status' => 'draft']);
        $this->postJson('/api/company-documents/'.$document->uuid.'/release', [
            'lock_version' => $document->lock_version, 'confirm_release' => true,
        ])->assertUnprocessable();
        $this->assertSame(0, CompanyDocumentRelease::count());
    }

    public function test_signing_requires_consent_password_and_current_saved_signature(): void
    {
        $release = $this->release();
        $signature = $this->signature($this->employee);
        $body = $this->signingBody($release, $signature);
        $url = '/api/company-document-releases/'.$release->uuid.'/sign';
        $this->actingAs($this->employee)->postJson($url, [...$body, 'consent' => false])
            ->assertUnprocessable()->assertJsonValidationErrors('consent');
        $this->postJson($url, [...$body, 'password' => 'wrong'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->postJson($url, [...$body, 'signature_uuid' => (string) Str::uuid()])->assertStatus(409);
        $this->postJson($url, [...$body, 'content_hash' => str_repeat('0', 64)])->assertStatus(409);
        $this->postJson($url, $body)->assertOk()->assertJsonPath('data.signing_status', 'signed')
            ->assertJsonPath('data.signed_count', 1)->assertJsonPath('data.signature.consent', CompanyDocumentReleaseService::CONSENT);
        $this->assertSame(1, CompanyDocumentRecipient::whereNotNull('signed_at')->count());
        $recipient = $release->recipients()->where('user_id', $this->employee->id)->firstOrFail();
        $this->assertSame($signature->id, $recipient->user_signature_id);
        $this->assertSame($signature->content_hash, $recipient->signature_hash);
        $this->assertSame($this->employee->name, $recipient->signer_name);
        $raw = DB::table('company_document_recipients')->where('id', $recipient->id)->value('signature_image');
        $this->assertStringNotContainsString('data:image/png', $raw);
        $this->assertStringStartsWith('data:image/png;base64,', $recipient->signature_image);
    }

    public function test_rate_limit_restricts_password_attempts(): void
    {
        $release = $this->release();
        $signature = $this->signature($this->employee);
        $body = [...$this->signingBody($release, $signature), 'password' => 'wrong'];
        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($this->employee)->postJson('/api/company-document-releases/'.$release->uuid.'/sign', $body)->assertUnprocessable();
        }
        $this->postJson('/api/company-document-releases/'.$release->uuid.'/sign', $body)->assertStatus(429);
    }

    public function test_duplicate_signing_does_not_overwrite_evidence(): void
    {
        $release = $this->release();
        $signature = $this->signature($this->employee);
        $this->actingAs($this->employee)->postJson('/api/company-document-releases/'.$release->uuid.'/sign', $this->signingBody($release, $signature))->assertOk();
        $old = $release->recipients()->where('user_id', $this->employee->id)->firstOrFail()->evidence_hash;
        $this->postJson('/api/company-document-releases/'.$release->uuid.'/sign', $this->signingBody($release, $signature))->assertStatus(409);
        $this->assertSame($old, $release->recipients()->where('user_id', $this->employee->id)->firstOrFail()->evidence_hash);
    }

    public function test_recipient_isolation_and_admin_tracking_do_not_expose_other_signature_images(): void
    {
        $release = $this->release();
        $signature = $this->signature($this->employee);
        $this->actingAs($this->employee)->postJson('/api/company-document-releases/'.$release->uuid.'/sign', $this->signingBody($release, $signature))->assertOk();
        $this->getJson('/api/company-document-releases/'.$release->uuid.'/recipients')->assertForbidden();
        $this->actingAs($this->manager)->getJson('/api/company-document-releases/'.$release->uuid.'/recipients')->assertForbidden();
        $this->getJson('/api/company-document-releases/'.$release->uuid)->assertJsonMissingPath('data.signature');
        $this->actingAs($this->admin)->getJson('/api/company-document-releases/'.$release->uuid.'/recipients?status=signed')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.signature_image')->assertJsonStructure(['meta', 'links']);
        $this->getJson('/api/company-document-releases/'.$release->id)->assertNotFound();
        $this->getJson('/api/company-document-releases/'.$release->uuid)->assertJsonMissingPath('data.signature');
    }

    public function test_signature_retirement_does_not_change_previously_signed_copy(): void
    {
        $release = $this->release();
        $signature = $this->signature($this->employee);
        $response = $this->actingAs($this->employee)->postJson('/api/company-document-releases/'.$release->uuid.'/sign', $this->signingBody($release, $signature))->assertOk();
        $image = $response->json('data.signature.image');
        $this->signature($this->employee, $signature->uuid);
        Storage::disk('signatures')->put($signature->file_path, 'changed historical file');
        $this->actingAs($this->employee)->getJson('/api/company-document-releases/'.$release->uuid)->assertOk()
            ->assertJsonPath('data.signature.image', $image);
    }

    public function test_revision_preserves_old_release_and_requires_new_approval_and_signatures(): void
    {
        $document = $this->document();
        $release = $this->release($document);
        $signature = $this->signature($this->employee);
        $this->actingAs($this->employee)->postJson('/api/company-document-releases/'.$release->uuid.'/sign', $this->signingBody($release, $signature))->assertOk();
        $this->actingAs($this->admin)->putJson('/api/company-documents/'.$document->uuid, [
            'title' => 'Revised Company Policy', 'category' => 'Policy', 'header' => 'TimeSync',
            'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'New terms.']]]]],
            'lock_version' => $document->fresh()->lock_version,
        ])->assertOk()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.version', 2);
        $this->assertSame(1, $release->fresh()->documentVersion->version);
        $this->assertSame('Company Policy', $release->fresh()->documentVersion->title);
        $this->postJson('/api/company-documents/'.$document->uuid.'/release', [
            'lock_version' => $document->fresh()->lock_version, 'confirm_release' => true,
        ])->assertUnprocessable();
        foreach (['submit_review', 'review', 'submit_approval', 'approve'] as $action) {
            $this->postJson('/api/company-documents/'.$document->uuid.'/workflow', [
                'action' => $action, 'lock_version' => $document->fresh()->lock_version,
            ])->assertOk();
        }
        $newRelease = $this->release($document);
        $this->assertNotSame($release->uuid, $newRelease->uuid);
        $this->assertSame(0, $newRelease->recipients()->whereNotNull('signed_at')->count());
        $this->actingAs($this->employee)->getJson('/api/company-document-releases?status=signed')->assertJsonCount(1, 'data');
        $this->getJson('/api/company-document-releases?status=pending')->assertJsonCount(1, 'data');
    }

    public function test_missing_signature_or_corrupt_document_is_explicit_failure(): void
    {
        $release = $this->release();
        $this->actingAs($this->employee)->postJson('/api/company-document-releases/'.$release->uuid.'/sign', [
            'password' => 'password', 'consent' => true, 'signature_uuid' => (string) Str::uuid(), 'content_hash' => $release->content_hash,
        ])->assertUnprocessable()->assertJsonValidationErrors('signature_uuid');
        $signature = $this->signature($this->employee);
        $release->documentVersion->update(['title' => 'Tampered title']);
        $this->actingAs($this->employee)->getJson('/api/company-document-releases/'.$release->uuid)->assertStatus(500);
        $this->actingAs($this->employee)->postJson('/api/company-document-releases/'.$release->uuid.'/sign', $this->signingBody($release, $signature))->assertStatus(500);
        $this->assertSame(0, $release->recipients()->whereNotNull('signed_at')->count());
    }

    public function test_release_cannot_be_repeated_and_migration_is_reversible(): void
    {
        $document = $this->document();
        $this->release($document);
        $this->actingAs($this->admin)->postJson('/api/company-documents/'.$document->uuid.'/release', [
            'lock_version' => $document->fresh()->lock_version, 'confirm_release' => true,
        ])->assertUnprocessable();
        $this->assertSame(1, CompanyDocumentRelease::count());
        $migration = require database_path('migrations/2026_11_08_000003_create_company_document_releases_tables.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('company_document_releases'));
        $migration->up();
        $this->assertTrue(Schema::hasTable('company_document_releases'));
    }

    public function test_notification_failure_rolls_back_release_and_recipient_snapshot(): void
    {
        $document = $this->document();
        Notification::shouldReceive('send')->once()->andThrow(new \RuntimeException('Notification delivery failed.'));
        $this->actingAs($this->admin)->postJson('/api/company-documents/'.$document->uuid.'/release', [
            'lock_version' => $document->lock_version, 'confirm_release' => true,
        ])->assertStatus(500);
        $this->assertSame('approved', $document->fresh()->status);
        $this->assertSame(0, CompanyDocumentRelease::count());
        $this->assertSame(0, CompanyDocumentRecipient::count());
    }

    public function test_selected_release_notifies_only_selected_users_and_they_can_sign(): void
    {
        $document = $this->document();
        $response = $this->actingAs($this->admin)->postJson('/api/company-documents/'.$document->uuid.'/release', [
            'lock_version' => $document->lock_version, 'confirm_release' => true,
            'audience' => 'selected', 'recipient_ids' => [$this->employee->id],
        ])->assertCreated()->assertJsonPath('data.recipients_count', 1)->assertJsonPath('data.signing_status', 'not_a_recipient');
        $release = CompanyDocumentRelease::where('uuid', $response->json('data.uuid'))->firstOrFail();
        $this->assertSame([$this->employee->id], $release->recipients()->pluck('user_id')->all());
        $this->assertSame(1, $this->employee->notifications()->count());
        $this->assertSame(0, $this->admin->notifications()->count());
        $this->assertSame(0, $this->manager->notifications()->count());
        $this->assertSame(1, DB::table('jobs')->count());
        $job = Queue::connection('database')->pop();
        $job->fire();
        $job->delete();
        $messages = Mail::mailer()->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $this->assertSame($this->employee->email, $messages[0]->getOriginalMessage()->getTo()[0]->getAddress());
        $this->actingAs($this->manager)->getJson('/api/company-document-releases')->assertJsonCount(0, 'data');
        $this->getJson('/api/company-document-releases/'.$release->uuid)->assertForbidden();
        $this->assertFalse($this->manager->can('sign', $release));
        $this->assertFalse($this->admin->can('sign', $release));
        $this->actingAs($this->admin)->getJson('/api/company-document-releases/'.$release->uuid.'/recipients')
            ->assertOk()->assertJsonCount(1, 'data');
        $signature = $this->signature($this->employee);
        $this->postJson('/api/company-document-releases/'.$release->uuid.'/sign', $this->signingBody($release, $signature))
            ->assertOk()->assertJsonPath('data.signing_status', 'signed');
        $managerSignature = $this->signature($this->manager);
        $this->postJson('/api/company-document-releases/'.$release->uuid.'/sign', $this->signingBody($release, $managerSignature))
            ->assertForbidden();
        $this->assertSame('selected', $document->events()->where('action', 'released')->firstOrFail()->details['audience']);
    }

    public function test_release_rejects_empty_duplicate_missing_and_incompatible_recipients(): void
    {
        $document = $this->document();
        $body = ['lock_version' => $document->lock_version, 'confirm_release' => true, 'audience' => 'selected'];
        $url = '/api/company-documents/'.$document->uuid.'/release';
        foreach ([
            [],
            ['recipient_ids' => []],
            ['recipient_ids' => [$this->employee->id, $this->employee->id]],
            ['recipient_ids' => [999999]],
            ['recipient_ids' => ['invalid']],
            ['audience' => 'all', 'recipient_ids' => [$this->employee->id]],
            ['audience' => 'unknown'],
        ] as $invalid) {
            $this->actingAs($this->admin)->postJson($url, [...$body, ...$invalid])->assertUnprocessable();
        }
        $this->assertSame(0, CompanyDocumentRelease::count());
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame('approved', $document->fresh()->status);
    }

    public function test_all_release_queues_separate_html_emails_with_authenticated_signing_link(): void
    {
        $release = $this->release();
        $this->assertSame(3, DB::table('jobs')->count());
        $transport = Mail::mailer()->getSymfonyTransport();
        $this->assertCount(0, $transport->messages());
        while ($job = Queue::connection('database')->pop()) {
            $job->fire();
            $job->delete();
        }
        $messages = $transport->messages();
        $this->assertCount(3, $messages);
        $emails = [];
        foreach ($messages as $message) {
            $email = $message->getOriginalMessage();
            $this->assertCount(1, $email->getTo());
            $emails[] = $email->getTo()[0]->getAddress();
            $this->assertSame('Signature requested: Company Policy', $email->getSubject());
            $html = $email->getHtmlBody();
            $this->assertStringContainsString(url('/company-documents?release='.$release->uuid), $html);
            $this->assertStringContainsString('Open document &amp; sign', $html);
            $this->assertStringContainsString('Version 1', $html);
            $this->assertStringContainsString('does not sign', $html);
            $this->assertStringNotContainsString('data:image', $html);
            $this->assertStringNotContainsString('<input', $html);
        }
        $this->assertEqualsCanonicalizing([$this->admin->email, $this->employee->email, $this->manager->email], $emails);
        $this->get('/company-documents?release='.$release->uuid)->assertOk();
        auth()->forgetGuards();
        $this->get('/company-documents?release='.$release->uuid)->assertRedirect('/login');
    }

    public function test_email_queue_failure_rolls_back_release_notifications_and_recipients(): void
    {
        $document = $this->document();
        Schema::drop('jobs');
        $this->actingAs($this->admin)->postJson('/api/company-documents/'.$document->uuid.'/release', [
            'lock_version' => $document->lock_version, 'confirm_release' => true,
        ])->assertStatus(500);
        $this->assertSame('approved', $document->fresh()->status);
        $this->assertSame(0, CompanyDocumentRelease::count());
        $this->assertSame(0, CompanyDocumentRecipient::count());
        $this->assertSame(0, DB::table('notifications')->count());
    }

    public function test_notification_retries_and_reports_terminal_mail_failure_without_changing_release(): void
    {
        $release = $this->release();
        $notification = new CompanyDocumentReleasedMailNotification($release);
        $this->assertSame(3, $notification->tries);
        $this->assertSame([60, 300], $notification->backoff());
        $this->assertSame('database', $notification->connection);
        $this->assertFalse($notification->afterCommit);
        Mail::shouldReceive('mailer')->once()->andThrow(new \RuntimeException('Mail provider unavailable.'));
        try {
            Queue::connection('database')->pop()->fire();
            $this->fail('Mail failure must propagate to the queue worker.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Mail provider unavailable.', $exception->getMessage());
            Log::shouldReceive('error')->once()->with('Company document email delivery failed after retries.', [
                'release_uuid' => $release->uuid, 'exception' => $exception,
            ]);
            $notification->failed($exception);
        }
        $this->assertSame('released', $release->document->status);
        $this->assertSame(3, $release->recipients()->count());
        $this->assertSame(3, DB::table('notifications')->count());
    }

    public function test_email_template_escapes_document_title_and_recipient_name(): void
    {
        $release = $this->release();
        $release->documentVersion->title = '<script>alert("title")</script>';
        $user = $this->employee;
        $user->first_name = '<img src=x onerror=alert(1)>';
        $mail = (new CompanyDocumentReleasedMailNotification($release))->toMail($user);
        $html = view($mail->view, $mail->viewData)->render();
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function test_release_requires_transactional_database_queue(): void
    {
        $document = $this->document();
        config(['queue.connections.database.connection' => 'another-database']);
        $this->actingAs($this->admin)->postJson('/api/company-documents/'.$document->uuid.'/release', [
            'lock_version' => $document->lock_version, 'confirm_release' => true,
        ])->assertStatus(500);
        $this->assertSame('approved', $document->fresh()->status);
        $this->assertSame(0, CompanyDocumentRelease::count());
        $this->assertSame(0, DB::table('jobs')->count());
    }
}
