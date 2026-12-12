<?php

namespace App\Http\Resources;

use App\Models\TrackerSetting;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin TrackerSetting */
class TrackerSettingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                          => $this->id,
            'scope_type'                  => $this->scope_type,
            'scope_id'                    => $this->scope_id,
            'target_name'                 => $this->isCompany() ? 'Company' : $this->target_name,
            'screenshot_interval_minutes' => $this->screenshot_interval_minutes,
            'screenshot_blur'             => $this->screenshot_blur,
            'multi_monitor_mode'          => $this->multi_monitor_mode,
            'idle_threshold_minutes'      => $this->idle_threshold_minutes,
            'auto_pause_minutes'          => $this->auto_pause_minutes,
            'early_clock_in_minutes'      => $this->early_clock_in_minutes,
            'overridden_fields'           => $this->overriddenFields(),
            'conflicts'                   => $this->when($this->scope_type === TrackerSetting::SCOPE_TEAM, fn () => $this->conflicts ?? []),
            'updated_at'                  => $this->updated_at?->toISOString(),
        ];
    }
}
