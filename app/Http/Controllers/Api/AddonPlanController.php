<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateAddonPlanRequest;
use App\Http\Resources\AddonPlanResource;
use App\Models\AddonPlan;
use App\Services\AddonPlanService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AddonPlanController extends Controller
{
    public function __construct(private AddonPlanService $service) {}

    /**
     * GET /api/addon-plans
     */
    public function index(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', AddonPlan::class);

        return AddonPlanResource::collection($this->service->all());
    }

    /**
     * PUT /api/addon-plans/{addonPlan:code}
     */
    public function update(UpdateAddonPlanRequest $request, AddonPlan $addonPlan): AddonPlanResource
    {
        $this->authorize('update', $addonPlan);

        return new AddonPlanResource($this->service->update($addonPlan, $request->validated(), $request->user()));
    }
}
