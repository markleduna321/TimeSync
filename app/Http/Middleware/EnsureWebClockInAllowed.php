<?php

namespace App\Http\Middleware;

use App\Services\ClockInMethodService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks web clock actions (/api/time-log/*) for users whose clock-in methods
 * exclude TimeSync web. Passes through unchanged otherwise, which is the default.
 */
class EnsureWebClockInAllowed
{
    public function __construct(private ClockInMethodService $service) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $this->service->allowsWeb($user)) {
            return response()->json([
                'message' => $this->service->webDisabledMessage($user),
                'code'    => 'web_clock_in_disabled',
            ], 403);
        }

        return $next($request);
    }
}
