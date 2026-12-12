<?php

namespace App\Services;

use App\Models\AddonPlan;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Self-scoped tokens for the AsuraTrack desktop app (ability tracker:employee).
 * One active desktop session per user: issuing a token revokes earlier ones.
 */
class TrackerAuthService
{
    public const ABILITY = 'tracker:employee';

    public const ADDON_OFF_MESSAGE = 'The AsuraTrack add-on is not active. Ask your super admin to turn it on.';

    public function __construct(
        private ClockInMethodService $methods,
        private AddonPlanService $addons,
    ) {}

    public function addonActive(): bool
    {
        return $this->addons->isEnabled(AddonPlan::ASURATRACK);
    }

    /** @throws ValidationException */
    public function issue(string $email, string $password, string $deviceName): array
    {
        $user = User::where('email', $email)->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages(['email' => ['The provided credentials are incorrect.']]);
        }

        if ($reason = $this->denialReason($user)) {
            abort(403, $reason);
        }

        $user->tokens()->where('abilities', json_encode([self::ABILITY]))->delete();

        return [
            'token' => $user->createToken($deviceName, [self::ABILITY])->plainTextToken,
            'user'  => $user,
        ];
    }

    /** Why this user may not use the desktop app right now, or null if they may. */
    public function denialReason(User $user): ?string
    {
        if (! $this->addonActive()) {
            return self::ADDON_OFF_MESSAGE;
        }
        if (! $user->hasRole('employee')) {
            return 'Only employees can sign in to the AsuraTrack desktop app.';
        }
        if ($user->must_change_password) {
            return 'Sign in to the TimeSync web app first to set a permanent password, then try again.';
        }
        if (! $this->methods->forUser($user)->allow_desktop) {
            return 'The desktop app is not enabled for your account. Ask your administrator to allow it in your Clock-in Method.';
        }

        return null;
    }
}
