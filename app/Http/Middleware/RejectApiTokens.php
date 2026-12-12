<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Internal /api/* routes serve the TimeSync web app (session cookie only).
 * Bearer tokens belong to their own APIs: kiosk tokens to /api/external/*,
 * desktop tokens to /api/tracker/*.
 */
class RejectApiTokens
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->currentAccessToken() instanceof PersonalAccessToken) {
            return response()->json([
                'message' => 'API tokens cannot access this endpoint.',
                'code'    => 'api_token_not_allowed',
            ], 403);
        }

        return $next($request);
    }
}
