<?php

namespace App\Http\Requests;

use App\Models\IdleLog;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Filters for GET /api/idle-reports and /api/idle-reports/export. */
class IdleReportRequest extends FormRequest
{
    public const MAX_RANGE_DAYS = 93;

    public function authorize(): bool
    {
        return true; // policy check done in controller
    }

    public function rules(): array
    {
        return [
            'date_from'     => ['required', 'date_format:Y-m-d'],
            'date_to'       => ['required', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')],
            'team_id'       => ['nullable', 'integer', Rule::exists('teams', 'id')],
            'user_id'       => ['nullable', 'integer', Rule::exists('users', 'id')],
            'resolution'    => ['nullable', Rule::in(IdleLog::RESOLUTIONS)],
            'page'          => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                $days = Carbon::parse($this->input('date_from'))->diffInDays(Carbon::parse($this->input('date_to'))) + 1;
                if ($days > self::MAX_RANGE_DAYS) {
                    $validator->errors()->add('date_to', 'Choose a date range of '.self::MAX_RANGE_DAYS.' days or fewer.');
                }
            },
        ];
    }

    public function attributes(): array
    {
        return [
            'date_from'     => 'start date',
            'date_to'       => 'end date',
            'department_id' => 'department',
            'team_id'       => 'team',
            'user_id'       => 'employee',
        ];
    }
}
