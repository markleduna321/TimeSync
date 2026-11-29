<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Holiday extends Model
{
    protected $fillable = ['date', 'holiday_country_id', 'name', 'type', 'description'];

    protected $casts = ['date' => 'date'];

    /** Null for local holidays. */
    public function country(): BelongsTo
    {
        return $this->belongsTo(HolidayCountry::class, 'holiday_country_id');
    }

    /**
     * Whether a holiday already occupies this date in the given calendar
     * (null country = the local calendar).
     */
    public static function existsOnDate(string $date, ?int $countryId, ?int $ignoreId = null): bool
    {
        return static::query()
            ->whereDate('date', $date)
            ->when(
                $countryId,
                fn ($q) => $q->where('holiday_country_id', $countryId),
                fn ($q) => $q->whereNull('holiday_country_id'),
            )
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->exists();
    }
}
