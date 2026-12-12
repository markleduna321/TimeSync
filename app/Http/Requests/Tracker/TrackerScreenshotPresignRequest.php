<?php

namespace App\Http\Requests\Tracker;

use Illuminate\Foundation\Http\FormRequest;

class TrackerScreenshotPresignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // tracker.desktop middleware guards the route
    }

    public function rules(): array
    {
        return [
            'client_uuid'      => ['required', 'uuid'],
            'date'             => ['required', 'date_format:Y-m-d'],
            'captured_at'      => ['required', 'date'],
            'screen_index'     => ['nullable', 'integer', 'min:0', 'max:15'],
            'mime_type'        => ['required', 'in:image/webp,image/jpeg'],
            'is_blurred'       => ['nullable', 'boolean'],
            'activity_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'user_id'          => ['prohibited'],
            'storage_key'      => ['prohibited'],
        ];
    }
}
