<?php

namespace App\Http\Requests\Tracker;

use Illuminate\Foundation\Http\FormRequest;

class TrackerScreenshotConfirmRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // ownership checked in TrackerScreenshotService
    }

    public function rules(): array
    {
        return [
            'screenshot_id' => ['required', 'integer'],
        ];
    }
}
