<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserSignature;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class UserSignatureService
{
    public function current(User $user): ?UserSignature
    {
        return UserSignature::where('user_id', $user->id)->whereNull('retired_at')->first();
    }

    public function save(User $user, UploadedFile $file, ?string $expected): UserSignature
    {
        Gate::forUser($user)->authorize('create', UserSignature::class);
        $bytes = $this->normalize($file);
        $size = getimagesizefromstring($bytes);
        $uuid = (string) Str::uuid();
        $path = $user->id.'/'.$uuid.'.png';
        try {
            return DB::transaction(function () use ($user, $expected, $bytes, $size, $uuid, $path) {
                User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                $current = $this->current($user);
                $this->checkExpected($current, $expected);
                if ($current) {
                    Gate::forUser($user)->authorize('delete', $current);
                    $current->update(['retired_at' => now()]);
                }
                $signature = UserSignature::create([
                    'uuid' => $uuid, 'user_id' => $user->id,
                    'version' => (UserSignature::where('user_id', $user->id)->max('version') ?? 0) + 1,
                    'file_path' => $path, 'mime_type' => 'image/png', 'file_size' => strlen($bytes),
                    'width' => $size[0], 'height' => $size[1], 'content_hash' => hash('sha256', $bytes),
                ]);
                if (! Storage::disk('signatures')->put($path, $bytes)) {
                    throw new RuntimeException('Could not store the signature image.');
                }

                return $signature;
            });
        } catch (Throwable $exception) {
            try {
                if (Storage::disk('signatures')->exists($path)) {
                    if (! Storage::disk('signatures')->delete($path)) {
                        throw new RuntimeException('Could not clean up an uncommitted signature image.');
                    }
                }
            } catch (Throwable $cleanupFailure) {
                report($cleanupFailure);
            }
            throw $exception;
        }
    }

    public function remove(User $user, string $expected): void
    {
        DB::transaction(function () use ($user, $expected) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $current = $this->current($user);
            $this->checkExpected($current, $expected);
            Gate::forUser($user)->authorize('delete', $current);
            $current->update(['retired_at' => now()]);
        });
    }

    public function preview(UserSignature $signature): string
    {
        $bytes = Storage::disk('signatures')->get($signature->file_path);
        if (! is_string($bytes) || hash('sha256', $bytes) !== $signature->content_hash) {
            throw new RuntimeException('Signature image integrity check failed.');
        }

        return 'data:image/png;base64,'.base64_encode($bytes);
    }

    private function checkExpected(?UserSignature $current, ?string $expected): void
    {
        if ($current?->uuid !== $expected) {
            abort(409, 'Your saved signature changed. Reload before saving or removing it.');
        }
    }

    private function normalize(UploadedFile $file): string
    {
        if (! extension_loaded('gd')) {
            throw new RuntimeException('The GD extension is required for signature image processing.');
        }
        $input = $file->getContent();
        $dimensions = @getimagesizefromstring($input);
        if (! $dimensions || ! in_array($dimensions['mime'], ['image/png', 'image/jpeg'], true)
            || $dimensions[0] < 20 || $dimensions[1] < 10 || $dimensions[0] > 2000 || $dimensions[1] > 2000) {
            throw ValidationException::withMessages(['signature' => 'Choose a valid PNG/JPEG image between 20 x 10 and 2000 x 2000 pixels.']);
        }
        $image = @imagecreatefromstring($input);
        if ($image === false) {
            throw ValidationException::withMessages(['signature' => 'This signature image could not be decoded.']);
        }
        imagealphablending($image, false);
        imagesavealpha($image, true);
        ob_start();
        try {
            if (! imagepng($image, null, 9)) {
                throw new RuntimeException('Could not encode the signature image.');
            }
            $bytes = ob_get_contents();
        } finally {
            ob_end_clean();
            imagedestroy($image);
        }
        if (! is_string($bytes) || strlen($bytes) > 2 * 1024 * 1024) {
            throw ValidationException::withMessages(['signature' => 'The processed signature is too large. Use a smaller image.']);
        }

        return $bytes;
    }
}
