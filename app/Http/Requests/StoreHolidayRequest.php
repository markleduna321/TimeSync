<?php

namespace App\Http\Requests;

use App\Models\Holiday;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class StoreHolidayRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'date'               => ['bail', 'required', 'date_format:Y-m-d', $this->uniqueInCalendar()],
            'holiday_country_id' => 'nullable|integer|exists:holiday_countries,id',
            'name'               => 'required|string|max:191',
            'type'               => 'required|in:regular,special',
            'description'        => 'nullable|string|max:500',
        ];
    }

    /** A date may hold one local holiday and one holiday per country. */
    private function uniqueInCalendar(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            $countryId = $this->input('holiday_country_id');

            if (Holiday::existsOnDate($value, $countryId ? (int) $countryId : null)) {
                $fail($countryId
                    ? 'This country already has a holiday on this date.'
                    : 'A local holiday already exists on this date.');
            }
        };
    }
}
