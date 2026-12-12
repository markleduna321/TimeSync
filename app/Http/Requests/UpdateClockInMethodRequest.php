<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateClockInMethodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // policy check done in controller
    }

    public function rules(): array
    {
        return [
            'allow_web'       => ['required', 'boolean'],
            'allow_biometric' => ['required', 'boolean'],
            'allow_desktop'   => ['required', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                if (! $this->boolean('allow_web') && ! $this->boolean('allow_biometric') && ! $this->boolean('allow_desktop')) {
                    $validator->errors()->add('methods', 'Allow at least one clock-in method.');
                }
            },
        ];
    }

    public function attributes(): array
    {
        return [
            'allow_web'       => 'TimeSync web',
            'allow_biometric' => 'biometric terminal',
            'allow_desktop'   => 'desktop app',
        ];
    }
}
