<?php

namespace App\Http\Requests\Tracker;

use Illuminate\Foundation\Http\FormRequest;

class TrackerTokenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // credentials and eligibility checked in TrackerAuthService
    }

    public function rules(): array
    {
        return [
            'email'       => ['required', 'email'],
            'password'    => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:255'],
        ];
    }
}
