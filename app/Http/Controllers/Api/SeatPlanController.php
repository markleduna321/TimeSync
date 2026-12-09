<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateSeatPlanRequest;
use App\Http\Resources\SeatPlanResource;
use App\Services\SeatPlanService;

class SeatPlanController extends Controller
{
    public function __construct(private SeatPlanService $service) {}

    /**
     * GET /api/seat-plan
     */
    public function show(): SeatPlanResource
    {
        $plan = $this->service->plan();

        $this->authorize('view', $plan);

        return new SeatPlanResource($plan);
    }

    /**
     * PUT /api/seat-plan
     */
    public function update(UpdateSeatPlanRequest $request): SeatPlanResource
    {
        $this->authorize('update', $this->service->plan());

        return new SeatPlanResource($this->service->update($request->validated(), $request->user()));
    }
}
