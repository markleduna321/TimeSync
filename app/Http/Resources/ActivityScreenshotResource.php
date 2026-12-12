<?php

namespace App\Http\Resources;

use App\Models\ActivityScreenshot;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Screenshot for the Work Activity drawer. Exposes only a short-lived signed URL —
 * never the R2 storage key.
 *
 * @mixin ActivityScreenshot
 */
class ActivityScreenshotResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'               => $this->id,
            'captured_at'      => $this->captured_at?->toISOString(),
            'screen_index'     => $this->screen_index,
            'is_blurred'       => $this->is_blurred,
            'activity_percent' => $this->activity_percent,
            'url'              => $this->signed_url,
        ];
    }
}
