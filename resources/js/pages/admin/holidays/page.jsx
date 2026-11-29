import React, { useState } from 'react';
import MainLayout from '@/Layouts/MainLayout';
import { Modal, message } from 'antd';
import { Calendar, Globe, MapPin, Plus, Pencil, Trash2 } from 'lucide-react';
import {
    useGetHolidaysQuery,
    useDeleteHolidayMutation,
    useGetHolidayCountriesQuery,
} from '@/features/payroll/payrollApi';
import HolidayFormModal from './_sections/HolidayFormModal';
import HolidayCountryModal from './_sections/HolidayCountryModal';

const YEAR = new Date().getFullYear();

const TYPE_BADGE = {
    regular: 'bg-red-50 text-red-600 border border-red-200',
    special: 'bg-amber-50 text-amber-600 border border-amber-200',
};

const SCOPES = [
    { value: 'all',           label: 'All' },
    { value: 'local',         label: 'Local' },
    { value: 'international', label: 'International' },
];

const EMPTY_COPY = {
    all:           'Add local or international holidays so payroll and attendance can account for them.',
    local:         'Local holidays apply to employees on the local holiday calendar.',
    international: 'International holidays apply only to employees assigned to that country.',
};

export default function AdminHolidaysPage() {
    const [year, setYear]                   = useState(YEAR);
    const [scope, setScope]                 = useState('all');
    const [countryCode, setCountryCode]     = useState('');
    const [modalOpen, setModalOpen]         = useState(false);
    const [countryModalOpen, setCountryModalOpen] = useState(false);
    const [editingHoliday, setEditingHoliday] = useState(null);

    const { data: countryData } = useGetHolidayCountriesQuery();
    const countries = countryData?.data ?? [];
    // Resolved against the live list so a deleted country can never stay selected.
    const selectedCountry = scope === 'international'
        ? countries.find((c) => c.code === countryCode) ?? null
        : null;

    const { currentData, isFetching } = useGetHolidaysQuery({
        year,
        ...(scope !== 'all' ? { scope } : {}),
        ...(selectedCountry ? { country: selectedCountry.code } : {}),
    });
    const [deleteHoliday] = useDeleteHolidayMutation();

    const holidays  = currentData?.data ?? [];
    const isLoading = isFetching && !currentData;

    function changeScope(next) {
        setScope(next);
        if (next !== 'international') setCountryCode('');
    }

    function openCreate() {
        setEditingHoliday(null);
        setModalOpen(true);
    }

    function openEdit(h) {
        setEditingHoliday(h);
        setModalOpen(true);
    }

    function confirmDelete(h) {
        Modal.confirm({
            title: 'Delete Holiday',
            content: `Remove "${h.name}" from the holiday list?`,
            okText: 'Delete',
            okButtonProps: { danger: true },
            cancelText: 'Cancel',
            onOk: async () => {
                try {
                    await deleteHoliday(h.id).unwrap();
                    message.success('Holiday deleted.');
                } catch (err) {
                    message.error(err?.data?.message ?? 'Could not delete the holiday.');
                }
            },
        });
    }

    return (
        <div className="space-y-6">
            {/* Header */}
            <div className="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                <div>
                    <h1 className="text-xl font-bold text-slate-800">Holidays</h1>
                    <p className="mt-0.5 text-sm text-slate-500">
                        Manage local and international holidays for payroll computation. Each employee's
                        calendar is set in their Pay Settings.
                    </p>
                </div>
                <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                    <button
                        onClick={() => setCountryModalOpen(true)}
                        className="inline-flex items-center justify-center gap-2 rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 shadow-sm hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition-colors"
                    >
                        <Globe size={15} />
                        Add International Country
                    </button>
                    <button
                        onClick={openCreate}
                        className="inline-flex items-center justify-center gap-2 rounded-xl bg-indigo-600 px-4 py-2 text-sm font-medium text-white shadow-sm hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition-colors"
                    >
                        <Plus size={15} />
                        Add Holiday
                    </button>
                </div>
            </div>

            {/* Filters */}
            <div className="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center lg:gap-4">
                <div className="flex items-center gap-2">
                    <label className="text-sm font-medium text-slate-600" htmlFor="holiday-year">Year:</label>
                    <select
                        id="holiday-year"
                        value={year}
                        onChange={(e) => setYear(Number(e.target.value))}
                        className="rounded-lg border border-slate-200 px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    >
                        {[YEAR - 1, YEAR, YEAR + 1].map((y) => (
                            <option key={y} value={y}>{y}</option>
                        ))}
                    </select>
                </div>

                <div role="group" aria-label="Filter by calendar" className="inline-flex rounded-lg border border-slate-200 bg-white p-0.5">
                    {SCOPES.map((s) => (
                        <button
                            key={s.value}
                            type="button"
                            aria-pressed={scope === s.value}
                            onClick={() => changeScope(s.value)}
                            className={`rounded-md px-3 py-1.5 text-sm font-medium focus:outline-none focus:ring-2 focus:ring-indigo-500 transition-colors ${
                                scope === s.value
                                    ? 'bg-indigo-600 text-white'
                                    : 'text-slate-600 hover:bg-slate-50'
                            }`}
                        >
                            {s.label}
                        </button>
                    ))}
                </div>

                {scope === 'international' && (
                    <div className="flex items-center gap-2">
                        <label className="text-sm font-medium text-slate-600" htmlFor="holiday-country">Country:</label>
                        <select
                            id="holiday-country"
                            value={selectedCountry?.code ?? ''}
                            onChange={(e) => setCountryCode(e.target.value)}
                            className="rounded-lg border border-slate-200 px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        >
                            <option value="">All countries</option>
                            {countries.map((c) => (
                                <option key={c.code} value={c.code}>{c.name}</option>
                            ))}
                        </select>
                    </div>
                )}
            </div>

            {/* Table */}
            <div className="rounded-2xl border border-slate-100 bg-white shadow-sm overflow-hidden">
                {isLoading ? (
                    <div className="flex items-center justify-center py-16 text-slate-400 text-sm">
                        Loading holidays…
                    </div>
                ) : holidays.length === 0 ? (
                    <div className="flex flex-col items-center justify-center gap-2 px-4 py-16 text-center">
                        <Calendar size={32} className="text-slate-300" />
                        <p className="text-sm font-medium text-slate-600">
                            No {scope === 'all' ? '' : `${scope} `}holidays for {year}
                            {selectedCountry ? ` in ${selectedCountry.name}` : ''}
                        </p>
                        <p className="text-sm text-slate-500">{EMPTY_COPY[scope]}</p>
                        <button
                            onClick={openCreate}
                            className="text-sm text-indigo-600 hover:underline font-medium focus:outline-none focus:ring-2 focus:ring-indigo-500 rounded"
                        >
                            Add a holiday
                        </button>
                    </div>
                ) : (
                    <div className="overflow-x-auto">
                    <table className="w-full text-sm">
                        <thead className="bg-slate-50 border-b border-slate-100">
                            <tr>
                                <th className="px-5 py-3 text-left font-medium text-slate-500">Date</th>
                                <th className="px-5 py-3 text-left font-medium text-slate-500">Name</th>
                                <th className="px-5 py-3 text-left font-medium text-slate-500">Country</th>
                                <th className="px-5 py-3 text-left font-medium text-slate-500">Type</th>
                                <th className="px-5 py-3 text-left font-medium text-slate-500">Description</th>
                                <th className="px-5 py-3 text-right font-medium text-slate-500">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-50">
                            {holidays.map((h) => (
                                <tr key={h.id} className="hover:bg-slate-50 transition-colors">
                                    <td className="px-5 py-3 font-mono text-slate-700 whitespace-nowrap">{h.date}</td>
                                    <td className="px-5 py-3 font-medium text-slate-800">{h.name}</td>
                                    <td className="px-5 py-3 whitespace-nowrap">
                                        {h.country ? (
                                            <span className="inline-flex items-center gap-1 rounded-full border border-sky-200 bg-sky-50 px-2.5 py-0.5 text-xs font-medium text-sky-700">
                                                <Globe size={12} />
                                                {h.country.name}
                                            </span>
                                        ) : (
                                            <span className="inline-flex items-center gap-1 rounded-full border border-slate-200 bg-slate-50 px-2.5 py-0.5 text-xs font-medium text-slate-600">
                                                <MapPin size={12} />
                                                Local
                                            </span>
                                        )}
                                    </td>
                                    <td className="px-5 py-3">
                                        <span className={`rounded-full px-2.5 py-0.5 text-xs font-medium capitalize ${TYPE_BADGE[h.type] ?? ''}`}>
                                            {h.type === 'regular' ? 'Regular' : 'Special'}
                                        </span>
                                    </td>
                                    <td className="px-5 py-3 text-slate-500 max-w-xs truncate">{h.description ?? '—'}</td>
                                    <td className="px-5 py-3 text-right">
                                        <div className="inline-flex items-center gap-1">
                                            <button
                                                onClick={() => openEdit(h)}
                                                className="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-indigo-600 focus:outline-none focus:ring-2 focus:ring-indigo-500 transition-colors"
                                                aria-label={`Edit ${h.name}`}
                                                title="Edit"
                                            >
                                                <Pencil size={14} />
                                            </button>
                                            <button
                                                onClick={() => confirmDelete(h)}
                                                className="rounded-lg p-1.5 text-slate-400 hover:bg-rose-50 hover:text-rose-600 focus:outline-none focus:ring-2 focus:ring-rose-500 transition-colors"
                                                aria-label={`Delete ${h.name}`}
                                                title="Delete"
                                            >
                                                <Trash2 size={14} />
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    </div>
                )}
            </div>

            <HolidayFormModal
                open={modalOpen}
                onClose={() => setModalOpen(false)}
                editingHoliday={editingHoliday}
                initialScope={scope === 'international' ? 'international' : 'local'}
                initialCountryId={selectedCountry?.id ?? null}
            />

            <HolidayCountryModal
                open={countryModalOpen}
                onClose={() => setCountryModalOpen(false)}
            />
        </div>
    );
}

AdminHolidaysPage.layout = (page) => <MainLayout>{page}</MainLayout>;
