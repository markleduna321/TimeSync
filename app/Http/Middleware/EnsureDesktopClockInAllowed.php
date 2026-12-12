<?php

namespace App\Http\Middleware;

use App\Services\TrackerAuthService;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards /api/tracker/*: requires a real tracker:employee bearer token (not a web
 * session or kiosk token) and that the user may still use the desktop app —
 * so unticking "Desktop App" in Clock-in Method blocks an existing token at once.
 */
class EnsureDesktopClockInAllowed
{
    public function __construct(private TrackerAuthService $auth) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user  = $request->user();
        $token = $user?->currentAccessToken();

        if (! $token instanceof PersonalAccessToken || ! $token->can(TrackerAuthService::ABILITY)) {
            return response()->json(['message' => 'A desktop app token is required.', 'code' => 'tracker_token_required'], 403);
        }

        if (! $this->auth->addonActive()) {
            return response()->json(['message' => TrackerAuthService::ADDON_OFF_MESSAGE, 'code' => 'asuratrack_addon_disabled'], 403);
        }

        if ($reason = $this->auth->denialReason($user)) {
            return response()->json(['message' => $reason, 'code' => 'desktop_clock_in_disabled'], 403);
        }

        return $next($request);
    }
}
