<?php

namespace App\Http\Requests;

use App\Models\Holiday;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class UpdateHolidayRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    protected function prepareForValidation(): void
    {
        // Moving a holiday to another calendar must re-check its date there.
        if ($this->has('holiday_country_id') && ! $this->has('date')) {
            $this->merge(['date' => $this->route('holiday')->date->toDateString()]);
        }
    }

    public function rules(): array
    {
        return [
            'date'               => ['bail', 'sometimes', 'date_format:Y-m-d', $this->uniqueInCalendar()],
            'holiday_country_id' => 'nullable|integer|exists:holiday_countries,id',
            'name'               => 'sometimes|string|max:191',
            'type'               => 'sometimes|in:regular,special',
            'description'        => 'nullable|string|max:500',
        ];
    }

    /** A date may hold one local holiday and one holiday per country. */
    private function uniqueInCalendar(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            $holiday   = $this->route('holiday');
            $countryId = $this->has('holiday_country_id')
                ? $this->input('holiday_country_id')
                : $holiday->holiday_country_id;

            if (Holiday::existsOnDate($value, $countryId ? (int) $countryId : null, $holiday->id)) {
                $fail($countryId
                    ? 'This country already has a holiday on this date.'
                    : 'A local holiday already exists on this date.');
            }
        };
    }
}
