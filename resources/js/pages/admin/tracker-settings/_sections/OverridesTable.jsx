import React from 'react';
import { Skeleton, Table, Tag, Tooltip } from 'antd';
import { AlertTriangle, Pencil, Plus, SlidersHorizontal, Trash2, User, Users2 } from 'lucide-react';
import { SETTING_LABELS, formatSetting } from './settingFields';

function formatUpdated(iso) {
    if (!iso) return '—';
    return new Date(iso).toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' });
}

export default function OverridesTable({ overrides, isLoading, onAdd, onEdit, onDelete }) {
    const columns = [
        {
            title: 'Scope',
            dataIndex: 'scope_type',
            width: 120,
            render: (scope) => scope === 'team' ? (
                <span className="inline-flex items-center gap-1 rounded-full border border-sky-200 bg-sky-50 px-2.5 py-0.5 text-xs font-medium text-sky-700">
                    <Users2 size={12} /> Team
                </span>
            ) : (
                <span className="inline-flex items-center gap-1 rounded-full border border-violet-200 bg-violet-50 px-2.5 py-0.5 text-xs font-medium text-violet-700">
                    <User size={12} /> Employee
                </span>
            ),
        },
        {
            title: 'Target',
            dataIndex: 'target_name',
            render: (name, row) => (
                <div className="flex items-center gap-1.5">
                    <span className="font-medium text-slate-800">{name}</span>
                    {row.conflicts?.length > 0 && (
                        <Tooltip title={`Some members are also in ${row.conflicts.join(', ')}, which overrides the same settings. The most recently updated team override wins; add an employee override to settle it.`}>
                            <span
                                tabIndex={0}
                                aria-label={`Overlaps with ${row.conflicts.join(', ')}`}
                                className="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-700 focus:outline-none focus:ring-2 focus:ring-amber-400"
                            >
                                <AlertTriangle size={12} /> Overlap
                            </span>
                        </Tooltip>
                    )}
                </div>
            ),
        },
        {
            title: 'Overridden Settings',
            dataIndex: 'overridden_fields',
            render: (fields, row) => (
                <div className="flex flex-wrap gap-1">
                    {fields.map((f) => (
                        <Tag key={f} className="m-0">
                            {SETTING_LABELS[f]}: <span className="font-medium">{formatSetting(f, row[f])}</span>
                        </Tag>
                    ))}
                </div>
            ),
        },
        {
            title: 'Updated',
            dataIndex: 'updated_at',
            width: 130,
            responsive: ['md'],
            render: (iso) => <span className="whitespace-nowrap text-slate-500">{formatUpdated(iso)}</span>,
        },
        {
            title: <span className="sr-only">Actions</span>,
            key: 'actions',
            width: 96,
            align: 'right',
            render: (_, row) => (
                <div className="inline-flex items-center gap-1">
                    <button
                        type="button"
                        onClick={() => onEdit(row)}
                        className="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-indigo-600 focus:outline-none focus:ring-2 focus:ring-indigo-500 transition-colors"
                        aria-label={`Edit override for ${row.target_name}`}
                        title="Edit"
                    >
                        <Pencil size={14} />
                    </button>
                    <button
                        type="button"
                        onClick={() => onDelete(row)}
                        className="rounded-lg p-1.5 text-slate-400 hover:bg-rose-50 hover:text-rose-600 focus:outline-none focus:ring-2 focus:ring-rose-500 transition-colors"
                        aria-label={`Delete override for ${row.target_name}`}
                        title="Delete"
                    >
                        <Trash2 size={14} />
                    </button>
                </div>
            ),
        },
    ];

    return (
        <section aria-labelledby="overrides-heading" className="rounded-2xl border border-slate-100 bg-white shadow-sm">
            <div className="flex flex-col gap-3 border-b border-slate-100 p-5 sm:flex-row sm:items-center sm:justify-between sm:p-6">
                <div className="flex items-start gap-3">
                    <div className="rounded-xl bg-indigo-50 p-2 text-indigo-600">
                        <SlidersHorizontal size={18} />
                    </div>
                    <div>
                        <h2 id="overrides-heading" className="text-base font-bold text-slate-800">Team &amp; Employee Overrides</h2>
                        <p className="text-sm text-slate-500">Employee overrides win over team overrides, which win over company defaults.</p>
                    </div>
                </div>
                <button
                    type="button"
                    onClick={onAdd}
                    className="inline-flex items-center justify-center gap-2 rounded-xl bg-indigo-600 px-4 py-2 text-sm font-medium text-white shadow-sm hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition-colors"
                >
                    <Plus size={15} />
                    Add Override
                </button>
            </div>

            {isLoading ? (
                <div className="p-6"><Skeleton active paragraph={{ rows: 4 }} /></div>
            ) : overrides.length === 0 ? (
                <div className="flex flex-col items-center justify-center gap-2 px-4 py-14 text-center">
                    <SlidersHorizontal size={32} className="text-slate-300" />
                    <p className="text-sm font-medium text-slate-600">No overrides yet</p>
                    <p className="max-w-md text-sm text-slate-500">
                        Every employee uses the company defaults. Add an override to use different settings for a team or a single employee.
                    </p>
                    <button
                        type="button"
                        onClick={onAdd}
                        className="rounded text-sm font-medium text-indigo-600 hover:underline focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    >
                        Add an override
                    </button>
                </div>
            ) : (
                <Table
                    rowKey="id"
                    columns={columns}
                    dataSource={overrides}
                    pagination={{ pageSize: 10, hideOnSinglePage: true }}
                    scroll={{ x: 640 }}
                    size="middle"
                />
            )}
        </section>
    );
}
