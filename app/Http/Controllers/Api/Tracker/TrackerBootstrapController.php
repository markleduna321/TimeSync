<?php

namespace App\Http\Controllers\Api\Tracker;

use App\Http\Controllers\Controller;
use App\Http\Resources\Tracker\TrackerBootstrapResource;
use App\Services\TrackerBootstrapService;
use Illuminate\Http\Request;

class TrackerBootstrapController extends Controller
{
    public function __construct(private TrackerBootstrapService $bootstrap) {}

    /**
     * GET /api/tracker/bootstrap
     */
    public function show(Request $request): TrackerBootstrapResource
    {
        return new TrackerBootstrapResource($this->bootstrap->forUser($request->user()));
    }
}
