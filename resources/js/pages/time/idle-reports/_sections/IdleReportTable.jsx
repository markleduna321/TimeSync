import React from 'react';
import { Skeleton, Table } from 'antd';
import { MonitorPause, RotateCcw } from 'lucide-react';
import {
    RESOLUTION_META,
    formatClock,
    formatMinutes,
    formatPercent,
    formatWorkDate,
} from './idleFormat';

function idleTone(percent) {
    if (percent === null || percent === undefined) return 'text-slate-400';
    if (percent >= 30) return 'text-rose-600 font-semibold';
    if (percent >= 15) return 'text-amber-600 font-semibold';
    return 'text-slate-700';
}

function ResolutionTag({ resolution }) {
    const meta = RESOLUTION_META[resolution] ?? { label: resolution, className: 'bg-slate-50 text-slate-600 border-slate-200' };
    return (
        <span className={`inline-flex rounded-full border px-2 py-0.5 text-xs font-medium ${meta.className}`}>
            {meta.label}
        </span>
    );
}

function BlockList({ blocks }) {
    return (
        <div className="overflow-x-auto">
            <table className="w-full text-sm">
                <caption className="sr-only">Idle blocks</caption>
                <thead>
                    <tr className="text-left text-xs uppercase tracking-wider text-slate-400">
                        <th className="px-3 py-2 font-medium">Time</th>
                        <th className="px-3 py-2 font-medium">Duration</th>
                        <th className="px-3 py-2 font-medium">Resolution</th>
                        <th className="px-3 py-2 font-medium">Employee note</th>
                    </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                    {blocks.map((b) => (
                        <tr key={b.id}>
                            <td className="whitespace-nowrap px-3 py-2 tabular-nums text-slate-700">
                                {formatClock(b.started_at)} – {formatClock(b.ended_at)}
                            </td>
                            <td className="whitespace-nowrap px-3 py-2 tabular-nums text-slate-700">{formatMinutes(b.duration_minutes)}</td>
                            <td className="px-3 py-2"><ResolutionTag resolution={b.resolution} /></td>
                            <td className="px-3 py-2 text-slate-600">{b.note || <span className="text-slate-400">—</span>}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

export default function IdleReportTable({ rows, meta, isLoading, isFetching, onPageChange, onReset, showEmployee }) {
    const columns = [
        showEmployee && {
            title: 'Employee',
            dataIndex: 'employee_name',
            render: (name) => <span className="font-medium text-slate-800">{name}</span>,
        },
        {
            title: 'Date',
            dataIndex: 'date',
            render: (d) => <span className="whitespace-nowrap text-slate-700">{formatWorkDate(d)}</span>,
        },
        {
            title: 'Worked',
            dataIndex: 'worked_minutes',
            responsive: ['md'],
            render: (m) => <span className="tabular-nums text-slate-600">{formatMinutes(m)}</span>,
        },
        {
            title: 'Total Idle',
            dataIndex: 'total_idle_minutes',
            render: (m) => <span className="tabular-nums font-medium text-slate-800">{formatMinutes(m)}</span>,
        },
        {
            title: 'Idle %',
            dataIndex: 'idle_percent',
            render: (p) => <span className={`tabular-nums ${idleTone(p)}`}>{formatPercent(p)}</span>,
        },
        {
            title: 'Avg Activity',
            dataIndex: 'avg_activity_percent',
            responsive: ['lg'],
            render: (p) => <span className="tabular-nums text-slate-600">{formatPercent(p)}</span>,
        },
        {
            title: 'Blocks',
            dataIndex: 'block_count',
            render: (count, row) => (
                <span className="inline-flex items-center gap-1.5 whitespace-nowrap">
                    <span className="tabular-nums text-slate-700">{count}</span>
                    {row.auto_paused_count > 0 && (
                        <span className="rounded-full border border-orange-200 bg-orange-50 px-1.5 py-0.5 text-xs font-medium text-orange-700">
                            {row.auto_paused_count} auto-paused
                        </span>
                    )}
                </span>
            ),
        },
    ].filter(Boolean);

    if (isLoading) {
        return (
            <div className="rounded-2xl border border-slate-100 bg-white p-6 shadow-sm">
                <Skeleton active paragraph={{ rows: 6 }} />
            </div>
        );
    }

    if (!rows.length) {
        return (
            <div className="flex flex-col items-center justify-center gap-2 rounded-2xl border border-slate-100 bg-white px-4 py-16 text-center shadow-sm">
                <MonitorPause size={32} className="text-slate-300" />
                <p className="text-sm font-medium text-slate-600">No idle time recorded</p>
                <p className="max-w-md text-sm text-slate-500">
                    Idle blocks appear here once employees use the AsuraTrack desktop app. Try a different date range or filters.
                </p>
                <button
                    type="button"
                    onClick={onReset}
                    className="mt-1 inline-flex items-center gap-1.5 rounded text-sm font-medium text-indigo-600 hover:underline focus:outline-none focus:ring-2 focus:ring-indigo-500"
                >
                    <RotateCcw size={14} /> Reset filters
                </button>
            </div>
        );
    }

    return (
        <div className="overflow-hidden rounded-2xl border border-slate-100 bg-white shadow-sm">
            <Table
                rowKey="key"
                columns={columns}
                dataSource={rows}
                loading={isFetching}
                size="middle"
                scroll={{ x: 560 }}
                expandable={{
                    expandedRowRender: (row) => <BlockList blocks={row.blocks} />,
                    rowExpandable: (row) => row.blocks?.length > 0,
                }}
                pagination={{
                    current: meta?.current_page ?? 1,
                    pageSize: meta?.per_page ?? 20,
                    total: meta?.total ?? 0,
                    showSizeChanger: false,
                    hideOnSinglePage: true,
                    onChange: onPageChange,
                }}
            />
        </div>
    );
}
