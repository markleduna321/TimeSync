import React, { useEffect, useRef, useState } from 'react';
import { Modal, Spin, message } from 'antd';
import { Check, Globe, Pencil, Plus, Trash2, X } from 'lucide-react';
import {
    useGetHolidayCountriesQuery,
    useCreateHolidayCountryMutation,
    useUpdateHolidayCountryMutation,
    useDeleteHolidayCountryMutation,
} from '@/features/payroll/payrollApi';

const EMPTY_FORM = { name: '', code: '' };

function inputCls(hasError) {
    return `block w-full rounded-lg border px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 ${
        hasError ? 'border-rose-400 bg-rose-50' : 'border-slate-200'
    }`;
}

function plural(count, word) {
    return `${count} ${word}${count === 1 ? '' : 's'}`;
}

function usageLabel(country) {
    const holidays = country.holidays_count ?? 0;
    const users    = country.users_count ?? 0;
    if (holidays === 0 && users === 0) return 'Not used yet';
    return `${plural(holidays, 'holiday')} · ${plural(users, 'employee')}`;
}

export default function HolidayCountryModal({ open, onClose }) {
    const [form, setForm]           = useState(EMPTY_FORM);
    const [errors, setErrors]       = useState({});
    const [editing, setEditing]     = useState(null); // { code, name }
    const [editError, setEditError] = useState(null);
    const nameRef = useRef(null);

    const { data, isLoading } = useGetHolidayCountriesQuery(undefined, { skip: !open });
    const [createCountry, { isLoading: creating }] = useCreateHolidayCountryMutation();
    const [updateCountry, { isLoading: renaming }] = useUpdateHolidayCountryMutation();
    const [deleteCountry] = useDeleteHolidayCountryMutation();

    const countries = data?.data ?? [];

    useEffect(() => {
        if (!open) return;
        setForm(EMPTY_FORM);
        setErrors({});
        setEditing(null);
        setEditError(null);
    }, [open]);

    function set(field, value) {
        setForm((f) => ({ ...f, [field]: value }));
        setErrors((e) => ({ ...e, [field]: undefined }));
    }

    async function handleAdd(e) {
        e.preventDefault();
        setErrors({});
        const name = form.name.trim();
        try {
            await createCountry({ name, code: form.code.trim().toUpperCase() }).unwrap();
            message.success(`${name} added to international countries.`);
            setForm(EMPTY_FORM);
            nameRef.current?.focus();
        } catch (err) {
            if (err?.status === 422) setErrors(err.data?.errors ?? {});
            else message.error(err?.data?.message ?? 'Could not add the country. Please try again.');
        }
    }

    function startEdit(country) {
        setEditing({ code: country.code, name: country.name });
        setEditError(null);
    }

    function cancelEdit() {
        setEditing(null);
        setEditError(null);
    }

    async function handleRename(e) {
        e.preventDefault();
        setEditError(null);
        try {
            await updateCountry({ code: editing.code, name: editing.name.trim() }).unwrap();
            message.success('Country renamed.');
            cancelEdit();
        } catch (err) {
            if (err?.status === 422) setEditError(err.data?.errors?.name?.[0] ?? 'Enter a valid name.');
            else message.error(err?.data?.message ?? 'Could not rename the country. Please try again.');
        }
    }

    function confirmDelete(country) {
        const holidays = country.holidays_count ?? 0;
        const users    = country.users_count ?? 0;

        if (holidays > 0 || users > 0) {
            Modal.warning({
                title: `${country.name} is still in use`,
                content: `It is used by ${plural(holidays, 'holiday')} and ${plural(users, 'employee')}. `
                    + 'Delete those holidays and switch those employees to another country first.',
                okText: 'Got it',
            });
            return;
        }

        Modal.confirm({
            title: 'Delete Country',
            content: `Remove "${country.name}" from the international country list?`,
            okText: 'Delete',
            okButtonProps: { danger: true },
            cancelText: 'Cancel',
            onOk: async () => {
                try {
                    await deleteCountry(country.code).unwrap();
                    message.success(`${country.name} removed.`);
                } catch (err) {
                    message.error(
                        err?.data?.errors?.country?.[0] ?? err?.data?.message ?? 'Could not delete the country.'
                    );
                }
            },
        });
    }

    return (
        <Modal
            open={open}
            onCancel={onClose}
            footer={null}
            title={
                <div className="flex items-center gap-2 text-slate-800">
                    <Globe size={17} className="text-indigo-500" />
                    International Countries
                </div>
            }
            destroyOnHidden
        >
            <p className="mt-2 text-sm text-slate-500">
                Countries added here appear in the country dropdown when you add an international holiday
                and when you assign a holiday calendar to an employee.
            </p>

            {/* Add form */}
            <form onSubmit={handleAdd} className="mt-4 rounded-xl border border-slate-200 bg-slate-50 p-4">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-start">
                    <div className="flex-1">
                        <label className="block text-sm font-medium text-slate-700" htmlFor="hc-name">
                            Country name
                        </label>
                        <input
                            id="hc-name"
                            ref={nameRef}
                            type="text"
                            value={form.name}
                            onChange={(e) => set('name', e.target.value)}
                            className={`mt-1 ${inputCls(errors.name)}`}
                            placeholder="e.g. United States"
                            maxLength={100}
                            disabled={creating}
                        />
                        {errors.name && <p className="mt-1 text-xs text-rose-600">{errors.name[0]}</p>}
                    </div>
                    <div className="sm:w-28">
                        <label className="block text-sm font-medium text-slate-700" htmlFor="hc-code">
                            Code
                        </label>
                        <input
                            id="hc-code"
                            type="text"
                            value={form.code}
                            onChange={(e) => set('code', e.target.value.toUpperCase())}
                            className={`mt-1 font-mono uppercase ${inputCls(errors.code)}`}
                            placeholder="US"
                            maxLength={3}
                            disabled={creating}
                        />
                        {errors.code && <p className="mt-1 text-xs text-rose-600">{errors.code[0]}</p>}
                    </div>
                </div>
                <div className="mt-3 flex items-center justify-between gap-3">
                    <p className="text-xs text-slate-500">The code is 2–3 letters and cannot be changed later.</p>
                    <button
                        type="submit"
                        disabled={creating || !form.name.trim() || !form.code.trim()}
                        className="inline-flex shrink-0 items-center gap-2 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition-colors disabled:opacity-60"
                    >
                        {creating ? <Spin size="small" /> : <Plus size={15} />}
                        Add Country
                    </button>
                </div>
            </form>

            {/* List */}
            <div className="mt-5">
                <h3 className="text-xs font-medium uppercase tracking-wider text-slate-400">
                    Countries{countries.length > 0 ? ` (${countries.length})` : ''}
                </h3>

                {isLoading ? (
                    <div className="flex items-center justify-center py-10">
                        <Spin />
                    </div>
                ) : countries.length === 0 ? (
                    <div className="flex flex-col items-center gap-2 py-8 text-center">
                        <Globe size={32} className="text-slate-300" />
                        <p className="text-sm font-medium text-slate-600">No countries yet</p>
                        <p className="text-sm text-slate-500">
                            Add a country to start recording its international holidays.
                        </p>
                        <button
                            type="button"
                            onClick={() => nameRef.current?.focus()}
                            className="text-sm font-medium text-indigo-600 hover:underline focus:outline-none focus:ring-2 focus:ring-indigo-500 rounded"
                        >
                            Add your first country
                        </button>
                    </div>
                ) : (
                    <ul className="mt-2 max-h-72 divide-y divide-slate-100 overflow-y-auto rounded-xl border border-slate-100">
                        {countries.map((country) => {
                            const isEditing = editing?.code === country.code;

                            return (
                                <li key={country.code} className="px-4 py-3">
                                    {isEditing ? (
                                        <form onSubmit={handleRename}>
                                            <label className="sr-only" htmlFor={`hc-rename-${country.code}`}>
                                                Rename {country.name}
                                            </label>
                                            <div className="flex items-center gap-2">
                                                <input
                                                    id={`hc-rename-${country.code}`}
                                                    type="text"
                                                    autoFocus
                                                    value={editing.name}
                                                    onChange={(e) => {
                                                        setEditing((prev) => ({ ...prev, name: e.target.value }));
                                                        setEditError(null);
                                                    }}
                                                    onKeyDown={(e) => {
                                                        // Escape leaves rename mode without closing the whole modal.
                                                        if (e.key === 'Escape') {
                                                            e.stopPropagation();
                                                            cancelEdit();
                                                        }
                                                    }}
                                                    className={inputCls(editError)}
                                                    maxLength={100}
                                                    disabled={renaming}
                                                />
                                                <button
                                                    type="submit"
                                                    disabled={renaming || !editing.name.trim()}
                                                    className="inline-flex shrink-0 items-center gap-1 rounded-lg bg-indigo-600 px-3 py-2 text-sm font-medium text-white hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 disabled:opacity-60"
                                                >
                                                    {renaming ? <Spin size="small" /> : <Check size={14} />}
                                                    Save
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={cancelEdit}
                                                    disabled={renaming}
                                                    className="inline-flex shrink-0 items-center gap-1 rounded-lg border border-slate-200 px-3 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                                                >
                                                    <X size={14} />
                                                    Cancel
                                                </button>
                                            </div>
                                            {editError && <p className="mt-1 text-xs text-rose-600">{editError}</p>}
                                        </form>
                                    ) : (
                                        <div className="flex items-center justify-between gap-3">
                                            <div className="min-w-0">
                                                <p className="flex items-center gap-2 text-sm font-medium text-slate-800">
                                                    <span className="truncate">{country.name}</span>
                                                    <span className="shrink-0 rounded-full border border-sky-200 bg-sky-50 px-2 py-0.5 font-mono text-xs text-sky-700">
                                                        {country.code}
                                                    </span>
                                                </p>
                                                <p className="text-sm text-slate-500">{usageLabel(country)}</p>
                                            </div>
                                            <div className="inline-flex shrink-0 items-center gap-1">
                                                <button
                                                    type="button"
                                                    onClick={() => startEdit(country)}
                                                    className="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-indigo-600 focus:outline-none focus:ring-2 focus:ring-indigo-500 transition-colors"
                                                    aria-label={`Rename ${country.name}`}
                                                    title="Rename"
                                                >
                                                    <Pencil size={14} />
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => confirmDelete(country)}
                                                    className="rounded-lg p-1.5 text-slate-400 hover:bg-rose-50 hover:text-rose-600 focus:outline-none focus:ring-2 focus:ring-rose-500 transition-colors"
                                                    aria-label={`Delete ${country.name}`}
                                                    title="Delete"
                                                >
                                                    <Trash2 size={14} />
                                                </button>
                                            </div>
                                        </div>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                )}
            </div>

            <div className="mt-5 flex justify-end">
                <button
                    type="button"
                    onClick={onClose}
                    className="rounded-lg border border-slate-200 px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 transition-colors"
                >
                    Done
                </button>
            </div>
        </Modal>
    );
}
