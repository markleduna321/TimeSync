<?php

namespace App\Services;

use App\Models\CompanyDocument;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CompanyDocumentService
{
    public function __construct(private CompanyDocumentContentService $content) {}

    public function create(User $actor, array $data): CompanyDocument
    {
        return DB::transaction(function () use ($actor, $data) {
            $document = CompanyDocument::create([...$data, 'creator_id' => $actor->id]);
            $this->snapshot($document, $actor);
            $this->event($document, $actor, 'created', null);

            return $document;
        });
    }

    public function update(CompanyDocument $document, User $actor, array $data): CompanyDocument
    {
        return $this->mutate($document, $actor, $data, function ($locked) use ($actor, $data) {
            Gate::forUser($actor)->authorize('update', $locked);
            $this->expectStatus($locked, ['draft', 'in_review', 'reviewed', 'pending_approval', 'approved', 'released']);
            $from = $locked->status;
            $locked->fill(collect($data)->only(['title', 'category', 'header', 'content'])->all());
            if (! $locked->isDirty(['title', 'category', 'header', 'content'])) {
                throw ValidationException::withMessages(['content' => 'There are no content changes to save.']);
            }
            $locked->status = 'draft';
            $locked->version++;
            $locked->save();
            $this->snapshot($locked, $actor);
            $this->event($locked, $actor, 'edited', $from);
        });
    }

    public function assign(CompanyDocument $document, User $actor, array $data): CompanyDocument
    {
        return $this->mutate($document, $actor, $data, function ($locked) use ($actor, $data) {
            Gate::forUser($actor)->authorize('assign', $locked);
            $this->expectStatus($locked, ['draft']);
            $approver = User::findOrFail($data['approver_id']);
            if (! $approver->hasAnyRole(['manager', 'admin', 'super_admin'])) {
                throw ValidationException::withMessages(['approver_id' => 'Approvers must be managers, admins, or superadmins.']);
            }
            User::findOrFail($data['reviewer_id']);
            $locked->fill(collect($data)->only(['reviewer_id', 'approver_id'])->all())->save();
            $this->event($locked, $actor, 'assigned', $locked->status, null, [
                'reviewer_id' => $locked->reviewer_id, 'approver_id' => $locked->approver_id,
                'reviewer_name' => User::findOrFail($locked->reviewer_id)->name,
                'approver_name' => $approver->name,
            ]);
        });
    }

    public function workflow(CompanyDocument $document, User $actor, array $data): CompanyDocument
    {
        return $this->mutate($document, $actor, $data, function ($locked) use ($actor, $data) {
            $action = $data['action'];
            $from = $locked->status;
            if ($action === 'request_changes') {
                $this->expectStatus($locked, ['in_review', 'reviewed', 'pending_approval', 'approved']);
                Gate::forUser($actor)->authorize(
                    $from === 'in_review' ? 'review' : ($from === 'reviewed' ? 'update' : 'approve'),
                    $locked
                );
                $to = 'draft';
            } else {
                [$expected, $to, $ability] = [
                    'submit_review' => ['draft', 'in_review', 'update'],
                    'review' => ['in_review', 'reviewed', 'review'],
                    'submit_approval' => ['reviewed', 'pending_approval', 'update'],
                    'approve' => ['pending_approval', 'approved', 'approve'],
                ][$action];
                Gate::forUser($actor)->authorize($ability, $locked);
                $this->expectStatus($locked, [$expected]);
                if ($action === 'submit_review') {
                    if (! $locked->reviewer_id || ! $locked->approver_id) {
                        throw ValidationException::withMessages(['action' => 'Assign a reviewer and approver before submitting.']);
                    }
                    if (! $this->content->hasText($locked->content)) {
                        throw ValidationException::withMessages(['content' => 'Add document text before submitting for review.']);
                    }
                }
                if (in_array($action, ['submit_review', 'submit_approval'], true)
                    && ! User::findOrFail($locked->approver_id)->hasAnyRole(['manager', 'admin', 'super_admin'])) {
                    throw ValidationException::withMessages(['approver_id' => 'The assigned approver is no longer eligible. Return to draft and reassign.']);
                }
            }
            $locked->status = $to;
            $locked->save();
            $this->event($locked, $actor, $action, $from, $data['comment'] ?? null);
        });
    }

    private function mutate(CompanyDocument $document, User $actor, array $data, callable $callback): CompanyDocument
    {
        return DB::transaction(function () use ($document, $data, $callback) {
            $locked = CompanyDocument::whereKey($document->id)->lockForUpdate()->firstOrFail();
            if ($locked->lock_version !== (int) $data['lock_version']) {
                abort(409, 'This document changed. Reload it before continuing; your changes were not saved.');
            }
            $callback($locked);
            $locked->increment('lock_version');

            return $locked->refresh();
        });
    }

    private function expectStatus(CompanyDocument $document, array $statuses): void
    {
        if (! in_array($document->status, $statuses, true)) {
            throw ValidationException::withMessages(['action' => 'This action is not available in the current document status.']);
        }
    }

    private function snapshot(CompanyDocument $document, User $actor): void
    {
        $payload = $document->only(['title', 'category', 'header', 'content']);
        $document->versions()->create([
            ...$payload, 'version' => $document->version, 'author_id' => $actor->id,
            'content_hash' => hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR)),
        ]);
    }

    private function event(CompanyDocument $document, User $actor, string $action, ?string $from, ?string $comment = null, ?array $details = null): void
    {
        $document->events()->create([
            'actor_id' => $actor->id, 'action' => $action, 'from_status' => $from,
            'to_status' => $document->status, 'version' => $document->version,
            'comment' => $comment, 'details' => $details,
        ]);
    }
}
