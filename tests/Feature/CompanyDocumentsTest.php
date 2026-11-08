<?php

namespace Tests\Feature;

use App\Models\CompanyDocument;
use App\Models\Role;
use App\Models\User;
use App\Services\CompanyDocumentContentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CompanyDocumentsTest extends TestCase
{
    private User $admin;

    private User $superadmin;

    private User $reviewer;

    private User $manager;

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
        foreach ([
            '0001_01_01_000000_create_users_table.php',
            '2026_05_05_000001_add_name_parts_to_users_table.php',
            '2026_05_04_060000_create_roles_table.php',
            '2026_05_04_060001_create_role_user_table.php',
            '2026_11_08_000001_create_company_documents_tables.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        $this->admin = $this->user('admin');
        $this->superadmin = $this->user('super_admin');
        $this->reviewer = $this->user('employee');
        $this->manager = $this->user('manager');
        $this->other = $this->user('team_lead');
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

    private function body(string $text = 'Company policy'): array
    {
        return [
            'title' => 'Code of Conduct', 'category' => 'Company Policy', 'header' => 'TimeSync',
            'content' => ['type' => 'doc', 'content' => [
                ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]],
            ]],
        ];
    }

    private function createDocument(): CompanyDocument
    {
        $response = $this->actingAs($this->admin)->postJson('/api/company-documents', $this->body())
            ->assertCreated()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.version', 1);

        return CompanyDocument::where('uuid', $response->json('data.uuid'))->firstOrFail();
    }

    private function assign(CompanyDocument $document): void
    {
        $this->actingAs($this->admin)->postJson('/api/company-documents/'.$document->uuid.'/assign', [
            'lock_version' => $document->fresh()->lock_version,
            'reviewer_id' => $this->reviewer->id, 'approver_id' => $this->manager->id,
        ])->assertOk();
    }

    private function transition(CompanyDocument $document, User $actor, string $action, string $status): void
    {
        $this->actingAs($actor)->postJson('/api/company-documents/'.$document->uuid.'/workflow', [
            'lock_version' => $document->fresh()->lock_version, 'action' => $action,
        ])->assertOk()->assertJsonPath('data.status', $status);
    }

    public function test_management_page_and_api_are_admin_only(): void
    {
        $this->getJson('/api/company-documents')->assertUnauthorized();
        foreach ([$this->reviewer, $this->manager, $this->other] as $user) {
            $this->assertFalse($user->can('viewAny', CompanyDocument::class));
            $response = $this->actingAs($user, 'web')->get('/admin/company-documents');
            $this->assertSame(403, $response->status(), 'Management page access for '.$user->roles->first()->slug);
            $this->getJson('/api/company-documents')->assertForbidden();
            $this->postJson('/api/company-documents', $this->body())->assertForbidden();
            $this->getJson('/api/company-documents/assignees')->assertForbidden();
        }
        foreach ([$this->admin, $this->superadmin] as $user) {
            $this->actingAs($user)->getJson('/api/company-documents')->assertOk()->assertJsonStructure(['data', 'meta', 'links']);
        }
    }

    public function test_assigned_users_complete_workflow_without_management_access(): void
    {
        $document = $this->createDocument();
        $this->actingAs($this->other)->getJson('/api/company-documents/'.$document->uuid)->assertForbidden();
        $this->assign($document);
        $this->actingAs($this->admin)->getJson('/api/company-documents/'.$document->id)->assertNotFound();
        $this->transition($document, $this->admin, 'submit_review', 'in_review');
        $this->actingAs($this->reviewer)->getJson('/api/company-documents/tasks')->assertOk()->assertJsonCount(1, 'data');
        $this->putJson('/api/company-documents/'.$document->uuid, [
            ...$this->body('Unauthorized edit'), 'lock_version' => $document->fresh()->lock_version,
        ])->assertForbidden();
        $this->postJson('/api/company-documents/'.$document->uuid.'/workflow', [
            'action' => 'approve', 'lock_version' => $document->fresh()->lock_version,
        ])->assertForbidden();
        $this->transition($document, $this->reviewer, 'review', 'reviewed');
        $this->actingAs($this->reviewer)->getJson('/api/company-documents/tasks')->assertJsonCount(0, 'data');
        $this->transition($document, $this->admin, 'submit_approval', 'pending_approval');
        $this->actingAs($this->manager)->getJson('/api/company-documents/tasks')->assertJsonCount(1, 'data');
        $this->transition($document, $this->manager, 'approve', 'approved');
        $this->actingAs($this->admin)->getJson('/api/company-documents/'.$document->uuid.'/events')
            ->assertOk()->assertJsonCount(6, 'data')->assertJsonStructure(['meta', 'links']);
    }

    public function test_assignment_validation_and_invalid_transitions(): void
    {
        $document = $this->createDocument();
        $this->actingAs($this->admin)->postJson('/api/company-documents/'.$document->uuid.'/assign', [
            'lock_version' => 1, 'reviewer_id' => $this->other->id, 'approver_id' => $this->reviewer->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('approver_id');
        $this->postJson('/api/company-documents/'.$document->uuid.'/workflow', [
            'lock_version' => 1, 'action' => 'submit_review',
        ])->assertUnprocessable()->assertJsonValidationErrors('action');
        $this->postJson('/api/company-documents/'.$document->uuid.'/workflow', [
            'lock_version' => 1, 'action' => 'approve',
        ])->assertUnprocessable()->assertJsonValidationErrors('action');
        $this->assign($document);
        $this->transition($document, $this->admin, 'submit_review', 'in_review');
        $this->postJson('/api/company-documents/'.$document->uuid.'/assign', [
            'lock_version' => $document->fresh()->lock_version, 'reviewer_id' => $this->other->id, 'approver_id' => $this->manager->id,
        ])->assertUnprocessable();
        $this->actingAs($this->other)->postJson('/api/company-documents/'.$document->uuid.'/workflow', [
            'lock_version' => $document->fresh()->lock_version, 'action' => 'review',
        ])->assertForbidden();
    }

    public function test_unassigned_manager_cannot_view_edit_review_or_approve_document(): void
    {
        $document = $this->createDocument();
        $this->actingAs($this->admin)->postJson('/api/company-documents/'.$document->uuid.'/assign', [
            'lock_version' => 1, 'reviewer_id' => $this->reviewer->id, 'approver_id' => $this->superadmin->id,
        ])->assertOk();
        $this->transition($document, $this->admin, 'submit_review', 'in_review');
        $this->actingAs($this->manager)->getJson('/api/company-documents/'.$document->uuid)->assertForbidden();
        $this->getJson('/api/company-documents/'.$document->uuid.'/events')->assertForbidden();
        $this->putJson('/api/company-documents/'.$document->uuid, [
            ...$this->body('Unauthorized'), 'lock_version' => $document->fresh()->lock_version,
        ])->assertForbidden();
        $this->postJson('/api/company-documents/'.$document->uuid.'/workflow', [
            'lock_version' => $document->fresh()->lock_version, 'action' => 'review',
        ])->assertForbidden();
        $this->transition($document, $this->reviewer, 'review', 'reviewed');
        $this->transition($document, $this->admin, 'submit_approval', 'pending_approval');
        $this->actingAs($this->manager)->postJson('/api/company-documents/'.$document->uuid.'/workflow', [
            'lock_version' => $document->fresh()->lock_version, 'action' => 'approve',
        ])->assertForbidden();
        $this->assertSame('pending_approval', $document->fresh()->status);
    }

    public function test_existing_global_policy_bypass_remains_for_other_resources(): void
    {
        $this->assertTrue($this->manager->can('viewAny', User::class));
        $this->assertTrue($this->admin->can('viewAny', User::class));
        $this->assertFalse($this->manager->can('viewAny', CompanyDocument::class));
    }

    public function test_admin_and_superadmin_can_approve_their_own_document(): void
    {
        $document = $this->createDocument();
        foreach ([$this->admin, $this->superadmin] as $actor) {
            $this->actingAs($actor)->postJson('/api/company-documents/'.$document->uuid.'/assign', [
                'lock_version' => $document->fresh()->lock_version, 'reviewer_id' => $actor->id, 'approver_id' => $actor->id,
            ])->assertOk();
            $this->transition($document, $actor, 'submit_review', 'in_review');
            $this->transition($document, $actor, 'review', 'reviewed');
            $this->transition($document, $actor, 'submit_approval', 'pending_approval');
            $this->transition($document, $actor, 'approve', 'approved');
            $this->actingAs($actor)->postJson('/api/company-documents/'.$document->uuid.'/workflow', [
                'lock_version' => $document->fresh()->lock_version, 'action' => 'request_changes', 'comment' => 'Update this policy.',
            ])->assertOk()->assertJsonPath('data.status', 'draft');
        }
    }

    public function test_saved_edits_invalidate_approval_and_preserve_original_snapshot(): void
    {
        $document = $this->createDocument();
        $this->assign($document);
        $this->transition($document, $this->admin, 'submit_review', 'in_review');
        $this->transition($document, $this->reviewer, 'review', 'reviewed');
        $this->transition($document, $this->admin, 'submit_approval', 'pending_approval');
        $this->transition($document, $this->manager, 'approve', 'approved');
        $original = $document->versions()->firstOrFail();
        $this->actingAs($this->admin)->putJson('/api/company-documents/'.$document->uuid, [
            ...$this->body('Revised company policy'), 'lock_version' => $document->fresh()->lock_version,
        ])->assertOk()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.version', 2);
        $this->assertSame($original->content_hash, $original->fresh()->content_hash);
        $this->assertSame(2, $document->versions()->count());
        $this->assertNotSame($original->content_hash, $document->versions()->orderByDesc('id')->first()->content_hash);
    }

    public function test_stale_edits_assignments_and_actions_are_rejected_without_partial_writes(): void
    {
        $document = $this->createDocument();
        $this->assign($document);
        $this->actingAs($this->admin)->putJson('/api/company-documents/'.$document->uuid, [
            ...$this->body('Stale content'), 'lock_version' => 1,
        ])->assertStatus(409);
        $this->postJson('/api/company-documents/'.$document->uuid.'/assign', [
            'lock_version' => 1, 'reviewer_id' => $this->other->id, 'approver_id' => $this->manager->id,
        ])->assertStatus(409);
        $this->postJson('/api/company-documents/'.$document->uuid.'/workflow', [
            'lock_version' => 1, 'action' => 'submit_review',
        ])->assertStatus(409);
        $this->assertSame('draft', $document->fresh()->status);
        $this->assertSame(1, $document->versions()->count());
        $this->assertSame(2, $document->events()->count());
    }

    public function test_request_changes_requires_comment_and_returns_to_draft(): void
    {
        $document = $this->createDocument();
        $this->assign($document);
        $this->transition($document, $this->admin, 'submit_review', 'in_review');
        $this->actingAs($this->reviewer)->postJson('/api/company-documents/'.$document->uuid.'/workflow', [
            'lock_version' => $document->fresh()->lock_version, 'action' => 'request_changes',
        ])->assertUnprocessable()->assertJsonValidationErrors('comment');
        $this->postJson('/api/company-documents/'.$document->uuid.'/workflow', [
            'lock_version' => $document->fresh()->lock_version, 'action' => 'request_changes', 'comment' => 'Clarify the policy.',
        ])->assertOk()->assertJsonPath('data.status', 'draft');
    }

    public function test_demoted_approver_loses_task_and_approval_access(): void
    {
        $document = $this->createDocument();
        $this->assign($document);
        $this->transition($document, $this->admin, 'submit_review', 'in_review');
        $this->transition($document, $this->reviewer, 'review', 'reviewed');
        $this->transition($document, $this->admin, 'submit_approval', 'pending_approval');
        $this->manager->roles()->sync([$this->reviewer->roles->first()->id]);
        $manager = $this->manager->fresh();
        $this->actingAs($manager)->getJson('/api/company-documents/tasks')->assertJsonCount(0, 'data');
        $this->getJson('/api/company-documents/'.$document->uuid)->assertForbidden();
        $this->postJson('/api/company-documents/'.$document->uuid.'/workflow', [
            'lock_version' => $document->fresh()->lock_version, 'action' => 'approve',
        ])->assertForbidden();
    }

    public function test_invalid_content_is_rejected_and_text_is_escaped(): void
    {
        $this->actingAs($this->admin)->postJson('/api/company-documents', [
            ...$this->body(), 'content' => ['type' => 'doc', 'content' => [['type' => 'script']]],
        ])->assertUnprocessable()->assertJsonValidationErrors('content');
        $bad = $this->body();
        $bad['content']['content'][0]['content'][0]['marks'] = [
            ['type' => 'textStyle', 'attrs' => ['color' => 'red;position:fixed']],
        ];
        $this->postJson('/api/company-documents', $bad)->assertUnprocessable()->assertJsonValidationErrors('content');
        $bad['content'] = ['type' => 'doc', 'content' => [['type' => 'image', 'attrs' => ['src' => 'javascript:alert(1)']]]];
        $this->postJson('/api/company-documents', $bad)->assertUnprocessable()->assertJsonValidationErrors('content');
        $bad['content'] = ['type' => 'doc', 'content' => [['type' => 'image', 'attrs' => ['src' => 'data:image/png;base64,bm90YW5pbWFnZQ==']]]];
        $this->postJson('/api/company-documents', $bad)->assertUnprocessable()->assertJsonValidationErrors('content');
        $response = $this->postJson('/api/company-documents', $this->body('<script>alert("x")</script>'))->assertCreated();
        $this->assertStringNotContainsString('<script>', $response->json('data.html'));
        $this->assertStringContainsString('&lt;script&gt;', $response->json('data.html'));
    }

    public function test_rich_formatting_tables_and_images_render_safely(): void
    {
        $content = ['type' => 'doc', 'content' => [
            ['type' => 'heading', 'attrs' => ['level' => 2, 'textAlign' => 'center'], 'content' => [
                ['type' => 'text', 'text' => 'Policy', 'marks' => [
                    ['type' => 'bold'], ['type' => 'textStyle', 'attrs' => ['fontFamily' => 'Georgia', 'fontSize' => '14pt', 'color' => '#123456']],
                ]],
            ]],
            ['type' => 'table', 'content' => [['type' => 'tableRow', 'content' => [
                ['type' => 'tableHeader', 'attrs' => ['colspan' => 1, 'rowspan' => 1], 'content' => [['type' => 'paragraph']]],
                ['type' => 'tableCell', 'content' => [['type' => 'paragraph']]],
            ]]]],
            ['type' => 'image', 'attrs' => ['src' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a7XcAAAAASUVORK5CYII=', 'alt' => 'Logo']],
        ]];
        $service = app(CompanyDocumentContentService::class);
        $service->validate($content);
        $html = $service->render($content);
        $this->assertStringContainsString('<h2 style="text-align:center">', $html);
        $this->assertStringContainsString('font-family:Georgia;font-size:14pt;color:#123456;', $html);
        $this->assertStringContainsString('<table>', $html);
        $this->assertStringContainsString('<img src="data:image/png;base64,', $html);
    }

    public function test_lists_are_paginated_filtered_and_do_not_return_document_content(): void
    {
        $this->createDocument();
        $this->actingAs($this->admin)->getJson('/api/company-documents?search=Conduct&status=draft')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.content')->assertJsonMissingPath('data.0.html')
            ->assertJsonPath('meta.per_page', 15);
        $this->getJson('/api/company-documents?status=unknown')->assertUnprocessable();
        $response = $this->getJson('/api/company-documents/assignees?approval_only=1')->assertOk();
        $this->assertCount(3, $response->json('data'));
        foreach ($response->json('data') as $user) {
            $this->assertTrue($user['can_approve']);
        }
    }

    public function test_empty_document_can_be_drafted_but_not_submitted_or_released(): void
    {
        $response = $this->actingAs($this->admin)->postJson('/api/company-documents', [
            ...$this->body(), 'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph']]],
        ])->assertCreated();
        $document = CompanyDocument::where('uuid', $response->json('data.uuid'))->firstOrFail();
        $this->assign($document);
        $this->postJson('/api/company-documents/'.$document->uuid.'/workflow', [
            'action' => 'submit_review', 'lock_version' => $document->fresh()->lock_version,
        ])->assertUnprocessable()->assertJsonValidationErrors('content');
        $this->postJson('/api/company-documents/'.$document->uuid.'/workflow', [
            'action' => 'release', 'lock_version' => $document->fresh()->lock_version,
        ])->assertUnprocessable()->assertJsonValidationErrors('action');
    }

    public function test_migration_can_be_reversed_and_reapplied(): void
    {
        $migration = require database_path('migrations/2026_11_08_000001_create_company_documents_tables.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('company_documents'));
        $migration->up();
        $this->assertTrue(Schema::hasTable('company_documents'));
    }
}
