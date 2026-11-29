<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Wraps a User and exposes only their holiday-calendar settings. */
class UserHolidaySettingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $country = $this->holidayCountry;

        return [
            'user_id' => $this->id,
            'holiday_local_enabled' => (bool) ($this->holiday_local_enabled ?? true),
            'holiday_international_enabled' => (bool) ($this->holiday_international_enabled ?? false),
            'holiday_country_id' => $this->holiday_country_id,
            'country' => $country ? [
                'id' => $country->id,
                'code' => $country->code,
                'name' => $country->name,
            ] : null,
        ];
    }
}
