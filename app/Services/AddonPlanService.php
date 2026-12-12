<?php

namespace App\Services;

use App\Models\AddonPlan;
use App\Models\User;
use App\Models\UserClockInMethod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Biometric and AsuraTrack add-ons. Works like the seat plan: super admins switch
 * each one on/off and set its seats and price; a seat is one non-super-admin user
 * with the matching clock-in method ticked.
 */
class AddonPlanService
{
    /** Both add-ons, biometric first. */
    public function all(): Collection
    {
        return collect(array_keys(AddonPlan::DEFAULTS))->map(fn ($code) => $this->plan($code));
    }

    public function plan(string $code, bool $lock = false): AddonPlan
    {
        return AddonPlan::query()
            ->when($lock, fn ($q) => $q->lockForUpdate())
            ->where('code', $code)
            ->first() ?? AddonPlan::create(['code' => $code] + AddonPlan::DEFAULTS[$code]);
    }

    public function isEnabled(string $code): bool
    {
        return $this->plan($code)->is_enabled;
    }

    public function usedSeats(string $code): int
    {
        return UserClockInMethod::query()
            ->where(AddonPlan::FIELDS[$code], true)
            ->whereHas('user', fn ($q) => $q->whereDoesntHave('roles', fn ($r) => $r->where('slug', 'super_admin')))
            ->count();
    }

    /**
     * @throws ValidationException
     */
    public function update(AddonPlan $plan, array $data, User $by): AddonPlan
    {
        return DB::transaction(function () use ($plan, $data, $by) {
            $plan = $this->plan($plan->code, lock: true);
            $used = $this->usedSeats($plan->code);
            $enabled = (bool) $data['is_enabled'];

            // Switching off is always allowed (ticked users keep their tick but are refused);
            // an active add-on can never have fewer seats than users using it.
            if ($enabled && (int) $data['seats'] < $used) {
                throw ValidationException::withMessages([
                    'seats' => "{$used} users already use {$plan->name()}. Choose at least {$used} seats or untick users first.",
                ]);
            }

            $plan->update([
                'is_enabled'     => $enabled,
                'seats'          => $data['seats'],
                'price_per_seat' => $data['price_per_seat'],
                'min_seats'      => $data['min_seats'],
                'updated_by'     => $by->id,
            ]);

            return $plan;
        });
    }

    /**
     * Called (inside a transaction) before a user's method is newly ticked.
     * The plan row is locked so two admins cannot both take the last seat.
     *
     * @throws ValidationException
     */
    public function assertCanTick(string $code, User $target): void
    {
        $plan  = $this->plan($code, lock: true);
        $field = $plan->field();

        if (! $plan->is_enabled) {
            throw ValidationException::withMessages([
                $field => "The {$plan->name()} add-on is not active. Ask your super admin to turn it on.",
            ]);
        }

        if ($target->hasRole('super_admin')) {
            return; // super admins never occupy a seat
        }

        if ($this->usedSeats($code) >= $plan->seats) {
            throw ValidationException::withMessages([
                $field => "All {$plan->seats} {$plan->name()} seats are in use. Ask your super admin to add seats.",
            ]);
        }
    }
}
