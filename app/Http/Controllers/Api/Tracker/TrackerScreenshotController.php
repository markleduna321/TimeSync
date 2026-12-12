<?php

namespace App\Http\Controllers\Api\Tracker;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tracker\TrackerScreenshotConfirmRequest;
use App\Http\Requests\Tracker\TrackerScreenshotPresignRequest;
use App\Http\Resources\Tracker\TrackerScreenshotResource;
use App\Services\TrackerScreenshotService;
use Illuminate\Http\JsonResponse;

class TrackerScreenshotController extends Controller
{
    public function __construct(private TrackerScreenshotService $screenshots) {}

    /**
     * POST /api/tracker/screenshots/presign — 5-minute PUT URL to the private R2 bucket.
     */
    public function presign(TrackerScreenshotPresignRequest $request): JsonResponse
    {
        $result = $this->screenshots->presign($request->user(), $request->validated());

        return TrackerScreenshotResource::make($result)->response()
            ->setStatusCode($result['screenshot']->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * POST /api/tracker/screenshots/confirm
     */
    public function confirm(TrackerScreenshotConfirmRequest $request): TrackerScreenshotResource
    {
        $shot = $this->screenshots->confirm($request->user(), (int) $request->validated('screenshot_id'));

        return new TrackerScreenshotResource(['screenshot' => $shot]);
    }
}
