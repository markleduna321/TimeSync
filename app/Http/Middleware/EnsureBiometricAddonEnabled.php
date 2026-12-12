<?php

namespace App\Http\Middleware;

use App\Models\AddonPlan;
use App\Services\AddonPlanService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Refuses the kiosk/biometric API (except token issue/revoke) while the Biometric add-on is off. */
class EnsureBiometricAddonEnabled
{
    public function __construct(private AddonPlanService $addons) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->addons->isEnabled(AddonPlan::BIOMETRIC)) {
            return response()->json([
                'message' => 'The Biometric add-on is not active. Ask your super admin to turn it on.',
                'code'    => 'biometric_addon_disabled',
            ], 403);
        }

        return $next($request);
    }
}
