<?php

namespace App\Http\Resources\Tracker;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Result of a desktop batch (punches, activity, idle logs) plus the employee's current shift status. */
class TrackerBatchResultResource extends JsonResource
{
    // Unwrapped, like the biometric batch responses.
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        $log = $this['current_time_log'] ?? null;

        return array_filter([
            'applied'  => $this['applied'] ?? null,
            'accepted' => $this['accepted'] ?? null,
            'skipped'  => $this['skipped'] ?? null,
            'failed'   => $this['failed'] ?? null,
            'results'  => $this['results'] ?? null,
        ], fn ($v) => $v !== null) + [
            // Lets the app stop monitoring if the shift was closed elsewhere (web or biometric).
            'current_time_log' => $log ? [
                'id'     => $log->id,
                'date'   => $log->date?->format('Y-m-d'),
                'status' => $log->status,
            ] : null,
        ];
    }
}
