<?php

namespace App\Services;

use App\Models\Holiday;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Resolves which holidays apply to a given user.
 *
 * Each user follows the local calendar (holidays without a country), one
 * international calendar (holidays of their selected country), both, or neither.
 * Every reader of holidays — payroll, attendance, leave and live status — must go
 * through this service so they always agree.
 */
class HolidayService
{
    /**
     * Holidays applying to the user within the inclusive date range,
     * keyed by Y-m-d. At most one holiday per date.
     *
     * @return Collection<string, Holiday>
     */
    public function forUser(User $user, CarbonInterface|string $start, CarbonInterface|string $end): Collection
    {
        [$local, $countryId] = $this->calendarsOf($user);

        if (! $local && ! $countryId) {
            return collect();
        }

        return Holiday::with('country')
            ->whereDate('date', '>=', $this->dateString($start))
            ->whereDate('date', '<=', $this->dateString($end))
            ->where(function ($query) use ($local, $countryId) {
                if ($local) {
                    $query->orWhereNull('holiday_country_id');
                }
                if ($countryId) {
                    $query->orWhere('holiday_country_id', $countryId);
                }
            })
            ->get()
            ->groupBy(fn (Holiday $holiday) => $holiday->date->toDateString())
            ->map(fn (Collection $sameDay) => $this->pick($sameDay));
    }

    /**
     * The holiday (if any) applying to each of the given users on one date,
     * keyed by user id. Runs a single holiday query for the whole set.
     *
     * @param  iterable<User>  $users
     * @return Collection<int, Holiday|null>
     */
    public function onDateForUsers(iterable $users, CarbonInterface|string $date): Collection
    {
        $holidays = Holiday::with('country')
            ->whereDate('date', $this->dateString($date))
            ->get();

        return collect($users)->mapWithKeys(function (User $user) use ($holidays) {
            [$local, $countryId] = $this->calendarsOf($user);

            $applicable = $holidays->filter(fn (Holiday $holiday) => $holiday->holiday_country_id === null
                ? $local
                : $countryId !== null && (int) $holiday->holiday_country_id === $countryId);

            return [$user->id => $applicable->isEmpty() ? null : $this->pick($applicable)];
        });
    }

    /**
     * Users whose calendar includes the given holiday.
     *
     * @return Collection<int, User>
     */
    public function usersObserving(Holiday $holiday): Collection
    {
        return User::query()
            ->when(
                $holiday->holiday_country_id,
                fn ($query, $countryId) => $query
                    ->where('holiday_international_enabled', true)
                    ->where('holiday_country_id', $countryId),
                fn ($query) => $query->where('holiday_local_enabled', true),
            )
            ->get();
    }

    /**
     * @return array{0: bool, 1: int|null} [follows local calendar, international country id]
     */
    private function calendarsOf(User $user): array
    {
        // A model built in memory or selected with partial columns does not carry
        // the settings; read them rather than silently assuming the defaults.
        if (! array_key_exists('holiday_local_enabled', $user->getAttributes()) && $user->exists) {
            $user = User::query()
                ->select(['id', 'holiday_local_enabled', 'holiday_international_enabled', 'holiday_country_id'])
                ->find($user->getKey()) ?? $user;
        }

        $local = (bool) ($user->holiday_local_enabled ?? true);
        $countryId = $user->holiday_international_enabled && $user->holiday_country_id
            ? (int) $user->holiday_country_id
            : null;

        return [$local, $countryId];
    }

    /**
     * When a local and an international holiday share a date only one is observed:
     * a regular holiday beats a special one, and local wins a tie.
     *
     * @param  Collection<int, Holiday>  $sameDay
     */
    private function pick(Collection $sameDay): Holiday
    {
        return $sameDay
            ->sortBy(fn (Holiday $holiday) => ($holiday->type === 'regular' ? 0 : 2)
                + ($holiday->holiday_country_id === null ? 0 : 1))
            ->first();
    }

    private function dateString(CarbonInterface|string $date): string
    {
        return $date instanceof CarbonInterface ? $date->toDateString() : substr($date, 0, 10);
    }
}
