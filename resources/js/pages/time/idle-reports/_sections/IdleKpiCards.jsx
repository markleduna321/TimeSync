import React from 'react';
import { Skeleton } from 'antd';
import { Hourglass, Percent, PauseCircle } from 'lucide-react';
import { formatPercent } from './idleFormat';

function Card({ icon: Icon, label, value, hint, tone }) {
    return (
        <div className="rounded-2xl border border-slate-100 bg-white p-5 shadow-sm">
            <div className="flex items-center gap-3">
                <div className={`rounded-xl p-2 ${tone}`}>
                    <Icon size={18} />
                </div>
                <p className="text-sm font-medium text-slate-500">{label}</p>
            </div>
            <p className="mt-3 text-2xl font-bold tabular-nums text-slate-800">{value}</p>
            <p className="mt-0.5 text-xs text-slate-500">{hint}</p>
        </div>
    );
}

export default function IdleKpiCards({ kpis, isLoading }) {
    if (isLoading) {
        return (
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                {[0, 1, 2].map((i) => (
                    <div key={i} className="rounded-2xl border border-slate-100 bg-white p-5 shadow-sm">
                        <Skeleton active paragraph={{ rows: 1 }} />
                    </div>
                ))}
            </div>
        );
    }

    return (
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <Card
                icon={Hourglass}
                label="Total Idle Hours"
                value={`${kpis?.total_idle_hours ?? 0}h`}
                hint={`Across ${kpis?.days ?? 0} employee-day${kpis?.days === 1 ? '' : 's'}`}
                tone="bg-indigo-50 text-indigo-600"
            />
            <Card
                icon={Percent}
                label="Average Idle %"
                value={formatPercent(kpis?.avg_idle_percent)}
                hint="Idle time ÷ worked time, for days with a time log"
                tone="bg-amber-50 text-amber-600"
            />
            <Card
                icon={PauseCircle}
                label="Auto-Paused"
                value={kpis?.auto_paused_count ?? 0}
                hint="Idle prompts left unanswered"
                tone="bg-orange-50 text-orange-600"
            />
        </div>
    );
}
