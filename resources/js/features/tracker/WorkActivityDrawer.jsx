import React, { useMemo, useState } from 'react';
import { Alert, Button, Drawer, Skeleton } from 'antd';
import { Bar } from 'react-chartjs-2';
import { BarElement, CategoryScale, Chart as ChartJS, LinearScale, Tooltip } from 'chart.js';
import { Activity, AppWindow, Camera, EyeOff, Hourglass, ImageOff, MonitorOff } from 'lucide-react';
import { useGetWorkActivityQuery } from '@/features/tracker/workActivityApi';
import ScreenshotLightbox from './ScreenshotLightbox';

ChartJS.register(CategoryScale, LinearScale, BarElement, Tooltip);

const RESOLUTION = {
    resumed:           { label: 'Resumed',           cls: 'bg-emerald-50 text-emerald-700 border-emerald-200' },
    switched_to_break: { label: 'Switched to Break', cls: 'bg-amber-50 text-amber-700 border-amber-200' },
    auto_paused:       { label: 'Auto-Paused',       cls: 'bg-orange-50 text-orange-700 border-orange-200' },
};

function clock(iso) {
    return iso ? new Date(iso).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', hour12: true }) : '—';
}

function minutes(m) {
    if (m === null || m === undefined) return '—';
    const h = Math.floor(m / 60);
    return h ? `${h}h ${String(m % 60).padStart(2, '0')}m` : `${m}m`;
}

function workDate(ymd) {
    if (!ymd) return '';
    const [y, mo, d] = ymd.split('-').map(Number);
    return new Date(y, mo - 1, d).toLocaleDateString([], { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' });
}

function activityTone(p) {
    if (p === null || p === undefined) return 'bg-slate-100 text-slate-500';
    if (p >= 60) return 'bg-emerald-50 text-emerald-700';
    if (p >= 30) return 'bg-amber-50 text-amber-700';
    return 'bg-rose-50 text-rose-700';
}

function Section({ icon: Icon, title, children }) {
    return (
        <section className="space-y-3">
            <h3 className="flex items-center gap-2 text-sm font-semibold text-slate-800">
                <Icon size={15} className="text-indigo-500" /> {title}
            </h3>
            {children}
        </section>
    );
}

function HourlyChart({ hourly }) {
    const data = {
        labels: hourly.map((h) => h.hour),
        datasets: [{
            label: 'Activity %',
            data: hourly.map((h) => h.activity_percent),
            backgroundColor: '#6366f1',
            borderRadius: 4,
            maxBarThickness: 28,
        }],
    };
    const options = {
        responsive: true,
        maintainAspectRatio: false,
        scales: { y: { min: 0, max: 100, ticks: { callback: (v) => `${v}%` } } },
        plugins: {
            tooltip: { callbacks: { afterLabel: (ctx) => `${hourly[ctx.dataIndex].minutes} min tracked` } },
        },
    };
    return (
        <div className="h-48" role="img" aria-label={`Hourly activity: ${hourly.map((h) => `${h.hour} ${h.activity_percent}%`).join(', ')}`}>
            <Bar data={data} options={options} />
        </div>
    );
}

/** Group captures taken at the same moment (multi-monitor) into one card. */
function groupShots(shots) {
    const groups = [];
    for (const shot of shots) {
        const last = groups[groups.length - 1];
        if (last && last.captured_at === shot.captured_at) last.shots.push(shot);
        else groups.push({ captured_at: shot.captured_at, shots: [shot] });
    }
    return groups;
}

/**
 * Read-only AsuraTrack activity for one day log. Used on Timesheets (managers/admins/team leads)
 * and My Time (own logs). Access is enforced by the API.
 */
export default function WorkActivityDrawer({ timeLogId, open, onClose }) {
    const [lightbox, setLightbox] = useState(null);
    const { data, isFetching, isError, error, refetch } = useGetWorkActivityQuery(timeLogId, {
        skip: !open || !timeLogId,
        refetchOnMountOrArgChange: 60,
    });

    const activity = data?.data;
    const log = activity?.time_log;
    const groups = useMemo(() => groupShots(activity?.screenshots ?? []), [activity]);
    const hasTracker = (activity?.tracked_minutes ?? 0) > 0 || (activity?.idle_blocks?.length ?? 0) > 0 || groups.length > 0
        || (activity?.flagged_punches ?? 0) > 0;
    const loading = isFetching && !activity;

    return (
        <>
            <Drawer
                open={open}
                onClose={onClose}
                placement="right"
                size="min(720px, 100vw)"
                destroyOnHidden
                title={
                    log ? (
                        <div className="min-w-0">
                            <p className="truncate text-base font-semibold text-slate-800">
                                Work Activity · {log.employee_name}
                            </p>
                            <p className="text-xs font-normal text-slate-500">
                                {workDate(log.date)} · {clock(log.clock_in)} → {clock(log.clock_out)} · {minutes(log.total_worked_minutes)} worked
                            </p>
                        </div>
                    ) : 'Work Activity'
                }
                extra={log && (
                    <span className={`whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-semibold ${activityTone(activity.overall_activity_percent)}`}>
                        {activity.overall_activity_percent === null ? 'No activity data' : `${activity.overall_activity_percent}% active`}
                    </span>
                )}
            >
                {loading ? (
                    <Skeleton active paragraph={{ rows: 10 }} />
                ) : isError ? (
                    <Alert
                        type="error"
                        showIcon
                        title={error?.data?.message ?? 'Could not load work activity.'}
                        action={error?.status !== 403 && <Button size="small" onClick={refetch}>Retry</Button>}
                    />
                ) : !hasTracker ? (
                    <div className="flex flex-col items-center justify-center gap-2 py-16 text-center">
                        <MonitorOff size={32} className="text-slate-300" />
                        <p className="text-sm font-medium text-slate-600">No desktop activity for this day</p>
                        <p className="max-w-sm text-sm text-slate-500">
                            Activity, idle time and screenshots appear here when the employee works with the AsuraTrack desktop app.
                        </p>
                    </div>
                ) : (
                    <div className="space-y-8">
                        {activity.flagged_punches > 0 && (
                            <Alert
                                type="warning"
                                showIcon
                                title={`${activity.flagged_punches} desktop punch${activity.flagged_punches === 1 ? '' : 'es'} had unusual clock drift — review before payroll.`}
                                description="The computer's clock differed from the server by more than 2 minutes when these punches were sent."
                            />
                        )}

                        <Section icon={Activity} title="Hourly Activity">
                            {activity.hourly.length ? (
                                <HourlyChart hourly={activity.hourly} />
                            ) : (
                                <p className="text-sm text-slate-500">No activity intervals recorded.</p>
                            )}
                        </Section>

                        <Section icon={AppWindow} title="Top Applications">
                            {activity.top_apps.length ? (
                                <ul className="space-y-2.5">
                                    {activity.top_apps.map((app) => (
                                        <li key={app.app}>
                                            <div className="mb-1 flex justify-between gap-3 text-sm">
                                                <span className="truncate font-medium text-slate-700">{app.app}</span>
                                                <span className="shrink-0 tabular-nums text-slate-500">{minutes(app.minutes)} · {app.percent}%</span>
                                            </div>
                                            <div className="h-2 rounded-full bg-slate-100" aria-hidden="true">
                                                <div className="h-2 rounded-full bg-indigo-500" style={{ width: `${app.percent}%` }} />
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            ) : (
                                <p className="text-sm text-slate-500">No application data recorded.</p>
                            )}
                        </Section>

                        <Section icon={Hourglass} title="Idle Blocks">
                            {activity.idle_blocks.length ? (
                                <ul className="divide-y divide-slate-100 rounded-xl border border-slate-100">
                                    {activity.idle_blocks.map((b) => {
                                        const meta = RESOLUTION[b.resolution] ?? { label: b.resolution, cls: 'bg-slate-50 text-slate-600 border-slate-200' };
                                        return (
                                            <li key={b.id} className="flex flex-col gap-1 px-4 py-2.5 sm:flex-row sm:items-center sm:justify-between">
                                                <span className="text-sm tabular-nums text-slate-700">
                                                    {clock(b.started_at)} – {clock(b.ended_at)} · {minutes(b.duration_minutes)}
                                                </span>
                                                <span className="flex items-center gap-2">
                                                    {b.note && <span className="text-xs text-slate-500">“{b.note}”</span>}
                                                    <span className={`rounded-full border px-2 py-0.5 text-xs font-medium ${meta.cls}`}>{meta.label}</span>
                                                </span>
                                            </li>
                                        );
                                    })}
                                </ul>
                            ) : (
                                <p className="text-sm text-slate-500">No idle time recorded.</p>
                            )}
                        </Section>

                        <Section icon={Camera} title="Screenshots">
                            {!activity.screenshots_available ? (
                                <Alert type="info" showIcon title="Screenshot storage is not configured on this server." />
                            ) : groups.length ? (
                                <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                                    {groups.map((g) => {
                                        const shot = g.shots[0];
                                        return (
                                            <button
                                                key={g.captured_at}
                                                type="button"
                                                onClick={() => setLightbox(g)}
                                                className="group overflow-hidden rounded-xl border border-slate-100 bg-white text-left shadow-sm hover:border-indigo-300 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                                                aria-label={`Open screenshot captured at ${clock(g.captured_at)}`}
                                            >
                                                <div className="relative aspect-video bg-slate-100">
                                                    {shot.url ? (
                                                        <img src={shot.url} alt="" loading="lazy" className="h-full w-full object-cover" />
                                                    ) : (
                                                        <div className="flex h-full items-center justify-center"><ImageOff size={20} className="text-slate-300" /></div>
                                                    )}
                                                    {g.shots.length > 1 && (
                                                        <span className="absolute right-1.5 top-1.5 rounded bg-slate-900/70 px-1.5 py-0.5 text-[10px] font-medium text-white">
                                                            {g.shots.length} screens
                                                        </span>
                                                    )}
                                                </div>
                                                <div className="flex items-center justify-between gap-2 px-2.5 py-1.5 text-xs">
                                                    <span className="tabular-nums text-slate-700">{clock(g.captured_at)}</span>
                                                    <span className="flex items-center gap-1.5">
                                                        {shot.is_blurred && <EyeOff size={12} className="text-violet-500" aria-label="Blurred" />}
                                                        <span className="tabular-nums text-slate-500">{shot.activity_percent}%</span>
                                                    </span>
                                                </div>
                                            </button>
                                        );
                                    })}
                                </div>
                            ) : (
                                <p className="text-sm text-slate-500">No screenshots captured.</p>
                            )}
                        </Section>
                    </div>
                )}
            </Drawer>

            <ScreenshotLightbox group={lightbox} onClose={() => setLightbox(null)} />
        </>
    );
}
