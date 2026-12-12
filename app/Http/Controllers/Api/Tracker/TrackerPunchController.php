<?php

namespace App\Http\Controllers\Api\Tracker;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tracker\TrackerPunchesRequest;
use App\Http\Resources\Tracker\TrackerBatchResultResource;
use App\Services\TrackerBootstrapService;
use App\Services\TrackerPunchService;

class TrackerPunchController extends Controller
{
    public function __construct(
        private TrackerPunchService $punches,
        private TrackerBootstrapService $bootstrap,
    ) {}

    /**
     * POST /api/tracker/punches — 1–100 punches for the signed-in employee.
     */
    public function store(TrackerPunchesRequest $request): TrackerBatchResultResource
    {
        $user    = $request->user();
        $results = collect($this->punches->apply($user, $request->validated('punches'), $request->validated('client_time')));

        return new TrackerBatchResultResource([
            'applied'          => $results->where('result', 'applied')->count(),
            'skipped'          => $results->where('result', 'skipped')->count(),
            'failed'           => $results->where('status', 'error')->count(),
            'results'          => $results->values()->all(),
            'current_time_log' => $this->bootstrap->openTimeLog($user)
                ?? $this->bootstrap->logFor($user, now()->setTimezone(TrackerBootstrapService::localTimezone())->toDateString()),
        ]);
    }
}
