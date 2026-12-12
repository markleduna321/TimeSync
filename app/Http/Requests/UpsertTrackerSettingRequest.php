<?php

namespace App\Http\Requests;

use App\Models\TrackerSetting;
use App\Services\TrackerSettingService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Company defaults must set every field. A team/user override may leave a
 * field null to inherit it, but must set at least one.
 */
class UpsertTrackerSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // policy check done in controller
    }

    public function rules(): array
    {
        $scope     = $this->input('scope_type');
        $isCompany = $scope === TrackerSetting::SCOPE_COMPANY;
        $presence  = $isCompany ? 'required' : 'nullable';

        $scopeIdRules = ['prohibited'];
        if ($scope === TrackerSetting::SCOPE_TEAM) {
            $scopeIdRules = ['required', 'integer', Rule::exists('teams', 'id')];
        } elseif ($scope === TrackerSetting::SCOPE_USER) {
            $scopeIdRules = ['required', 'integer', Rule::exists('users', 'id')];
        }

        return [
            'scope_type'                  => ['required', Rule::in([TrackerSetting::SCOPE_COMPANY, TrackerSetting::SCOPE_TEAM, TrackerSetting::SCOPE_USER])],
            'scope_id'                    => $scopeIdRules,
            'screenshot_interval_minutes' => [$presence, 'integer', Rule::in(TrackerSetting::SCREENSHOT_INTERVALS)],
            'screenshot_blur'             => [$presence, 'boolean'],
            'multi_monitor_mode'          => [$presence, Rule::in(['active', 'all'])],
            'idle_threshold_minutes'      => [$presence, 'integer', 'min:1', 'max:60'],
            'auto_pause_minutes'          => [$presence, 'integer', 'min:1', 'max:240'],
            'early_clock_in_minutes'      => [$presence, 'integer', 'min:0', 'max:240'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $isCompany = $this->input('scope_type') === TrackerSetting::SCOPE_COMPANY;

                if (! $isCompany && collect(TrackerSetting::fields())->every(fn ($field) => $this->input($field) === null)) {
                    $validator->errors()->add('settings', 'Set at least one setting to override, or delete the override instead.');

                    return;
                }

                // Inherited values come from the company defaults.
                $company = $isCompany ? null : app(TrackerSettingService::class)->company();
                $idle    = $this->input('idle_threshold_minutes') ?? $company?->idle_threshold_minutes;
                $pause   = $this->input('auto_pause_minutes') ?? $company?->auto_pause_minutes;

                if ($idle !== null && $pause !== null && (int) $pause < (int) $idle) {
                    $validator->errors()->add(
                        $this->input('auto_pause_minutes') !== null ? 'auto_pause_minutes' : 'idle_threshold_minutes',
                        "The auto-pause timeout ({$pause} min) cannot be shorter than the idle threshold ({$idle} min)."
                    );
                }
            },
        ];
    }

    public function attributes(): array
    {
        return [
            'scope_id'                    => $this->input('scope_type') === TrackerSetting::SCOPE_TEAM ? 'team' : 'employee',
            'screenshot_interval_minutes' => 'screenshot interval',
            'screenshot_blur'             => 'screenshot blur',
            'multi_monitor_mode'          => 'multi-monitor capture',
            'idle_threshold_minutes'      => 'idle threshold',
            'auto_pause_minutes'          => 'auto-pause timeout',
            'early_clock_in_minutes'      => 'early clock-in window',
        ];
    }

    public function messages(): array
    {
        return [
            'screenshot_interval_minutes.in' => 'Choose Off, 5, 10, 15 or 30 minutes.',
            'scope_id.prohibited'            => 'Company defaults do not target a team or employee.',
        ];
    }
}
