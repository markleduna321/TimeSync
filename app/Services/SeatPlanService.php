<?php

namespace App\Services;

use App\Models\SeatPlan;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The application's single seat plan: how many users may exist besides
 * super admins, and what each seat costs. Pricing is informational only.
 *
 * While the plan is switched off the limit is the fixed SeatPlan::BASE_SEATS
 * and the stored seats and pricing are kept but not applied.
 */
class SeatPlanService
{
    public function plan(bool $lock = false): SeatPlan
    {
        return SeatPlan::query()
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->orderBy('id')
            ->first() ?? SeatPlan::create(SeatPlan::DEFAULTS);
    }

    /** Users that occupy a seat: everyone who is not a super admin. */
    public function usedSeats(): int
    {
        return User::query()
            ->whereDoesntHave('roles', fn ($query) => $query->where('slug', 'super_admin'))
            ->count();
    }

    /**
     * Run a callback that adds one seat-occupying user, only if a seat is free.
     * The plan row is locked for the duration so two concurrent requests
     * cannot both take the last seat.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     *
     * @throws ValidationException
     */
    public function reserveSeat(Closure $callback): mixed
    {
        return DB::transaction(function () use ($callback) {
            $plan = $this->plan(lock: true);

            if ($this->usedSeats() >= $plan->limit()) {
                throw ValidationException::withMessages([
                    'seat_limit' => $plan->limitError(),
                ]);
            }

            return $callback();
        });
    }

    /**
     * @param  array{is_enabled: bool, seats: int, price_per_seat: float|string, min_seats: int}  $data
     *
     * @throws ValidationException
     */
    public function update(array $data, User $by): SeatPlan
    {
        return DB::transaction(function () use ($data, $by) {
            $plan = $this->plan(lock: true);
            $used = $this->usedSeats();
            $enabled = (bool) $data['is_enabled'];

            // Checked under the lock so an active plan can never sit below real usage.
            // Switching the plan off is always allowed: existing users stay, none can be added.
            if ($enabled && (int) $data['seats'] < $used) {
                throw ValidationException::withMessages([
                    'seats' => "There are already {$used} users. Choose at least {$used} seats or remove users first.",
                ]);
            }

            $plan->update([
                'is_enabled' => $enabled,
                'seats' => $data['seats'],
                'price_per_seat' => $data['price_per_seat'],
                'min_seats' => $data['min_seats'],
                'updated_by' => $by->id,
            ]);

            return $plan;
        });
    }
}
