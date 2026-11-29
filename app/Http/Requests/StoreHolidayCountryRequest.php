<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreHolidayCountryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtoupper(trim($this->input('code')))]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:100|unique:holiday_countries,name',
            'code' => ['required', 'string', 'regex:/^[A-Z]{2,3}$/', 'unique:holiday_countries,code'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.unique' => 'This country has already been added.',
            'code.regex' => 'The country code must be 2 or 3 letters (e.g. US, JP).',
            'code.unique' => 'This country code is already in use.',
        ];
    }
}
