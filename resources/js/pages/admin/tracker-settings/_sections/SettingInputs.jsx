import React from 'react';
import { InputNumber, Radio, Select, Switch } from 'antd';
import {
    INTERVAL_OPTIONS,
    MINUTE_LIMITS,
    MONITOR_OPTIONS,
    SETTING_HELP,
    SETTING_LABELS,
    formatSetting,
} from './settingFields';

const INHERIT = 'inherit';

/**
 * The six monitoring inputs.
 * Without `inherited`, every field needs a value (company defaults).
 * With `inherited` (the company defaults), each field can be left blank to inherit.
 */
export default function SettingInputs({ idPrefix, values, onChange, errors = {}, disabled = false, inherited = null }) {
    const canInherit = inherited !== null;

    function inheritLabel(field) {
        return `Inherit company default (${formatSetting(field, inherited?.[field])})`;
    }

    function selectValue(field, value) {
        if (value === null || value === undefined) return canInherit ? INHERIT : undefined;
        if (field === 'screenshot_blur') return value ? 'on' : 'off';
        return value;
    }

    function fromSelect(field, value) {
        if (value === INHERIT) return null;
        if (field === 'screenshot_blur') return value === 'on';
        return value;
    }

    function withInherit(field, options) {
        return canInherit ? [{ value: INHERIT, label: inheritLabel(field) }, ...options] : options;
    }

    function renderControl(field) {
        const id     = `${idPrefix}-${field}`;
        const status = errors[field] ? 'error' : undefined;
        const value  = values[field];

        if (field === 'screenshot_interval_minutes') {
            return (
                <Select
                    id={id}
                    className="w-full"
                    value={selectValue(field, value)}
                    onChange={(v) => onChange(field, fromSelect(field, v))}
                    options={withInherit(field, INTERVAL_OPTIONS)}
                    disabled={disabled}
                    status={status}
                />
            );
        }

        if (field === 'screenshot_blur') {
            if (!canInherit) {
                return (
                    <Switch
                        id={id}
                        checked={!!value}
                        onChange={(checked) => onChange(field, checked)}
                        disabled={disabled}
                        checkedChildren="On"
                        unCheckedChildren="Off"
                    />
                );
            }
            return (
                <Select
                    id={id}
                    className="w-full"
                    value={selectValue(field, value)}
                    onChange={(v) => onChange(field, fromSelect(field, v))}
                    options={withInherit(field, [{ value: 'on', label: 'On' }, { value: 'off', label: 'Off' }])}
                    disabled={disabled}
                    status={status}
                />
            );
        }

        if (field === 'multi_monitor_mode') {
            if (!canInherit) {
                return (
                    <Radio.Group
                        aria-labelledby={`${id}-label`}
                        value={value}
                        onChange={(e) => onChange(field, e.target.value)}
                        options={MONITOR_OPTIONS}
                        disabled={disabled}
                    />
                );
            }
            return (
                <Select
                    id={id}
                    className="w-full"
                    value={selectValue(field, value)}
                    onChange={(v) => onChange(field, fromSelect(field, v))}
                    options={withInherit(field, MONITOR_OPTIONS)}
                    disabled={disabled}
                    status={status}
                />
            );
        }

        const { min, max } = MINUTE_LIMITS[field];
        return (
            <InputNumber
                id={id}
                className="w-full"
                min={min}
                max={max}
                precision={0}
                value={value ?? null}
                onChange={(v) => onChange(field, v ?? null)}
                placeholder={canInherit ? `Inherit (${inherited?.[field] ?? '—'} min)` : undefined}
                disabled={disabled}
                status={status}
            />
        );
    }

    return (
        <div className="grid grid-cols-1 gap-5 md:grid-cols-2">
            {Object.keys(SETTING_LABELS).map((field) => {
                const id = `${idPrefix}-${field}`;
                const isMinutes = field in MINUTE_LIMITS;
                return (
                    <div key={field}>
                        <label id={`${id}-label`} htmlFor={id} className="block text-sm font-medium text-slate-700">
                            {SETTING_LABELS[field]}
                            {isMinutes && <span className="font-normal text-slate-400"> (minutes)</span>}
                        </label>
                        <div className="mt-1">{renderControl(field)}</div>
                        {errors[field] ? (
                            <p className="mt-1 text-xs text-rose-600">{errors[field][0]}</p>
                        ) : (
                            <p className="mt-1 text-xs text-slate-500">{SETTING_HELP[field]}</p>
                        )}
                    </div>
                );
            })}
        </div>
    );
}
