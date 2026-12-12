<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateClockInMethodRequest;
use App\Http\Resources\ClockInMethodResource;
use App\Models\User;
use App\Models\UserClockInMethod;
use App\Services\ClockInMethodService;
use Illuminate\Http\Request;

class ClockInMethodController extends Controller
{
    public function __construct(private ClockInMethodService $service) {}

    /**
     * GET /api/clock-in-methods/me
     */
    public function mine(Request $request): ClockInMethodResource
    {
        return new ClockInMethodResource($this->service->forUser($request->user()));
    }

    /**
     * GET /api/users/{user}/clock-in-methods
     */
    public function show(User $user): ClockInMethodResource
    {
        $this->authorize('view', [UserClockInMethod::class, $user]);

        return new ClockInMethodResource($this->service->forUser($user));
    }

    /**
     * PUT /api/users/{user}/clock-in-methods
     */
    public function update(UpdateClockInMethodRequest $request, User $user)
    {
        $this->authorize('update', [UserClockInMethod::class, $user]);

        return (new ClockInMethodResource($this->service->update($user, $request->validated())))
            ->response()
            ->setStatusCode(200);
    }
}
