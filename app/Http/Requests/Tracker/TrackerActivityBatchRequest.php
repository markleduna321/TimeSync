<?php

namespace App\Http\Requests\Tracker;

use Illuminate\Foundation\Http\FormRequest;

/** 1-minute activity buckets: counts only, never keystrokes or typed text. */
class TrackerActivityBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // tracker.desktop middleware guards the route
    }

    public function rules(): array
    {
        return [
            'intervals'                    => ['required', 'array', 'min:1', 'max:200'],
            'intervals.*.client_uuid'      => ['required', 'uuid'],
            'intervals.*.date'             => ['required', 'date_format:Y-m-d'],
            'intervals.*.recorded_at'      => ['required', 'date'],
            'intervals.*.keyboard_count'   => ['required', 'integer', 'min:0', 'max:100000'],
            'intervals.*.mouse_count'      => ['required', 'integer', 'min:0', 'max:100000'],
            'intervals.*.activity_percent' => ['required', 'integer', 'min:0', 'max:100'],
            'intervals.*.active_app'       => ['nullable', 'string', 'max:150'],
            'intervals.*.window_title'     => ['nullable', 'string', 'max:255'],
            'intervals.*.is_idle'          => ['nullable', 'boolean'],
            'user_id'                      => ['prohibited'],
            'intervals.*.user_id'          => ['prohibited'],
        ];
    }
}
