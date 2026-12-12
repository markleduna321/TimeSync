<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** One day's AsuraTrack activity (built by WorkActivityService as an array). */
class WorkActivityResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $log = $this['time_log'];

        return [
            'time_log' => [
                'id'                   => $log->id,
                'user_id'              => $log->user_id,
                'employee_name'        => $log->user?->name,
                'date'                 => $log->date?->format('Y-m-d'),
                'clock_in'             => $log->clock_in?->toISOString(),
                'clock_out'            => $log->clock_out?->toISOString(),
                'status'               => $log->status,
                'total_worked_minutes' => $log->total_worked_minutes,
            ],
            'overall_activity_percent' => $this['overall_activity_percent'],
            'tracked_minutes'          => $this['tracked_minutes'],
            'hourly'                   => $this['hourly'],
            'top_apps'                 => $this['top_apps'],
            'idle_blocks'              => IdleLogResource::collection($this['idle_blocks'])->resolve($request),
            'flagged_punches'          => $this['flagged_punches'],
            'screenshots_available'    => $this['screenshots_available'],
            'screenshots'              => ActivityScreenshotResource::collection($this['screenshots'])->resolve($request),
        ];
    }
}
