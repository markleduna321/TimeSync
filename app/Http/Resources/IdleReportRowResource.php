<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** One employee-day on Idle Reports (built by IdleReportService as an array). */
class IdleReportRowResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'key'                  => $this['user_id'].'-'.$this['date'],
            'user_id'              => $this['user_id'],
            'employee_name'        => $this['employee_name'],
            'date'                 => $this['date'],
            'worked_minutes'       => $this['worked_minutes'],
            'total_idle_minutes'   => $this['total_idle_minutes'],
            'idle_percent'         => $this['idle_percent'],
            'avg_activity_percent' => $this['avg_activity_percent'],
            'block_count'          => $this['block_count'],
            'auto_paused_count'    => $this['auto_paused_count'],
            'blocks'               => IdleLogResource::collection($this['blocks'] ?? collect())->resolve($request),
        ];
    }
}
