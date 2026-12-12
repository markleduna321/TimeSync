import React from 'react';
import * as XLSX from 'xlsx';
import { message } from 'antd';
import { FileSpreadsheet } from 'lucide-react';
import { useLazyGetIdleReportExportQuery } from '@/features/tracker/idleReportsApi';
import { RESOLUTION_META, formatClock } from './idleFormat';

// One spreadsheet row per idle block, with the day's totals repeated for filtering in Excel.
function toSheetRows(rows) {
    return rows.flatMap((r) => r.blocks.map((b) => ({
        Employee:              r.employee_name,
        Date:                  r.date,
        'Worked (min)':        r.worked_minutes ?? '',
        'Day Idle (min)':      r.total_idle_minutes,
        'Idle %':              r.idle_percent ?? '',
        'Avg Activity %':      r.avg_activity_percent ?? '',
        'Block Start':         formatClock(b.started_at),
        'Block End':           formatClock(b.ended_at),
        'Block Duration (min)': b.duration_minutes,
        Resolution:            RESOLUTION_META[b.resolution]?.label ?? b.resolution,
        'Employee Note':       b.note ?? '',
    })));
}

export default function IdleExportButton({ params, disabled }) {
    const [fetchExport, { isFetching }] = useLazyGetIdleReportExportQuery();

    async function handleExport() {
        try {
            const result = await fetchExport(params).unwrap();
            const rows = toSheetRows(result?.data ?? []);
            if (!rows.length) {
                message.info('Nothing to export for these filters.');
                return;
            }
            const ws = XLSX.utils.json_to_sheet(rows);
            const wb = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(wb, ws, 'Idle Report');
            XLSX.writeFile(wb, `idle-report_${params.date_from}_to_${params.date_to}.xlsx`);
            message.success('Idle report exported.');
        } catch (err) {
            const fieldError = err?.data?.errors && Object.values(err.data.errors)[0]?.[0];
            message.error(fieldError ?? err?.data?.message ?? 'Could not export the idle report.');
        }
    }

    return (
        <button
            type="button"
            onClick={handleExport}
            disabled={disabled || isFetching}
            className="inline-flex items-center justify-center gap-2 rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 shadow-sm hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 disabled:opacity-60 transition-colors"
        >
            {isFetching ? (
                <svg className="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle className="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" strokeWidth="4" />
                    <path className="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z" />
                </svg>
            ) : (
                <FileSpreadsheet size={15} />
            )}
            Export .xlsx
        </button>
    );
}
