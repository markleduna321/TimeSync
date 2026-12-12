import React from 'react';
import { Select } from 'antd';
import { RotateCcw } from 'lucide-react';
import { useGetDepartmentsQuery } from '@/features/organization/organizationApi';
import { useGetTeamsQuery } from '@/features/teams/teamsApi';
import { useGetTimesheetSubjectsQuery } from '@/features/timekeeping/timesheetApi';
import { RESOLUTION_OPTIONS } from './idleFormat';

function FieldError({ errors, name }) {
    return errors?.[name] ? <p className="mt-1 text-xs text-rose-600">{errors[name][0]}</p> : null;
}

const inputCls = (err) =>
    `mt-1 block w-full rounded-lg border px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 ${
        err ? 'border-rose-400 bg-rose-50' : 'border-slate-200'
    }`;

export default function IdleFilters({ filters, onChange, onReset, canFilterOthers, errors }) {
    const { data: deptData, isFetching: loadingDepts }    = useGetDepartmentsQuery({ active_only: 1 }, { skip: !canFilterOthers });
    const { data: teamData, isFetching: loadingTeams }    = useGetTeamsQuery(undefined, { skip: !canFilterOthers });
    const { data: subjectData, isFetching: loadingPeople } = useGetTimesheetSubjectsQuery(undefined, { skip: !canFilterOthers });

    const selectProps = (name, loading, options, placeholder) => ({
        id: `idle-${name}`,
        className: 'mt-1 w-full',
        value: filters[name] || undefined,
        onChange: (v) => onChange(name, v ?? ''),
        options,
        placeholder,
        loading,
        allowClear: true,
        showSearch: true,
        optionFilterProp: 'label',
        status: errors?.[name] ? 'error' : undefined,
    });

    return (
        <section aria-label="Filters" className="rounded-2xl border border-slate-100 bg-white p-4 shadow-sm sm:p-5">
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-6">
                <div>
                    <label htmlFor="idle-date_from" className="block text-sm font-medium text-slate-700">From</label>
                    <input
                        id="idle-date_from"
                        type="date"
                        value={filters.date_from}
                        max={filters.date_to || undefined}
                        onChange={(e) => onChange('date_from', e.target.value)}
                        className={inputCls(errors?.date_from)}
                    />
                    <FieldError errors={errors} name="date_from" />
                </div>
                <div>
                    <label htmlFor="idle-date_to" className="block text-sm font-medium text-slate-700">To</label>
                    <input
                        id="idle-date_to"
                        type="date"
                        value={filters.date_to}
                        min={filters.date_from || undefined}
                        onChange={(e) => onChange('date_to', e.target.value)}
                        className={inputCls(errors?.date_to)}
                    />
                    <FieldError errors={errors} name="date_to" />
                </div>

                {canFilterOthers && (
                    <>
                        <div>
                            <label htmlFor="idle-department_id" className="block text-sm font-medium text-slate-700">Department</label>
                            <Select {...selectProps('department_id', loadingDepts, (deptData?.data ?? []).map((d) => ({ value: d.id, label: d.name })), 'All departments')} />
                            <FieldError errors={errors} name="department_id" />
                        </div>
                        <div>
                            <label htmlFor="idle-team_id" className="block text-sm font-medium text-slate-700">Team</label>
                            <Select {...selectProps('team_id', loadingTeams, (teamData?.data ?? []).map((t) => ({ value: t.id, label: t.name })), 'All teams')} />
                            <FieldError errors={errors} name="team_id" />
                        </div>
                        <div>
                            <label htmlFor="idle-user_id" className="block text-sm font-medium text-slate-700">Employee</label>
                            <Select {...selectProps('user_id', loadingPeople, (subjectData?.data ?? []).map((u) => ({ value: u.id, label: u.name })), 'All employees')} />
                            <FieldError errors={errors} name="user_id" />
                        </div>
                    </>
                )}

                <div>
                    <label htmlFor="idle-resolution" className="block text-sm font-medium text-slate-700">Resolution</label>
                    <select
                        id="idle-resolution"
                        value={filters.resolution}
                        onChange={(e) => onChange('resolution', e.target.value)}
                        className={inputCls(errors?.resolution)}
                    >
                        {RESOLUTION_OPTIONS.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
                    </select>
                    <FieldError errors={errors} name="resolution" />
                </div>
            </div>

            <div className="mt-3 flex justify-end">
                <button
                    type="button"
                    onClick={onReset}
                    className="inline-flex items-center gap-1.5 rounded-lg px-2 py-1 text-sm font-medium text-slate-500 hover:text-indigo-600 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                >
                    <RotateCcw size={14} /> Reset filters
                </button>
            </div>
        </section>
    );
}
