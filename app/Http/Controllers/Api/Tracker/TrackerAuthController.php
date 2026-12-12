<?php

namespace App\Http\Controllers\Api\Tracker;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tracker\TrackerTokenRequest;
use App\Services\TrackerAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TrackerAuthController extends Controller
{
    public function __construct(private TrackerAuthService $auth) {}

    /**
     * POST /api/tracker/auth/token
     */
    public function issue(TrackerTokenRequest $request): JsonResponse
    {
        $issued = $this->auth->issue($request->validated('email'), $request->validated('password'), $request->validated('device_name'));

        return response()->json([
            'token' => $issued['token'],
            'user'  => [
                'id'    => $issued['user']->id,
                'name'  => $issued['user']->name,
                'email' => $issued['user']->email,
            ],
        ]);
    }

    /**
     * DELETE /api/tracker/auth/token
     */
    public function revoke(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(null, 204);
    }
}
