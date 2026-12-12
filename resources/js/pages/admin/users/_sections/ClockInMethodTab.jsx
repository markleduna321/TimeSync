import React, { useEffect, useState } from 'react';
import { Spin, message } from 'antd';
import { CheckCircle2, FingerprintPattern, Globe, LogIn, MonitorCog } from 'lucide-react';
import {
    useGetUserClockInMethodsQuery,
    useUpdateUserClockInMethodsMutation,
} from '@/features/timekeeping/clockInMethodApi';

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
        help:  'For reference. Punches from biometric terminals are always accepted.',
    },
    {
        field: 'allow_desktop',
        icon:  MonitorCog,
        label: 'Desktop App (AsuraTrack)',
        help:  'Allows signing in to the AsuraTrack desktop tracker to clock in and record work activity.',
    },
];

const DEFAULTS = { allow_web: true, allow_biometric: true, allow_desktop: false };

export function ClockInMethodTabLabel() {
    return <span className="flex items-center gap-1.5"><LogIn size={13} /> Clock-in Method</span>;
}

export default function ClockInMethodTab({ user }) {
    const [form, setForm]     = useState(DEFAULTS);
    const [errors, setErrors] = useState({});
    const [saved, setSaved]   = useState(false);

    const { data, isLoading } = useGetUserClockInMethodsQuery(user?.id, { skip: !user?.id });
    const [update, { isLoading: saving }] = useUpdateUserClockInMethodsMutation();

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
                {METHODS.map(({ field, icon: Icon, label, help }) => {
                    const id = `clock-method-${field}`;
                    const checked = !!form[field];
                    return (
                        <label
                            key={field}
                            htmlFor={id}
                            className={`flex cursor-pointer items-start gap-3 rounded-xl border px-4 py-3 transition-colors focus-within:ring-2 focus-within:ring-indigo-500 ${
                                checked ? 'border-indigo-300 bg-indigo-50/60' : 'border-slate-200 bg-white hover:border-slate-300'
                            }`}
                        >
                            <input
                                id={id}
                                type="checkbox"
                                checked={checked}
                                onChange={() => toggle(field)}
                                disabled={saving}
                                className="mt-1 h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                            />
                            <Icon size={18} className={`mt-0.5 shrink-0 ${checked ? 'text-indigo-600' : 'text-slate-400'}`} />
                            <span>
                                <span className="block text-sm font-medium text-slate-700">{label}</span>
                                <span className="block text-xs text-slate-500">{help}</span>
                                {errors[field] && <span className="mt-1 block text-xs text-rose-600">{errors[field][0]}</span>}
                            </span>
                        </label>
                    );
                })}
            </fieldset>
            {errors.methods && <p id="clock-methods-error" className="text-xs text-rose-600">{errors.methods[0]}</p>}

            {!data?.data?.updated_at && (
                <p className="text-xs text-slate-400">Using the defaults (TimeSync Web and Biometric) until you save.</p>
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
