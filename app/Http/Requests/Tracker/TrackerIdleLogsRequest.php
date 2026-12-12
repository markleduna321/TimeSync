<?php

namespace App\Http\Requests\Tracker;

use App\Models\IdleLog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TrackerIdleLogsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // tracker.desktop middleware guards the route
    }

    public function rules(): array
    {
        return [
            'idle_logs'                    => ['required', 'array', 'min:1', 'max:50'],
            'idle_logs.*.client_uuid'      => ['required', 'uuid'],
            'idle_logs.*.date'             => ['required', 'date_format:Y-m-d'],
            'idle_logs.*.started_at'       => ['required', 'date'],
            'idle_logs.*.ended_at'         => ['required', 'date', 'after_or_equal:idle_logs.*.started_at'],
            'idle_logs.*.duration_minutes' => ['required', 'integer', 'min:0', 'max:1440'],
            'idle_logs.*.resolution'       => ['required', Rule::in(IdleLog::RESOLUTIONS)],
            'idle_logs.*.note'             => ['nullable', 'string', 'max:255'],
            'user_id'                      => ['prohibited'],
            'idle_logs.*.user_id'          => ['prohibited'],
        ];
    }
}
