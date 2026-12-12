<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserClockInMethod;

/**
 * Per-user clock-in methods: TimeSync web, biometric terminal, AsuraTrack desktop app.
 *
 * Only web is enforced here (by the clock.web middleware). Biometric is recorded
 * for reference — biometric punches are always accepted. Desktop is enforced at
 * desktop-app sign-in.
 */
class ClockInMethodService
{
    private const LABELS = [
        'allow_web'       => 'TimeSync web',
        'allow_biometric' => 'the biometric terminal',
        'allow_desktop'   => 'the AsuraTrack desktop app',
    ];

    /** The user's methods; an unsaved model with the defaults when none were set. */
    public function forUser(User $user): UserClockInMethod
    {
        return UserClockInMethod::where('user_id', $user->id)->first()
            ?? new UserClockInMethod(['user_id' => $user->id] + UserClockInMethod::DEFAULTS);
    }

    public function update(User $user, array $data): UserClockInMethod
    {
        return UserClockInMethod::updateOrCreate(
            ['user_id' => $user->id],
            [
                'allow_web'       => (bool) $data['allow_web'],
                'allow_biometric' => (bool) $data['allow_biometric'],
                'allow_desktop'   => (bool) $data['allow_desktop'],
            ],
        );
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
