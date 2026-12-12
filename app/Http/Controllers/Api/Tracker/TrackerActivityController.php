<?php

namespace App\Http\Controllers\Api\Tracker;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tracker\TrackerActivityBatchRequest;
use App\Http\Requests\Tracker\TrackerIdleLogsRequest;
use App\Http\Resources\Tracker\TrackerBatchResultResource;
use App\Models\User;
use App\Services\TrackerBootstrapService;
use App\Services\TrackerIngestService;

class TrackerActivityController extends Controller
{
    public function __construct(
        private TrackerIngestService $ingest,
        private TrackerBootstrapService $bootstrap,
    ) {}

    /**
     * POST /api/tracker/activity/batch — up to 200 one-minute intervals.
     */
    public function activity(TrackerActivityBatchRequest $request): TrackerBatchResultResource
    {
        $user = $request->user();

        return $this->result($user, $this->ingest->activity($user, $request->validated('intervals')));
    }

    /**
     * POST /api/tracker/idle-logs — up to 50 idle blocks.
     */
    public function idle(TrackerIdleLogsRequest $request): TrackerBatchResultResource
    {
        $user = $request->user();

        return $this->result($user, $this->ingest->idle($user, $request->validated('idle_logs')));
    }

    private function result(User $user, array $counts): TrackerBatchResultResource
    {
        return new TrackerBatchResultResource($counts + [
            'current_time_log' => $this->bootstrap->openTimeLog($user)
                ?? $this->bootstrap->logFor($user, now()->setTimezone(TrackerBootstrapService::localTimezone())->toDateString()),
        ]);
    }
}
