<?php

namespace App\Http\Resources;

use App\Models\AddonPlan;
use App\Services\AddonPlanService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AddonPlan */
class AddonPlanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $used = app(AddonPlanService::class)->usedSeats($this->code);

        return [
            'code'       => $this->code,
            'name'       => $this->name(),
            'is_enabled' => $this->is_enabled,
            'seats'      => $this->seats,
            'used'       => $used,
            'remaining'  => $this->is_enabled ? max(0, $this->seats - $used) : 0,
            // Pricing terms are visible to super admins only.
            $this->mergeWhen((bool) $request->user()?->hasRole('super_admin'), fn () => [
                'min_seats'      => $this->min_seats,
                'price_per_seat' => (float) $this->price_per_seat,
                'total'          => round($this->seats * (float) $this->price_per_seat, 2),
                'updated_at'     => $this->updated_at?->toISOString(),
            ]),
        ];
    }
}
