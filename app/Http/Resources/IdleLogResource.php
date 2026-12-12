<?php

namespace App\Http\Resources;

use App\Models\IdleLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin IdleLog */
class IdleLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'               => $this->id,
            'started_at'       => $this->started_at?->toISOString(),
            'ended_at'         => $this->ended_at?->toISOString(),
            'duration_minutes' => $this->duration_minutes,
            'resolution'       => $this->resolution,
            'note'             => $this->note,
        ];
    }
}
