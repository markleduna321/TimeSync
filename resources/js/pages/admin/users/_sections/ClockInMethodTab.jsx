import React, { useEffect, useState } from 'react';
import { Spin, message } from 'antd';
import { CheckCircle2, FingerprintPattern, Globe, LogIn, MonitorCog } from 'lucide-react';
import {
    useGetUserClockInMethodsQuery,
    useUpdateUserClockInMethodsMutation,
} from '@/features/timekeeping/clockInMethodApi';
import { useGetAddonPlansQuery } from '@/features/users/usersApi';

const METHODS = [
    {
        field: 'allow_web',
        icon:  Globe,
        label: 'TimeSync Web (My Time)',
        help:  'Clock in, lunch, breaks and clock out from the browser. When off, the web clock buttons are disabled.',
    },
    {
        field: 'allow_biometric',
        icon:  FingerprintPattern,
        label: 'Biometric terminal',
        addon: 'biometric',
        help:  'Allows punching in at biometric terminals. Uses one Biometric add-on seat.',
    },
    {
        field: 'allow_desktop',
        icon:  MonitorCog,
        label: 'Desktop App (AsuraTrack)',
        addon: 'asuratrack',
        help:  'Allows signing in to the AsuraTrack desktop tracker to clock in and record work activity. Uses one AsuraTrack add-on seat.',
    },
];

const DEFAULTS = { allow_web: true, allow_biometric: false, allow_desktop: false };

export function ClockInMethodTabLabel() {
    return <span className="flex items-center gap-1.5"><LogIn size={13} /> Clock-in Method</span>;
}

export default function ClockInMethodTab({ user }) {
    const [form, setForm]     = useState(DEFAULTS);
    const [errors, setErrors] = useState({});
    const [saved, setSaved]   = useState(false);

    const { data, isLoading } = useGetUserClockInMethodsQuery(user?.id, { skip: !user?.id });
    const { data: addonData, refetch: refetchAddons } = useGetAddonPlansQuery();
    const [update, { isLoading: saving }] = useUpdateUserClockInMethodsMutation();

    const addons = Object.fromEntries((addonData?.data ?? []).map((a) => [a.code, a]));
    const savedMethods = data?.data ?? DEFAULTS;
    const isSuperAdminTarget = (user?.roles ?? []).some((r) => (r?.slug ?? r) === 'super_admin');

    /** Why this method cannot be newly ticked, or null. Already-ticked methods can always stay ticked. */
    function lockReason(method) {
        const addon = method.addon && addons[method.addon];
        if (!addon || savedMethods[method.field]) return null;
        if (!addon.is_enabled) return `The ${addon.name} add-on is off. Ask your super admin to turn it on.`;
        if (!isSuperAdminTarget && addon.remaining <= 0) return `All ${addon.seats} ${addon.name} seats are in use.`;
        return null;
    }

    useEffect(() => {
        const m = data?.data;
        setForm(m ? { allow_web: m.allow_web, allow_biometric: m.allow_biometric, allow_desktop: m.allow_desktop } : DEFAULTS);
        setErrors({});
        setSaved(false);
    }, [user?.id, data]);

    function toggle(field) {
        setForm((f) => ({ ...f, [field]: !f[field] }));
        setErrors({});
        setSaved(false);
    }

    async function handleSave(e) {
        e.preventDefault();
        setErrors({});
        setSaved(false);
        if (!form.allow_web && !form.allow_biometric && !form.allow_desktop) {
            setErrors({ methods: ['Allow at least one clock-in method.'] });
            return;
        }
        try {
            await update({ userId: user.id, ...form }).unwrap();
            refetchAddons();
            setSaved(true);
            message.success('Clock-in methods saved.');
            setTimeout(() => setSaved(false), 3000);
        } catch (err) {
            if (err?.status === 422) setErrors(err.data?.errors ?? {});
            else message.error(err?.data?.message ?? 'Could not save clock-in methods. Please try again.');
        }
    }

    if (isLoading) return <div className="flex justify-center py-10"><Spin /></div>;

    return (
        <form onSubmit={handleSave} className="space-y-4 pt-1">
            <div>
                <p className="text-xs font-semibold uppercase tracking-wider text-slate-400">Clock-in Method</p>
                <p className="mt-1 text-sm text-slate-500">Choose how this employee may record their time. Tick any combination.</p>
            </div>

            <fieldset className="space-y-2" aria-describedby={errors.methods ? 'clock-methods-error' : undefined}>
                <legend className="sr-only">Allowed clock-in methods</legend>
                {METHODS.map((method) => {
                    const { field, icon: Icon, label, help } = method;
                    const id = `clock-method-${field}`;
                    const checked = !!form[field];
                    const locked = lockReason(method);
                    const disabled = saving || (!!locked && !checked);
                    const addon = method.addon && addons[method.addon];
                    return (
                        <label
                            key={field}
                            htmlFor={id}
                            className={`flex items-start gap-3 rounded-xl border px-4 py-3 transition-colors focus-within:ring-2 focus-within:ring-indigo-500 ${
                                disabled && !saving ? 'cursor-not-allowed opacity-70' : 'cursor-pointer'
                            } ${
                                checked ? 'border-indigo-300 bg-indigo-50/60' : 'border-slate-200 bg-white hover:border-slate-300'
                            }`}
                        >
                            <input
                                id={id}
                                type="checkbox"
                                checked={checked}
                                onChange={() => toggle(field)}
                                disabled={disabled}
                                aria-describedby={`${id}-help`}
                                className="mt-1 h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                            />
                            <Icon size={18} className={`mt-0.5 shrink-0 ${checked ? 'text-indigo-600' : 'text-slate-400'}`} />
                            <span id={`${id}-help`}>
                                <span className="flex flex-wrap items-center gap-2 text-sm font-medium text-slate-700">
                                    {label}
                                    {addon && (
                                        <span className={`rounded-full px-2 py-0.5 text-[11px] font-medium ${
                                            addon.is_enabled ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'
                                        }`}>
                                            {addon.is_enabled ? `${addon.name} · ${addon.used}/${addon.seats} seats` : `${addon.name} add-on off`}
                                        </span>
                                    )}
                                </span>
                                <span className="block text-xs text-slate-500">{help}</span>
                                {locked && !checked && <span className="mt-1 block text-xs text-amber-600">{locked}</span>}
                                {errors[field] && <span className="mt-1 block text-xs text-rose-600">{errors[field][0]}</span>}
                            </span>
                        </label>
                    );
                })}
            </fieldset>
            {errors.methods && <p id="clock-methods-error" className="text-xs text-rose-600">{errors.methods[0]}</p>}

            {!data?.data?.updated_at && (
                <p className="text-xs text-slate-400">Using the default (TimeSync Web only) until you save.</p>
            )}

            <div className="flex items-center justify-end gap-3 border-t border-slate-100 pt-2">
                {saved && (
                    <span className="inline-flex items-center gap-1 text-xs font-medium text-emerald-600">
                        <CheckCircle2 size={13} /> Saved
                    </span>
                )}
                <button
                    type="submit"
                    disabled={saving}
                    className="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition-colors disabled:opacity-60"
                >
                    {saving && <Spin size="small" />}
                    Save Clock-in Method
                </button>
            </div>
        </form>
    );
}
