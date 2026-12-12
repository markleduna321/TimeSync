// Formatting shared by the Idle Reports table, KPI cards and export.

export const RESOLUTION_META = {
    resumed:           { label: 'Resumed',           className: 'bg-emerald-50 text-emerald-700 border-emerald-200' },
    switched_to_break: { label: 'Switched to Break', className: 'bg-amber-50 text-amber-700 border-amber-200' },
    auto_paused:       { label: 'Auto-Paused',       className: 'bg-orange-50 text-orange-700 border-orange-200' },
};

export const RESOLUTION_OPTIONS = [
    { value: '', label: 'All resolutions' },
    ...Object.entries(RESOLUTION_META).map(([value, { label }]) => ({ value, label })),
];

function pad(n) {
    return String(n).padStart(2, '0');
}

export function toDateInput(date) {
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

export function currentMonthRange() {
    const now = new Date();
    return {
        date_from: toDateInput(new Date(now.getFullYear(), now.getMonth(), 1)),
        date_to:   toDateInput(new Date(now.getFullYear(), now.getMonth() + 1, 0)),
    };
}

export function formatMinutes(minutes) {
    if (minutes === null || minutes === undefined) return '—';
    const h = Math.floor(minutes / 60);
    const m = minutes % 60;
    return h ? `${h}h ${pad(m)}m` : `${m}m`;
}

export function formatPercent(value) {
    return value === null || value === undefined ? '—' : `${value}%`;
}

export function formatWorkDate(ymd) {
    const [y, m, d] = ymd.split('-').map(Number);
    return new Date(y, m - 1, d).toLocaleDateString([], { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' });
}

export function formatClock(iso) {
    if (!iso) return '—';
    return new Date(iso).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', hour12: true });
}
