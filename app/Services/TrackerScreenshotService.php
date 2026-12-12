<?php

namespace App\Services;

use App\Models\ActivityScreenshot;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Direct-to-R2 screenshot uploads for the AsuraTrack desktop app.
 * presign: creates a pending row and a 5-minute PUT URL locked to one key + content type.
 * confirm: checks the object exists in R2, then marks it uploaded.
 */
class TrackerScreenshotService
{
    public const UPLOAD_TTL_MINUTES = 5;

    private const EXTENSIONS = ['image/webp' => 'webp', 'image/jpeg' => 'jpg'];

    public function __construct(
        private TrackerSettingService $settings,
        private WorkActivityService $activity,
    ) {}

    /** @throws ValidationException */
    public function presign(User $user, array $data): array
    {
        abort_unless($this->activity->screenshotsAvailable(), 503, 'Screenshot storage is not configured on this server.');

        if ($this->settings->resolveForUser($user)['screenshot_interval_minutes'] === 0) {
            throw ValidationException::withMessages(['captured_at' => 'Screenshots are turned off for your account.']);
        }

        $shot = ActivityScreenshot::where('client_uuid', $data['client_uuid'])->first();
        if ($shot && $shot->user_id !== $user->id) {
            throw ValidationException::withMessages(['client_uuid' => 'This client_uuid is already in use.']);
        }
        if ($shot?->status === 'uploaded') {
            return ['screenshot' => $shot, 'upload' => null];
        }

        $shot ??= ActivityScreenshot::create([
            'client_uuid'      => $data['client_uuid'],
            'user_id'          => $user->id,
            'time_log_id'      => app(TrackerBootstrapService::class)->logFor($user, $data['date'])?->id,
            'date'             => $data['date'],
            'captured_at'      => Carbon::parse($data['captured_at'])->utc(),
            'screen_index'     => $data['screen_index'] ?? 0,
            'storage_key'      => $this->storageKey($user, $data),
            'mime_type'        => $data['mime_type'],
            'is_blurred'       => (bool) ($data['is_blurred'] ?? false),
            'activity_percent' => $data['activity_percent'] ?? 0,
            'status'           => 'pending',
        ]);

        $expires = now()->addMinutes(self::UPLOAD_TTL_MINUTES);
        $upload  = Storage::disk(WorkActivityService::DISK)
            ->temporaryUploadUrl($shot->storage_key, $expires, ['ContentType' => $shot->mime_type]);

        return ['screenshot' => $shot, 'upload' => $upload + ['expires_at' => $expires]];
    }

    /** @throws ValidationException */
    public function confirm(User $user, int $screenshotId): ActivityScreenshot
    {
        $shot = ActivityScreenshot::where('user_id', $user->id)->findOrFail($screenshotId);

        if ($shot->status === 'uploaded') {
            return $shot;
        }

        $disk = Storage::disk(WorkActivityService::DISK);
        if (! $disk->exists($shot->storage_key)) {
            throw ValidationException::withMessages(['screenshot_id' => 'The upload was not found. Request a new upload URL and try again.']);
        }

        $shot->update(['status' => 'uploaded', 'file_size_bytes' => $disk->size($shot->storage_key)]);

        return $shot;
    }

    /** {R2_PREFIX}/screenshots/{user_id}/{date}/{client_uuid}.{ext} — never chosen by the client. */
    private function storageKey(User $user, array $data): string
    {
        $prefix = trim((string) config('filesystems.disks.'.WorkActivityService::DISK.'.key_prefix', ''), '/');
        $key    = "screenshots/{$user->id}/{$data['date']}/{$data['client_uuid']}.".self::EXTENSIONS[$data['mime_type']];

        return $prefix !== '' ? "{$prefix}/{$key}" : $key;
    }
}
