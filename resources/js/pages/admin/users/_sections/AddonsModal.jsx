import React, { useEffect, useState } from 'react';
import { InputNumber, Modal, Spin, Switch, message } from 'antd';
import { FingerprintPattern, MonitorCog, Puzzle } from 'lucide-react';
import { useGetAddonPlansQuery, useUpdateAddonPlanMutation } from '@/features/users/usersApi';

const META = {
    biometric: {
        icon: FingerprintPattern,
        description: 'Punches from biometric terminals. A seat is one user with Biometric ticked in their Clock-in Method.',
        offWarning: 'Biometric terminals will be refused for everyone. Ticks are kept and apply again when it is turned back on.',
    },
    asuratrack: {
        icon: MonitorCog,
        description: 'AsuraTrack desktop app (timekeeping and activity monitoring). A seat is one user with Desktop App ticked.',
        offWarning: 'Desktop app sign-in will be refused for everyone. Recorded activity and screenshots stay viewable.',
    },
};

function peso(amount) {
    return '₱' + Number(amount ?? 0).toLocaleString('en-PH', { minimumFractionDigits: 0, maximumFractionDigits: 2 });
}

function Field({ id, label, error, children }) {
    return (
        <div>
            <label className="block text-sm font-medium text-slate-700" htmlFor={id}>{label}</label>
            <div className="mt-1">{children}</div>
            {error && <p className="mt-1 text-xs text-rose-600">{error[0]}</p>}
        </div>
    );
}

function AddonCard({ plan }) {
    const [form, setForm]     = useState(null);
    const [errors, setErrors] = useState({});
    const [save, { isLoading: saving }] = useUpdateAddonPlanMutation();
    const meta = META[plan.code] ?? { icon: Puzzle, description: '', offWarning: '' };
    const Icon = meta.icon;

    useEffect(() => {
        setForm({ is_enabled: plan.is_enabled, seats: plan.seats, price_per_seat: plan.price_per_seat, min_seats: plan.min_seats });
        setErrors({});
    }, [plan]);

    if (!form) return null;

    const id = `addon-${plan.code}`;
    const usedPct = plan.seats > 0 ? Math.min(100, Math.round((plan.used / plan.seats) * 100)) : 100;
    const isFull = plan.is_enabled && plan.remaining <= 0;
    const isDirty = form.is_enabled !== plan.is_enabled || form.seats !== plan.seats
        || form.price_per_seat !== plan.price_per_seat || form.min_seats !== plan.min_seats;

    function set(field, value) {
        setForm((f) => ({ ...f, [field]: value }));
        setErrors((e) => ({ ...e, [field]: undefined, ...(field !== 'price_per_seat' ? { seats: undefined } : {}) }));
    }

    async function handleSave(e) {
        e.preventDefault();
        setErrors({});
        try {
            await save({ code: plan.code, ...form }).unwrap();
            message.success(`${plan.name} add-on updated.`);
        } catch (err) {
            if (err?.status === 422) setErrors(err.data?.errors ?? {});
            else message.error(err?.data?.message ?? `Could not update the ${plan.name} add-on. Please try again.`);
        }
    }

    return (
        <form onSubmit={handleSave} aria-labelledby={`${id}-title`} className="space-y-4 rounded-xl border border-slate-200 p-4">
            <div className="flex items-start justify-between gap-4">
                <div className="flex items-start gap-3">
                    <div className={`rounded-xl p-2 ${form.is_enabled ? 'bg-indigo-50 text-indigo-600' : 'bg-slate-100 text-slate-400'}`}>
                        <Icon size={18} />
                    </div>
                    <div>
                        <p id={`${id}-title`} className="text-sm font-semibold text-slate-800">{plan.name}</p>
                        <p className="text-xs text-slate-500">{meta.description}</p>
                    </div>
                </div>
                <Switch
                    aria-label={`${plan.name} add-on`}
                    checked={form.is_enabled}
                    disabled={saving}
                    onChange={(checked) => set('is_enabled', checked)}
                    checkedChildren="On"
                    unCheckedChildren="Off"
                />
            </div>
            {errors.is_enabled && <p className="text-xs text-rose-600">{errors.is_enabled[0]}</p>}

            {/* Usage as saved */}
            <div>
                <div className="flex items-baseline justify-between gap-3 text-xs">
                    <span className="font-medium text-slate-700">{plan.used} of {plan.seats} seats used</span>
                    <span className={isFull ? 'font-medium text-rose-600' : 'text-slate-500'}>
                        {!plan.is_enabled ? 'Off' : isFull ? 'Full' : `${plan.remaining} left`}
                    </span>
                </div>
                <div
                    className="mt-1.5 h-2 w-full overflow-hidden rounded-full bg-slate-200"
                    role="progressbar"
                    aria-label={`${plan.name} seats used`}
                    aria-valuemin={0}
                    aria-valuemax={plan.seats}
                    aria-valuenow={Math.min(plan.used, plan.seats)}
                >
                    <div className={`h-full rounded-full ${isFull ? 'bg-rose-500' : 'bg-indigo-500'}`} style={{ width: `${usedPct}%` }} />
                </div>
            </div>

            {plan.is_enabled && !form.is_enabled && (
                <p className="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-700">{meta.offWarning}</p>
            )}

            <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <Field id={`${id}-seats`} label="Seats" error={errors.seats}>
                    <InputNumber id={`${id}-seats`} className="w-full" min={1} precision={0} value={form.seats}
                        onChange={(v) => set('seats', v)} disabled={saving} status={errors.seats ? 'error' : undefined} />
                </Field>
                <Field id={`${id}-price`} label="Price per seat (₱)" error={errors.price_per_seat}>
                    <InputNumber id={`${id}-price`} className="w-full" min={0} precision={2} value={form.price_per_seat}
                        onChange={(v) => set('price_per_seat', v)} disabled={saving} status={errors.price_per_seat ? 'error' : undefined} />
                </Field>
                <Field id={`${id}-min`} label="Minimum seats" error={errors.min_seats}>
                    <InputNumber id={`${id}-min`} className="w-full" min={1} precision={0} value={form.min_seats}
                        onChange={(v) => set('min_seats', v)} disabled={saving} status={errors.min_seats ? 'error' : undefined} />
                </Field>
            </div>

            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <p className="text-sm text-slate-600">
                    {form.seats ?? 0} seats × {peso(form.price_per_seat)} ={' '}
                    <span className="font-bold text-slate-800">{peso((form.seats ?? 0) * (form.price_per_seat ?? 0))}</span>
                </p>
                <div className="flex items-center justify-end gap-2">
                    {isDirty && <span className="text-xs text-amber-600">Unsaved changes</span>}
                    <button
                        type="submit"
                        disabled={saving || !isDirty}
                        className="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition-colors disabled:opacity-60"
                    >
                        {saving && <Spin size="small" />}
                        Save {plan.name}
                    </button>
                </div>
            </div>
        </form>
    );
}

/** Super admin only: switch the Biometric and AsuraTrack add-ons and set their seats and pricing. */
export default function AddonsModal({ open, onClose }) {
    const { data, isLoading, isError, refetch } = useGetAddonPlansQuery(undefined, { skip: !open });
    const plans = data?.data ?? [];

    return (
        <Modal
            open={open}
            onCancel={onClose}
            footer={null}
            width={640}
            title={
                <div className="flex items-center gap-2 text-slate-800">
                    <Puzzle size={17} className="text-indigo-500" />
                    Add-ons
                </div>
            }
            destroyOnHidden
        >
            {isLoading ? (
                <div className="flex items-center justify-center py-16"><Spin /></div>
            ) : isError ? (
                <div className="mt-4 rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-600">
                    Could not load add-ons.{' '}
                    <button type="button" onClick={refetch}
                        className="rounded font-medium text-indigo-600 hover:underline focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        Try again
                    </button>
                </div>
            ) : (
                <div className="mt-4 space-y-4">
                    <p className="text-xs text-slate-500">Super admins are not counted. Admins assign seats in each user's Clock-in Method tab.</p>
                    {plans.map((plan) => <AddonCard key={plan.code} plan={plan} />)}
                </div>
            )}
        </Modal>
    );
}
