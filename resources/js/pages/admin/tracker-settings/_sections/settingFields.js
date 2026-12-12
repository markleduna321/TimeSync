// Field metadata shared by the company defaults form, the override modal and the overrides table.

export const SETTING_FIELDS = [
    'screenshot_interval_minutes',
    'screenshot_blur',
    'multi_monitor_mode',
    'idle_threshold_minutes',
    'auto_pause_minutes',
    'early_clock_in_minutes',
];

export const SETTING_LABELS = {
    screenshot_interval_minutes: 'Screenshot interval',
    screenshot_blur:             'Blur screenshots',
    multi_monitor_mode:          'Multi-monitor capture',
    idle_threshold_minutes:      'Idle threshold',
    auto_pause_minutes:          'Auto-pause timeout',
    early_clock_in_minutes:      'Early clock-in window',
};

export const SETTING_HELP = {
    screenshot_interval_minutes: 'How often the desktop app captures the screen while the employee is working.',
    screenshot_blur:             'Blurs screenshots on the device before upload to hide sensitive text.',
    multi_monitor_mode:          'Capture only the active screen, or every connected display.',
    idle_threshold_minutes:      'Minutes without keyboard or mouse input before the idle prompt appears.',
    auto_pause_minutes:          'Minutes without a response to the idle prompt before monitoring pauses.',
    early_clock_in_minutes:      'How many minutes before the shift starts an employee may clock in.',
};

export const INTERVAL_OPTIONS = [
    { value: 0,  label: 'Off' },
    { value: 5,  label: 'Every 5 minutes' },
    { value: 10, label: 'Every 10 minutes' },
    { value: 15, label: 'Every 15 minutes' },
    { value: 30, label: 'Every 30 minutes' },
];

export const MONITOR_OPTIONS = [
    { value: 'active', label: 'Active screen only' },
    { value: 'all',    label: 'All connected screens' },
];

export const MINUTE_LIMITS = {
    idle_threshold_minutes: { min: 1, max: 60 },
    auto_pause_minutes:     { min: 1, max: 240 },
    early_clock_in_minutes: { min: 0, max: 240 },
};

export function formatSetting(field, value) {
    if (value === null || value === undefined) return 'Inherit';
    switch (field) {
        case 'screenshot_interval_minutes':
            return value === 0 ? 'Off' : `Every ${value} min`;
        case 'screenshot_blur':
            return value ? 'On' : 'Off';
        case 'multi_monitor_mode':
            return value === 'all' ? 'All screens' : 'Active screen';
        default:
            return `${value} min`;
    }
}

export function pickSettings(source, fallback = null) {
    return Object.fromEntries(SETTING_FIELDS.map((f) => [f, source?.[f] ?? fallback]));
}
