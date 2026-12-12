<?php

namespace App\Http\Resources;

use App\Models\UserClockInMethod;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin UserClockInMethod */
class ClockInMethodResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'user_id'         => $this->user_id,
            'allow_web'       => (bool) $this->allow_web,
            'allow_biometric' => (bool) $this->allow_biometric,
            'allow_desktop'   => (bool) $this->allow_desktop,
            // null until an admin saves the user's methods (defaults in use)
            'updated_at'      => $this->updated_at?->toISOString(),
        ];
    }
}
