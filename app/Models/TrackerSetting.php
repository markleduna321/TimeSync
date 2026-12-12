<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TrackerSetting extends Model
{
    public const SCOPE_COMPANY = 'company';
    public const SCOPE_TEAM    = 'team';
    public const SCOPE_USER    = 'user';

    public const SCREENSHOT_INTERVALS = [0, 5, 10, 15, 30];

    /** Monitoring settings in display order, with the company defaults from the AsuraTrack spec. */
    public const DEFAULTS = [
        'screenshot_interval_minutes' => 10,
        'screenshot_blur'             => false,
        'multi_monitor_mode'          => 'active',
        'idle_threshold_minutes'      => 5,
        'auto_pause_minutes'          => 15,
        'early_clock_in_minutes'      => 30,
    ];

    protected $fillable = [
        'scope_type',
        'scope_id',
        'screenshot_interval_minutes',
        'screenshot_blur',
        'multi_monitor_mode',
        'idle_threshold_minutes',
        'auto_pause_minutes',
        'early_clock_in_minutes',
    ];

    protected $casts = [
        'scope_id'                    => 'integer',
        'screenshot_interval_minutes' => 'integer',
        'screenshot_blur'             => 'boolean',
        'idle_threshold_minutes'      => 'integer',
        'auto_pause_minutes'          => 'integer',
        'early_clock_in_minutes'      => 'integer',
    ];

    public static function fields(): array
    {
        return array_keys(self::DEFAULTS);
    }

    public function isCompany(): bool
    {
        return $this->scope_type === self::SCOPE_COMPANY;
    }

    /** Settings this row sets explicitly (all of them for the company row). */
    public function overriddenFields(): array
    {
        return array_values(array_filter(self::fields(), fn ($field) => $this->{$field} !== null));
    }
}
