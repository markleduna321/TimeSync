<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class HolidayResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'date'        => $this->date->toDateString(),
            'name'        => $this->name,
            'type'        => $this->type,
            'scope'       => $this->holiday_country_id ? 'international' : 'local',
            'holiday_country_id' => $this->holiday_country_id,
            'country'     => $this->whenLoaded('country', fn () => $this->country ? [
                'id'   => $this->country->id,
                'code' => $this->country->code,
                'name' => $this->country->name,
            ] : null),
            'description' => $this->description,
            'created_at'  => $this->created_at?->toISOString(),
        ];
    }
}
