<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\WorkActivityResource;
use App\Models\TimeLog;
use App\Services\TrackerVisibilityService;
use App\Services\WorkActivityService;
use Illuminate\Http\Request;

class WorkActivityController extends Controller
{
    public function __construct(
        private WorkActivityService $service,
        private TrackerVisibilityService $visibility,
    ) {}

    /**
     * GET /api/time-logs/{timeLog}/work-activity — read-only; same visibility as Idle Reports.
     */
    public function show(Request $request, TimeLog $timeLog): WorkActivityResource
    {
        abort_unless($this->visibility->canView($request->user(), $timeLog->user_id), 403, 'You cannot view this employee\'s activity.');

        $timeLog->loadMissing('user');

        return new WorkActivityResource($this->service->forTimeLog($timeLog));
    }
}
