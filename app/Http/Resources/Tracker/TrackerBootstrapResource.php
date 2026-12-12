<?php

namespace App\Http\Resources\Tracker;

use App\Http\Resources\BreakConfigResource;
use App\Http\Resources\ClockInMethodResource;
use App\Http\Resources\ScheduleOverrideResource;
use App\Http\Resources\ScheduleResource;
use App\Http\Resources\TimeLogResource;
use App\Services\TrackerBootstrapService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** GET /api/tracker/bootstrap (built by TrackerBootstrapService as an array). */
class TrackerBootstrapResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $this['user'];

        return [
            'user' => [
                'id'         => $user->id,
                'first_name' => $user->first_name,
                'last_name'  => $user->last_name,
                'name'       => $user->name,
                'email'      => $user->email,
            ],
            'workspace'          => ['name' => config('app.name'), 'url' => config('app.url')],
            'app_local_timezone' => TrackerBootstrapService::localTimezone(),
            'server_time'        => now()->toISOString(),
            'local_date'         => $this['local_date'],
            'tracker_settings'   => $this['tracker_settings'],
            'clock_in_methods'   => ClockInMethodResource::make($this['clock_in_methods'])->resolve($request),
            'schedule'           => $this['schedule'] ? ScheduleResource::make($this['schedule'])->resolve($request) : null,
            'schedule_overrides' => ScheduleOverrideResource::collection($this['schedule_overrides'])->resolve($request),
            'break_config'       => BreakConfigResource::make($this['break_config'])->resolve($request),
            'today_time_log'     => $this['today_time_log'] ? TimeLogResource::make($this['today_time_log'])->resolve($request) : null,
            'open_time_log'      => $this['open_time_log'] ? TimeLogResource::make($this['open_time_log'])->resolve($request) : null,
            'has_stale_open_time_log' => $this['has_stale_open_time_log'],
        ];
    }
}
