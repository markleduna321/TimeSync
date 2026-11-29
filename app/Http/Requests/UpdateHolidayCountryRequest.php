<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateHolidayCountryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Only the display name is editable. The code identifies the country in URLs
     * and stays fixed once created.
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('holiday_countries', 'name')->ignore($this->route('holidayCountry')),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'name.unique' => 'This country has already been added.',
        ];
    }
}
