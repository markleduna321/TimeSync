<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

/** Same rules as the seat plan (UpdateSeatPlanRequest). */
class UpdateAddonPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // policy check done in controller
    }

    public function rules(): array
    {
        return [
            'is_enabled'     => 'required|boolean',
            'seats'          => ['bail', 'required', 'integer', 'max:100000', $this->atLeastMinimum()],
            'price_per_seat' => 'required|numeric|min:0|max:9999999.99|decimal:0,2',
            'min_seats'      => 'required|integer|min:1|max:100000',
        ];
    }

    /** Seats may not go below the minimum being saved in the same request. */
    private function atLeastMinimum(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            $minimum = filter_var($this->input('min_seats'), FILTER_VALIDATE_INT);

            if ($minimum !== false && $minimum >= 1 && (int) $value < $minimum) {
                $fail("Seats cannot be lower than the minimum of {$minimum} seats.");
            }
        };
    }

    public function messages(): array
    {
        return [
            'price_per_seat.decimal' => 'The price per seat can have at most 2 decimal places.',
        ];
    }

    public function attributes(): array
    {
        return [
            'is_enabled'     => 'add-on switch',
            'price_per_seat' => 'price per seat',
            'min_seats'      => 'minimum seats',
        ];
    }
}
