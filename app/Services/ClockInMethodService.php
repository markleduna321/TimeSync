<?php

namespace App\Services;

use App\Models\AddonPlan;
use App\Models\User;
use App\Models\UserClockInMethod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Per-user clock-in methods: TimeSync web, biometric terminal, AsuraTrack desktop app.
 *
 * Web is enforced by the clock.web middleware, biometric by the kiosk API
 * (plus the Biometric add-on), desktop at desktop-app sign-in (plus the AsuraTrack add-on).
 * Newly ticking Biometric or Desktop App needs the add-on on and a free seat.
 */
class ClockInMethodService
{
    private const LABELS = [
        'allow_web'       => 'TimeSync web',
        'allow_biometric' => 'the biometric terminal',
        'allow_desktop'   => 'the AsuraTrack desktop app',
    ];

    public function __construct(private AddonPlanService $addons) {}

    /** The user's methods; an unsaved model with the defaults when none were set. */
    public function forUser(User $user): UserClockInMethod
    {
        return UserClockInMethod::where('user_id', $user->id)->first()
            ?? new UserClockInMethod(['user_id' => $user->id] + UserClockInMethod::DEFAULTS);
    }

    public function update(User $user, array $data): UserClockInMethod
    {
        return DB::transaction(function () use ($user, $data) {
            $current = $this->forUser($user);

            foreach (AddonPlan::FIELDS as $code => $field) {
                if ((bool) $data[$field] && ! $current->{$field}) {
                    $this->addons->assertCanTick($code, $user);
                }
            }

            return UserClockInMethod::updateOrCreate(
                ['user_id' => $user->id],
                [
                    'allow_web'       => (bool) $data['allow_web'],
                    'allow_biometric' => (bool) $data['allow_biometric'],
                    'allow_desktop'   => (bool) $data['allow_desktop'],
                ],
            );
        });
    }

    /** Ids (from the given list) of users allowed to punch at biometric terminals. */
    public function biometricUserIds(array $userIds): Collection
    {
        $ids = array_values(array_unique(array_map('intval', $userIds)));

        $saved = UserClockInMethod::whereIn('user_id', $ids)->get(['user_id', 'allow_biometric']);
        $allowed = $saved->where('allow_biometric', true)->pluck('user_id');

        // Users without a saved row get the default.
        if (UserClockInMethod::DEFAULTS['allow_biometric']) {
            $allowed = $allowed->merge(array_diff($ids, $saved->pluck('user_id')->all()));
        }

        return $allowed->map(fn ($id) => (int) $id)->values();
    }

    public function allowsWeb(User $user): bool
    {
        return $this->forUser($user)->allow_web;
    }

    /** Human-readable message for a user whose web clock-in is turned off. */
    public function webDisabledMessage(User $user): string
    {
        $methods  = $this->forUser($user);
        $allowed  = collect(['allow_biometric', 'allow_desktop'])
            ->filter(fn ($field) => $methods->{$field})
            ->map(fn ($field) => self::LABELS[$field])
            ->values();

        $suffix = $allowed->isEmpty()
            ? 'Contact your administrator.'
            : 'Please use '.$allowed->join(', ', ' or ').'.';

        return "Web clock-in is disabled for your account. {$suffix}";
    }
}
