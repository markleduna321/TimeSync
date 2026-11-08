import React, { useState } from 'react';
import { Alert, Pagination, Select, Table } from 'antd';
import Button from '@/components/ui/Button';
import { useGetDocumentReleasesQuery, useGetReleaseRecipientsQuery } from './companyDocumentsApi';

function Recipients({ uuid }) {
    const [filters, setFilters] = useState({ page: 1 });
    const { data, isFetching, error, refetch } = useGetReleaseRecipientsQuery({ uuid, ...filters });
    return (
        <div className="space-y-3">
            <Select aria-label="Filter signing completion" allowClear placeholder="All recipients" className="w-full sm:w-48"
                options={[{ value: 'pending', label: 'Pending' }, { value: 'signed', label: 'Signed' }]}
                onChange={(status) => setFilters({ page: 1, status })} />
            {error && <Alert type="error" title={error.data?.message || 'Could not load recipients.'} action={<Button onClick={refetch}>Retry</Button>} />}
            <Table loading={isFetching} pagination={false} rowKey="id"
                dataSource={data?.data || []} columns={[
                    { title: 'Recipient', dataIndex: 'name' }, { title: 'Signing status', dataIndex: 'status' },
                    { title: 'Signed at', dataIndex: 'signed_at', render: (value) => value ? new Date(value).toLocaleString() : 'Pending' },
                ]} scroll={{ x: 500 }} locale={{ emptyText: <div className="space-y-2 py-4">
                    <p>No recipients match this signing filter.</p>
                    <Button variant="secondary" onClick={() => setFilters({ page: 1 })}>Show all recipients</Button>
                </div> }} />
            <Pagination current={filters.page} pageSize={15} total={data?.meta?.total || 0} showSizeChanger={false}
                onChange={(page) => setFilters((current) => ({ ...current, page }))} />
        </div>
    );
}

export default function DocumentReleaseTracking({ uuid }) {
    const [page, setPage] = useState(1);
    const [selected, setSelected] = useState(null);
    const { data, isFetching, error, refetch } = useGetDocumentReleasesQuery({ uuid, page });
    return (
        <section className="space-y-3 rounded-xl border border-slate-200 p-4">
            <h2 className="font-bold">Released versions & signing completion</h2>
            {error && <Alert type="error" title={error.data?.message || 'Could not load releases.'} action={<Button onClick={refetch}>Retry</Button>} />}
            {isFetching && <p role="status" className="text-sm">Loading releases...</p>}
            {data?.data?.length === 0 && <p className="text-sm text-slate-500">No versions released yet. Approve the document, then choose Release to all users.</p>}
            {data?.data?.map((release) => <div key={release.uuid} className="space-y-3 border-b border-slate-100 pb-3">
                <div className="flex flex-col gap-2 sm:flex-row md:justify-between lg:items-center">
                    <p className="text-sm">Version {release.version} · {release.signed_count}/{release.recipients_count} signed · {release.recipients_count - release.signed_count} pending</p>
                    <Button variant="secondary" onClick={() => setSelected(selected === release.uuid ? null : release.uuid)}>View recipients</Button>
                </div>
                {selected === release.uuid && <Recipients key={release.uuid} uuid={release.uuid} />}
            </div>)}
            <Pagination size="small" current={page} pageSize={10} total={data?.meta?.total || 0} showSizeChanger={false} onChange={setPage} />
        </section>
    );
}
