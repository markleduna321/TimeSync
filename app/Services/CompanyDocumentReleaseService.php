<?php

namespace App\Services;

use App\Models\CompanyDocument;
use App\Models\CompanyDocumentRecipient;
use App\Models\CompanyDocumentRelease;
use App\Models\User;
use App\Notifications\CompanyDocumentReleasedMailNotification;
use App\Notifications\CompanyDocumentReleasedNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class CompanyDocumentReleaseService
{
    public const CONSENT = 'I confirm that I have read this document and agree to apply my saved electronic signature to this exact released version.';

    public function release(CompanyDocument $document, User $actor, array $data): CompanyDocumentRelease
    {
        $queueDatabase = config('queue.connections.database.connection') ?: config('database.default');
        if (config('queue.connections.database.driver') !== 'database' || $queueDatabase !== config('database.default')) {
            throw new RuntimeException('Document email delivery requires the database queue on the application database.');
        }

        return DB::transaction(function () use ($document, $actor, $data) {
            $locked = CompanyDocument::whereKey($document->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('release', $locked);
            abort_if($locked->lock_version !== (int) $data['lock_version'], 409, 'Document changed. Reload before releasing.');
            if ($locked->status !== 'approved') {
                throw ValidationException::withMessages(['confirm_release' => 'Only approved documents can be released.']);
            }
            $version = $locked->versions()->where('version', $locked->version)->firstOrFail();
            $payload = $version->only(['title', 'category', 'header', 'content']);
            if (hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR)) !== $version->content_hash) {
                throw new RuntimeException('Document version integrity check failed.');
            }
            $release = CompanyDocumentRelease::create([
                'uuid' => (string) Str::uuid(), 'company_document_id' => $locked->id,
                'company_document_version_id' => $version->id, 'released_by' => $actor->id,
                'content_hash' => $version->content_hash, 'consent_text' => self::CONSENT, 'released_at' => now(),
            ]);
            $release->setRelation('documentVersion', $version);
            $audience = $data['audience'] ?? 'all';
            $recipients = User::query();
            if ($audience === 'selected') {
                $recipients->whereIn('id', $data['recipient_ids']);
                if ((clone $recipients)->count() !== count($data['recipient_ids'])) {
                    throw ValidationException::withMessages(['recipient_ids' => 'A selected user is no longer available. Reload your selection.']);
                }
            } else {
                $recipients->where('id', '<=', User::max('id'));
            }
            if (! (clone $recipients)->exists()) {
                throw ValidationException::withMessages(['recipient_ids' => 'Select at least one available recipient.']);
            }
            $recipients->chunkById(200, function ($users) use ($release) {
                foreach ($users as $user) {
                    $release->recipients()->create(['user_id' => $user->id, 'recipient_name' => $user->name]);
                }
                Notification::send($users, new CompanyDocumentReleasedNotification($release));
                Notification::send($users, new CompanyDocumentReleasedMailNotification($release));
            });
            if ($audience === 'selected' && $release->recipients()->count() !== count($data['recipient_ids'])) {
                throw ValidationException::withMessages(['recipient_ids' => 'A selected user is no longer available. Reload your selection.']);
            }
            $locked->update(['status' => 'released', 'lock_version' => $locked->lock_version + 1]);
            $locked->events()->create([
                'actor_id' => $actor->id, 'action' => 'released', 'from_status' => 'approved',
                'to_status' => 'released', 'version' => $locked->version,
                'details' => ['release_uuid' => $release->uuid, 'audience' => $audience, 'recipients' => $release->recipients()->count()],
            ]);

            return $release;
        });
    }

    public function sign(CompanyDocumentRelease $release, User $actor, array $data, ?string $ip, ?string $agent): CompanyDocumentRecipient
    {
        return DB::transaction(function () use ($release, $actor, $data, $ip, $agent) {
            $signer = User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            if (! Hash::check($data['password'], $signer->password)) {
                throw ValidationException::withMessages(['password' => 'Your current password is incorrect.']);
            }
            Gate::forUser($actor)->authorize('sign', $release);
            $recipient = $release->recipients()->where('user_id', $actor->id)->lockForUpdate()->firstOrFail();
            abort_if($recipient->signed_at !== null, 409, 'You have already signed this released document.');
            abort_if($data['content_hash'] !== $release->content_hash, 409, 'Document version changed. Reload before signing.');
            $version = $release->documentVersion;
            if (hash('sha256', json_encode($version->only(['title', 'category', 'header', 'content']), JSON_THROW_ON_ERROR)) !== $release->content_hash) {
                throw new RuntimeException('Released document integrity check failed.');
            }
            $signatureService = app(UserSignatureService::class);
            $signature = $signatureService->current($actor);
            if (! $signature) {
                throw ValidationException::withMessages(['signature_uuid' => 'Save your e-signature in your profile before signing.']);
            }
            abort_if($signature->uuid !== $data['signature_uuid'], 409, 'Your signature changed. Reload before signing.');
            Gate::forUser($actor)->authorize('view', $signature);
            $image = $signatureService->preview($signature);
            $signedAt = now();
            $evidence = [
                'release_uuid' => $release->uuid, 'user_id' => $actor->id,
                'document_hash' => $release->content_hash, 'signature_hash' => $signature->content_hash,
                'signature_uuid' => $signature->uuid, 'signer_name' => $actor->name,
                'signed_at' => $signedAt->toIso8601String(), 'consent' => $release->consent_text,
                'ip_address' => $ip, 'user_agent' => $agent,
            ];
            $recipient->update([
                'signed_at' => $signedAt, 'user_signature_id' => $signature->id,
                'signature_hash' => $signature->content_hash, 'signature_image' => $image,
                'accepted_consent' => $release->consent_text, 'signer_name' => $actor->name,
                'ip_address' => $ip, 'user_agent' => $agent,
                'evidence_hash' => hash('sha256', json_encode($evidence, JSON_THROW_ON_ERROR)),
            ]);

            return $recipient;
        });
    }
}
