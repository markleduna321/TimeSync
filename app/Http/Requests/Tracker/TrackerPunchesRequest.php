<?php

namespace App\Http\Requests\Tracker;

use Illuminate\Foundation\Http\FormRequest;

/** Desktop punches are always for the signed-in employee; user_id is not accepted. */
class TrackerPunchesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // tracker.desktop middleware guards the route
    }

    public function rules(): array
    {
        return [
            'client_time'             => ['nullable', 'date'],
            'punches'                 => ['required', 'array', 'min:1', 'max:100'],
            'punches.*.device_log_id' => ['required', 'uuid', 'distinct'],
            'punches.*.date'          => ['required', 'date_format:Y-m-d'],
            'punches.*.timestamp'     => ['required', 'date'],
            'punches.*.log_type'      => ['required', 'in:clock_in,clock_out,lunch_start,lunch_end,break_start,break_end,break_out,break_in'],
            'punches.*.is_realtime'   => ['nullable', 'boolean'],
            'user_id'                 => ['prohibited'],
            'punches.*.user_id'       => ['prohibited'],
        ];
    }
}
