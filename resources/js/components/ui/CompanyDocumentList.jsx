import React from 'react';
import { Link } from '@inertiajs/react';
import { Alert, Input, Pagination, Select, Table, Tag } from 'antd';
import { FileText, Plus } from 'lucide-react';
import Button from './Button';

export const DOCUMENT_STATUSES = {
    draft: ['Draft', 'default'], in_review: ['In Review', 'processing'],
    reviewed: ['Reviewed', 'cyan'], pending_approval: ['Pending Approval', 'warning'],
    approved: ['Approved', 'success'],
    released: ['Released', 'blue'],
};

export function DocumentStatus({ status }) {
    const [label, color] = DOCUMENT_STATUSES[status] || [status, 'default'];
    return <Tag color={color}>{label}</Tag>;
}

export default function CompanyDocumentList({ tasks, result, filters, onFilter, onOpen, onCreate }) {
    const { data, isFetching, isError, error, refetch } = result;
    const documents = data?.data || [];
    const columns = [
        { title: 'Document', key: 'title', render: (_, row) => <button className="text-left font-medium text-indigo-700 underline focus:ring-2 focus:ring-indigo-500" onClick={() => onOpen(row.uuid)}>{row.title}</button> },
        { title: 'Category', dataIndex: 'category', key: 'category' },
        { title: 'Status', dataIndex: 'status', key: 'status', render: (status) => <DocumentStatus status={status} /> },
        { title: 'Version', dataIndex: 'version', key: 'version' },
        { title: 'Reviewer', key: 'reviewer', render: (_, row) => row.reviewer?.name || 'Unassigned' },
        { title: 'Approver', key: 'approver', render: (_, row) => row.approver?.name || 'Unassigned' },
        { title: 'Updated', dataIndex: 'updated_at', key: 'updated_at', render: (date) => new Date(date).toLocaleString() },
    ];

    return (
        <section className="space-y-5">
            <nav aria-label="Breadcrumb" className="text-sm text-slate-500">
                <Link href="/dashboard" className="hover:underline">Dashboard</Link> / {tasks ? 'Document Tasks' : 'Administration / Company Documents'}
            </nav>
            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h1 className="text-2xl font-bold text-slate-900">{tasks ? 'Document Tasks' : 'Company Policies & Documents'}</h1>
                    <p className="mt-1 text-sm text-slate-500">{tasks ? 'Review or approve documents assigned to you.' : 'Create professional documents and manage their review and approval.'}</p>
                </div>
                {!tasks && <Button onClick={onCreate}><span className="flex items-center gap-2"><Plus size={16} />Create document</span></Button>}
            </div>
            {!tasks && <Alert type="info" showIcon title="Release approved versions to all registered users for signing. Editing creates a new draft; earlier releases and signatures remain unchanged." />}
            <div className="grid gap-3 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4">
                <Input.Search aria-label="Search document titles" placeholder="Search document titles" allowClear
                    onSearch={(search) => onFilter({ search, page: 1 })} />
                <Select aria-label="Filter document status" value={filters.status || undefined} allowClear placeholder="All statuses"
                    options={Object.entries(DOCUMENT_STATUSES).filter(([key]) => !tasks || ['in_review', 'pending_approval'].includes(key)).map(([value, [label]]) => ({ value, label }))}
                    onChange={(status) => onFilter({ status, page: 1 })} />
            </div>
            {isError && <Alert type="error" showIcon title={error?.data?.message || 'Could not load documents.'}
                action={<Button variant="secondary" onClick={refetch}>Retry</Button>} />}
            <div className="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <Table rowKey="uuid" columns={columns} dataSource={isError ? [] : documents} loading={isFetching} pagination={false} scroll={{ x: 1000 }}
                    locale={{ emptyText: <div className="space-y-2 py-8">
                        <FileText size={28} className="mx-auto text-slate-400" />
                        <h2 className="font-bold">{tasks ? 'No pending tasks' : 'No documents found'}</h2>
                        <p className="text-sm text-slate-500">{tasks ? 'Assigned reviews and approvals will appear here.' : 'Create a company policy or adjust your filters.'}</p>
                        {tasks ? <Link href="/dashboard" className="text-indigo-700 underline">Go to dashboard</Link> : <Button onClick={onCreate}>Create document</Button>}
                    </div> }} />
            </div>
            <Pagination current={filters.page} pageSize={15} total={data?.meta?.total || 0}
                showSizeChanger={false} onChange={(page) => onFilter({ page })} />
        </section>
    );
}
