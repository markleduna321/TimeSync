import React, { useEffect, useState } from 'react';
import { InputNumber, Modal, Spin, Switch, message } from 'antd';
import { Server, Users } from 'lucide-react';
import { useGetSeatPlanQuery, useUpdateSeatPlanMutation } from '@/features/users/usersApi';

const EMPTY_FORM = { is_enabled: true, seats: null, price_per_seat: null, min_seats: null };

function peso(amount) {
    return '₱' + Number(amount ?? 0).toLocaleString('en-PH', { minimumFractionDigits: 0, maximumFractionDigits: 2 });
}

function Field({ id, label, error, hint, children }) {
    return (
        <div>
            <label className="block text-sm font-medium text-slate-700" htmlFor={id}>{label}</label>
            <div className="mt-1">{children}</div>
            {error
                ? <p className="mt-1 text-xs text-rose-600">{error[0]}</p>
                : hint && <p className="mt-1 text-xs text-slate-500">{hint}</p>}
        </div>
    );
}

export default function UserLimitModal({ open, onClose }) {
    const [form, setForm]     = useState(EMPTY_FORM);
    const [errors, setErrors] = useState({});

    const { data, isLoading, isError, refetch } = useGetSeatPlanQuery(undefined, { skip: !open });
    const [savePlan, { isLoading: saving }] = useUpdateSeatPlanMutation();

    const plan = data?.data;

    useEffect(() => {
        if (!open || !plan) return;
        setForm({
            is_enabled:     plan.is_enabled,
            seats:          plan.plan_seats,
            price_per_seat: plan.price_per_seat,
            min_seats:      plan.min_seats,
        });
        setErrors({});
    }, [open, plan]);

    const enabled   = form.is_enabled;
    const baseSeats = plan?.base_seats ?? 10;
    const used      = plan?.used ?? 0;
    const limit     = plan?.seats ?? 0;
    const usedPct   = limit > 0 ? Math.min(100, Math.round((used / limit) * 100)) : 100;
    const isFull    = used >= limit;

    const isDirty = !!plan && (
        form.is_enabled !== plan.is_enabled
        || form.seats !== plan.plan_seats
        || form.price_per_seat !== plan.price_per_seat
        || form.min_seats !== plan.min_seats
    );

    function set(field, value) {
        setForm((f) => ({ ...f, [field]: value }));
        setErrors((e) => ({ ...e, [field]: undefined, ...(field !== 'price_per_seat' ? { seats: undefined } : {}) }));
    }

    async function handleSave(e) {
        e.preventDefault();
        setErrors({});
        try {
            await savePlan(form).unwrap();
            message.success('User limit updated.');
            onClose();
        } catch (err) {
            if (err?.status === 422) setErrors(err.data?.errors ?? {});
            else message.error(err?.data?.message ?? 'Could not update the user limit. Please try again.');
        }
    }

    return (
        <Modal
            open={open}
            onCancel={onClose}
            footer={null}
            title={
                <div className="flex items-center gap-2 text-slate-800">
                    <Users size={17} className="text-indigo-500" />
                    User Limit
                </div>
            }
            destroyOnHidden
        >
            {isLoading ? (
                <div className="flex items-center justify-center py-16">
                    <Spin />
                </div>
            ) : isError || !plan ? (
                <div className="mt-4 rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-600">
                    Could not load the user limit.{' '}
                    <button
                        type="button"
                        onClick={refetch}
                        className="font-medium text-indigo-600 hover:underline focus:outline-none focus:ring-2 focus:ring-indigo-500 rounded"
                    >
                        Try again
                    </button>
                </div>
            ) : (
                <form onSubmit={handleSave} className="mt-4 space-y-4">
                    {/* Current usage (as saved) */}
                    <div className="rounded-xl border border-slate-200 bg-slate-50 p-4">
                        <div className="flex items-baseline justify-between gap-3">
                            <p className="text-sm font-medium text-slate-800">
                                {used} of {limit} users
                            </p>
                            <p className={`text-xs font-medium ${isFull ? 'text-rose-600' : 'text-slate-500'}`}>
                                {isFull ? 'Full' : `${plan.remaining} left`}
                            </p>
                        </div>
                        <div
                            className="mt-2 h-2 w-full overflow-hidden rounded-full bg-slate-200"
                            role="progressbar"
                            aria-label="Users against the limit"
                            aria-valuemin={0}
                            aria-valuemax={limit}
                            aria-valuenow={Math.min(used, limit)}
                        >
                            <div
                                className={`h-full rounded-full transition-all ${isFull ? 'bg-rose-500' : 'bg-indigo-500'}`}
                                style={{ width: `${usedPct}%` }}
                            />
                        </div>
                        <p className="mt-2 text-xs text-slate-500">Super admins are not counted.</p>
                    </div>

                    {/* On/off switch */}
                    <div className="flex items-center justify-between gap-4 rounded-lg border border-slate-200 bg-white px-4 py-3">
                        <div>
                            <p id="seat-plan-switch-label" className="text-sm font-medium text-slate-800">Seat plan</p>
                            <p className="text-xs text-slate-500">
                                {enabled
                                    ? 'On — the limit is the number of seats below.'
                                    : `Off — the limit is fixed at ${baseSeats} users.`}
                            </p>
                        </div>
                        <Switch
                            aria-labelledby="seat-plan-switch-label"
                            checked={enabled}
                            disabled={saving}
                            onChange={(checked) => set('is_enabled', checked)}
                        />
                    </div>
                    {errors.is_enabled && <p className="text-xs text-rose-600">{errors.is_enabled[0]}</p>}

                    {!enabled && (
                        <div className="flex gap-3 rounded-lg border border-slate-200 bg-slate-50 px-4 py-3">
                            <Server size={16} className="mt-0.5 shrink-0 text-slate-400" />
                            <p className="text-xs text-slate-600">
                                When the server reaches {baseSeats} users, anyone adding another sees{' '}
                                <span className="font-medium">“Server full. Upgrade your server to add more users.”</span>{' '}
                                Seats and pricing below are kept and apply again when the seat plan is turned on.
                            </p>
                        </div>
                    )}
                    {!enabled && used > baseSeats && (
                        <p className="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-700">
                            <span className="font-medium">There are {used} users, more than the limit of {baseSeats}.</span>{' '}
                            Nobody will be removed, but no users can be added until fewer than {baseSeats} remain or
                            the seat plan is turned back on.
                        </p>
                    )}

                    {/* Seats and pricing */}
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <Field id="seat-plan-seats" label="Seats" error={errors.seats}>
                            <InputNumber
                                id="seat-plan-seats"
                                className="w-full"
                                min={1}
                                precision={0}
                                value={form.seats}
                                onChange={(value) => set('seats', value)}
                                disabled={saving || !enabled}
                                status={errors.seats ? 'error' : undefined}
                            />
                        </Field>
                        <Field id="seat-plan-price" label="Price per seat (₱)" error={errors.price_per_seat}>
                            <InputNumber
                                id="seat-plan-price"
                                className="w-full"
                                min={0}
                                precision={2}
                                value={form.price_per_seat}
                                onChange={(value) => set('price_per_seat', value)}
                                disabled={saving || !enabled}
                                status={errors.price_per_seat ? 'error' : undefined}
                            />
                        </Field>
                        <Field id="seat-plan-min" label="Minimum seats" error={errors.min_seats}>
                            <InputNumber
                                id="seat-plan-min"
                                className="w-full"
                                min={1}
                                precision={0}
                                value={form.min_seats}
                                onChange={(value) => set('min_seats', value)}
                                disabled={saving || !enabled}
                                status={errors.min_seats ? 'error' : undefined}
                            />
                        </Field>
                    </div>

                    {enabled && (
                        <div className="flex items-center justify-between gap-3 rounded-lg border border-indigo-100 bg-indigo-50 px-4 py-3">
                            <p className="text-sm text-slate-600">
                                {form.seats ?? 0} seats × {peso(form.price_per_seat)}
                            </p>
                            <p className="text-sm font-bold text-slate-800">
                                {peso((form.seats ?? 0) * (form.price_per_seat ?? 0))}
                            </p>
                        </div>
                    )}

                    <div className="flex items-center justify-end gap-2 pt-2">
                        {isDirty && <span className="mr-auto text-xs text-amber-600">Unsaved changes</span>}
                        <button
                            type="button"
                            onClick={onClose}
                            disabled={saving}
                            className="rounded-lg border border-slate-200 px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 transition-colors"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            disabled={saving || !isDirty}
                            className="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition-colors disabled:opacity-60"
                        >
                            {saving && <Spin size="small" />}
                            Save
                        </button>
                    </div>
                </form>
            )}
        </Modal>
    );
}
