import React, { useState, useEffect } from 'react';
import { Modal, Radio, Select, Spin, message } from 'antd';
import { Calendar } from 'lucide-react';
import {
    useCreateHolidayMutation,
    useUpdateHolidayMutation,
    useGetHolidayCountriesQuery,
} from '@/features/payroll/payrollApi';

const DEFAULT_FORM = { date: '', name: '', type: 'regular', description: '', scope: 'local', holiday_country_id: null };

export default function HolidayFormModal({
    open,
    onClose,
    editingHoliday,
    initialScope = 'local',
    initialCountryId = null,
}) {
    const [form, setForm]     = useState(DEFAULT_FORM);
    const [errors, setErrors] = useState({});

    const [createHoliday, { isLoading: creating }] = useCreateHolidayMutation();
    const [updateHoliday, { isLoading: updating }] = useUpdateHolidayMutation();
    const { data: countryData, isLoading: loadingCountries } = useGetHolidayCountriesQuery(undefined, { skip: !open });
    const isLoading = creating || updating;

    const countries       = countryData?.data ?? [];
    const isInternational = form.scope === 'international';

    useEffect(() => {
        if (!open) return;
        if (editingHoliday) {
            setForm({
                date:               editingHoliday.date        ?? '',
                name:               editingHoliday.name        ?? '',
                type:               editingHoliday.type        ?? 'regular',
                description:        editingHoliday.description ?? '',
                scope:              editingHoliday.scope       ?? 'local',
                holiday_country_id: editingHoliday.holiday_country_id ?? null,
            });
        } else {
            // Start from whatever the page is currently filtered to.
            setForm({ ...DEFAULT_FORM, scope: initialScope, holiday_country_id: initialCountryId });
        }
        setErrors({});
    }, [open, editingHoliday, initialScope, initialCountryId]);

    function set(field, value) {
        setForm((f) => ({ ...f, [field]: value }));
        setErrors((e) => ({ ...e, [field]: undefined }));
    }

    function setScope(scope) {
        setForm((f) => ({ ...f, scope }));
        // A date can be free in one calendar and taken in another.
        setErrors((e) => ({ ...e, date: undefined, holiday_country_id: undefined }));
    }

    async function handleSubmit(e) {
        e.preventDefault();
        setErrors({});

        // The API treats a missing country as a local holiday, so this must be caught here.
        if (isInternational && !form.holiday_country_id) {
            setErrors({ holiday_country_id: ['Select the country this holiday belongs to.'] });
            return;
        }

        const payload = {
            date:               form.date,
            name:               form.name,
            type:               form.type,
            description:        form.description,
            holiday_country_id: isInternational ? form.holiday_country_id : null,
        };

        try {
            if (editingHoliday) {
                await updateHoliday({ id: editingHoliday.id, ...payload }).unwrap();
                message.success('Holiday updated.');
            } else {
                await createHoliday(payload).unwrap();
                message.success('Holiday added.');
            }
            onClose();
        } catch (err) {
            if (err?.status === 422) setErrors(err.data?.errors ?? {});
            else message.error(err?.data?.message ?? 'Could not save the holiday. Please try again.');
        }
    }

    return (
        <Modal
            open={open}
            onCancel={onClose}
            footer={null}
            title={
                <div className="flex items-center gap-2 text-slate-800">
                    <Calendar size={17} className="text-indigo-500" />
                    {editingHoliday ? 'Edit Holiday' : 'Add Holiday'}
                </div>
            }
            destroyOnHidden
        >
            <form onSubmit={handleSubmit} className="mt-4 space-y-4">
                {/* Calendar: local or a specific country */}
                <div>
                    <span className="block text-sm font-medium text-slate-700" id="h-scope-label">
                        Applies to
                    </span>
                    <Radio.Group
                        aria-labelledby="h-scope-label"
                        className="mt-1"
                        value={form.scope}
                        onChange={(e) => setScope(e.target.value)}
                        disabled={isLoading}
                        options={[
                            { value: 'local', label: 'Local holiday' },
                            { value: 'international', label: 'International holiday' },
                        ]}
                    />
                    <p className="mt-1 text-sm text-slate-500">
                        {isInternational
                            ? 'Only employees assigned to the selected country observe this holiday.'
                            : 'Employees on the local holiday calendar observe this holiday.'}
                    </p>
                </div>

                {isInternational && (
                    <div>
                        <label className="block text-sm font-medium text-slate-700" htmlFor="h-country">
                            Country <span className="text-rose-500">*</span>
                        </label>
                        <Select
                            id="h-country"
                            className="mt-1 w-full"
                            placeholder="Select a country"
                            value={form.holiday_country_id ?? undefined}
                            onChange={(value) => set('holiday_country_id', value ?? null)}
                            options={countries.map((c) => ({ value: c.id, label: `${c.name} (${c.code})` }))}
                            showSearch
                            optionFilterProp="label"
                            allowClear
                            loading={loadingCountries}
                            disabled={isLoading}
                            status={errors.holiday_country_id ? 'error' : undefined}
                            notFoundContent={loadingCountries ? 'Loading countries…' : 'No countries found'}
                        />
                        {errors.holiday_country_id && (
                            <p className="mt-1 text-xs text-rose-600">{errors.holiday_country_id[0]}</p>
                        )}
                        {!loadingCountries && countries.length === 0 && (
                            <p className="mt-1 text-xs text-amber-600">
                                No countries yet. Close this form and use “Add International Country” on the
                                Holidays page first.
                            </p>
                        )}
                    </div>
                )}

                {/* Date */}
                <div>
                    <label className="block text-sm font-medium text-slate-700" htmlFor="h-date">
                        Date
                    </label>
                    <input
                        id="h-date"
                        type="date"
                        value={form.date}
                        onChange={(e) => set('date', e.target.value)}
                        className={`mt-1 block w-full rounded-lg border px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 ${
                            errors.date ? 'border-rose-400 bg-rose-50' : 'border-slate-200'
                        }`}
                        disabled={isLoading}
                    />
                    {errors.date && <p className="mt-1 text-xs text-rose-600">{errors.date[0]}</p>}
                </div>

                {/* Name */}
                <div>
                    <label className="block text-sm font-medium text-slate-700" htmlFor="h-name">
                        Holiday Name
                    </label>
                    <input
                        id="h-name"
                        type="text"
                        value={form.name}
                        onChange={(e) => set('name', e.target.value)}
                        className={`mt-1 block w-full rounded-lg border px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 ${
                            errors.name ? 'border-rose-400 bg-rose-50' : 'border-slate-200'
                        }`}
                        placeholder="e.g. New Year's Day"
                        disabled={isLoading}
                    />
                    {errors.name && <p className="mt-1 text-xs text-rose-600">{errors.name[0]}</p>}
                </div>

                {/* Type */}
                <div>
                    <label className="block text-sm font-medium text-slate-700" htmlFor="h-type">
                        Type
                    </label>
                    <select
                        id="h-type"
                        value={form.type}
                        onChange={(e) => set('type', e.target.value)}
                        className="mt-1 block w-full rounded-lg border border-slate-200 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        disabled={isLoading}
                    >
                        <option value="regular">Regular Holiday</option>
                        <option value="special">Special Non-Working Day</option>
                    </select>
                </div>

                {/* Description */}
                <div>
                    <label className="block text-sm font-medium text-slate-700" htmlFor="h-desc">
                        Description <span className="text-slate-400">(optional)</span>
                    </label>
                    <textarea
                        id="h-desc"
                        value={form.description}
                        onChange={(e) => set('description', e.target.value)}
                        rows={2}
                        className="mt-1 block w-full rounded-lg border border-slate-200 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        placeholder="Brief note about this holiday"
                        disabled={isLoading}
                    />
                </div>

                <div className="flex justify-end gap-2 pt-2">
                    <button
                        type="button"
                        onClick={onClose}
                        disabled={isLoading}
                        className="rounded-lg border border-slate-200 px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50 transition-colors"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        disabled={isLoading}
                        className="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 transition-colors disabled:opacity-60"
                    >
                        {isLoading && <Spin size="small" />}
                        {editingHoliday ? 'Save Changes' : 'Add Holiday'}
                    </button>
                </div>
            </form>
        </Modal>
    );
}
