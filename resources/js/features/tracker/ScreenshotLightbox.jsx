import React, { useEffect, useMemo, useState } from 'react';
import { Modal, Tabs } from 'antd';
import { EyeOff, ImageOff } from 'lucide-react';

function formatClock(iso) {
    return iso ? new Date(iso).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', hour12: true }) : '—';
}

function ScreenImage({ shot }) {
    if (!shot.url) {
        return (
            <div className="flex h-64 flex-col items-center justify-center gap-2 rounded-xl bg-slate-50 text-sm text-slate-500">
                <ImageOff size={28} className="text-slate-300" />
                This screenshot could not be loaded.
            </div>
        );
    }
    return (
        <img
            src={shot.url}
            alt={`Screen ${shot.screen_index + 1} captured at ${formatClock(shot.captured_at)}`}
            className="max-h-[70vh] w-full rounded-xl border border-slate-100 bg-slate-50 object-contain"
        />
    );
}

/** Full-size view of one capture time; one tab per monitor. Read-only — screenshots cannot be deleted. */
export default function ScreenshotLightbox({ group, onClose }) {
    const [active, setActive] = useState('0');

    useEffect(() => {
        setActive('0');
    }, [group]);

    const items = useMemo(() => (group?.shots ?? []).map((shot, i) => ({
        key: String(i),
        label: `Screen ${shot.screen_index + 1}`,
        children: <ScreenImage shot={shot} />,
    })), [group]);

    const first = group?.shots?.[0];

    return (
        <Modal
            open={!!group}
            onCancel={onClose}
            footer={null}
            width={{ xs: '95vw', lg: 1000 }}
            centered
            destroyOnHidden
            title={
                first && (
                    <div className="flex flex-wrap items-center gap-2 text-slate-800">
                        <span>Captured {formatClock(first.captured_at)}</span>
                        <span className="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-600">
                            Activity {first.activity_percent}%
                        </span>
                        {first.is_blurred && (
                            <span className="inline-flex items-center gap-1 rounded-full bg-violet-50 px-2 py-0.5 text-xs font-medium text-violet-700">
                                <EyeOff size={12} /> Blurred
                            </span>
                        )}
                    </div>
                )
            }
        >
            {items.length > 1 ? (
                <Tabs activeKey={active} onChange={setActive} items={items} />
            ) : (
                items[0]?.children ?? null
            )}
        </Modal>
    );
}
