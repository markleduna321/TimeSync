<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpsertTrackerSettingRequest;
use App\Http\Resources\TrackerSettingResource;
use App\Models\TrackerSetting;
use App\Services\TrackerSettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TrackerSettingController extends Controller
{
    public function __construct(private TrackerSettingService $service) {}

    /**
     * GET /api/admin/tracker-settings
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', TrackerSetting::class);

        return response()->json([
            'data' => [
                'company'   => TrackerSettingResource::make($this->service->company())->resolve($request),
                'overrides' => TrackerSettingResource::collection($this->service->overrides())->resolve($request),
            ],
        ]);
    }

    /**
     * PUT /api/admin/tracker-settings — company defaults or one team/user override.
     */
    public function upsert(UpsertTrackerSettingRequest $request): TrackerSettingResource
    {
        $this->authorize('update', TrackerSetting::class);

        $setting = $this->service->upsert($request->validated());
        $setting->target_name = $this->service->targetName($setting);

        return new TrackerSettingResource($setting);
    }

    /**
     * DELETE /api/admin/tracker-settings/{trackerSetting} — overrides only.
     */
    public function destroy(TrackerSetting $trackerSetting): JsonResponse
    {
        $this->authorize('delete', $trackerSetting);

        $this->service->deleteOverride($trackerSetting);

        return response()->json(null, 204);
    }
}
