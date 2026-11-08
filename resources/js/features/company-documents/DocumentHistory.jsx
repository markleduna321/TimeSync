import React, { useState } from 'react';
import { Alert, Pagination } from 'antd';
import Button from '@/components/ui/Button';
import { useGetDocumentEventsQuery } from './companyDocumentsApi';

export default function DocumentHistory({ uuid }) {
    const [page, setPage] = useState(1);
    const { data, isFetching, isError, refetch } = useGetDocumentEventsQuery({ uuid, page });
    return (
        <section className="space-y-3 rounded-xl border border-slate-200 p-4">
            <h2 className="font-bold">Version & workflow history</h2>
            {isFetching && <p role="status" className="text-sm">Loading history...</p>}
            {isError ? <Alert type="error" title="Could not load document history." action={<Button variant="secondary" onClick={refetch}>Retry</Button>} /> :
                <ol className="space-y-3">
                    {data?.data?.map((event) => <li key={event.id} className="border-l-2 border-indigo-200 pl-3 text-sm">
                        <p className="font-medium">{event.action.replaceAll('_', ' ')} · Version {event.version} · {event.actor}</p>
                        <p className="text-slate-500">{new Date(event.created_at).toLocaleString()} · {event.from_status?.replaceAll('_', ' ') || 'New'} → {event.to_status.replaceAll('_', ' ')}</p>
                        {event.details?.reviewer_name && <p>Reviewer: {event.details.reviewer_name} · Approver: {event.details.approver_name}</p>}
                        {event.comment && <p className="mt-1 whitespace-pre-wrap">{event.comment}</p>}
                    </li>)}
                </ol>}
            <Pagination size="small" current={page} pageSize={10} total={data?.meta?.total || 0} showSizeChanger={false} onChange={setPage} />
        </section>
    );
}
