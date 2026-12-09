<?php

namespace App\Http\Resources;

use App\Models\SeatPlan;
use App\Services\SeatPlanService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SeatPlanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $used = app(SeatPlanService::class)->usedSeats();
        $limit = $this->limit();

        return [
            // The limit in force: purchased seats, or the fixed base when the plan is off.
            'seats' => $limit,
            'used' => $used,
            'remaining' => max(0, $limit - $used),
            'limit_title' => $this->limitTitle(),
            'limit_message' => $this->limitMessage(),
            // The switch and the pricing terms are visible to super admins only.
            $this->mergeWhen((bool) $request->user()?->hasRole('super_admin'), fn () => [
                'is_enabled' => $this->is_enabled,
                'plan_seats' => $this->seats,
                'base_seats' => SeatPlan::BASE_SEATS,
                'min_seats' => $this->min_seats,
                'price_per_seat' => (float) $this->price_per_seat,
                'total' => round($this->seats * (float) $this->price_per_seat, 2),
                'updated_at' => $this->updated_at?->toISOString(),
            ]),
        ];
    }
}
