<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserHolidaySettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'holiday_local_enabled' => 'required|boolean',
            'holiday_international_enabled' => 'required|boolean',
            'holiday_country_id' => [
                Rule::requiredIf(fn () => $this->boolean('holiday_international_enabled')),
                'nullable',
                'integer',
                'exists:holiday_countries,id',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'holiday_country_id.required' => 'Select a country to apply international holidays.',
            'holiday_country_id.exists' => 'The selected country is no longer available.',
        ];
    }
}
