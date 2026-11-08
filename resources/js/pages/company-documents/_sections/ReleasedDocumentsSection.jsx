import React, { useEffect, useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
import { Alert, App, Pagination, Select, Table, Tag } from 'antd';
import { FileSignature } from 'lucide-react';
import Button from '@/components/ui/Button';
import ReleasedDocumentDialog from '@/features/company-documents/ReleasedDocumentDialog';

export default function ReleasedDocumentsSection({ result, filters, onFilter }) {
    const { url } = usePage();
    const [selected, setSelected] = useState(null);
    useEffect(() => {
        const release = new URLSearchParams(url.split('?')[1] || '').get('release');
        if (release && /^[0-9a-f-]{36}$/i.test(release)) setSelected(release);
    }, [url]);
    const { data, isFetching, error, refetch } = result;
    return (
        <App notification={{ placement: 'topRight' }}>
            <section className="space-y-5">
                <h1 className="text-2xl font-bold">Company Documents</h1>
                <p className="text-sm text-slate-500">Read and sign released company policies. Each version requires your explicit consent.</p>
                <Select aria-label="Filter my signing status" placeholder="All signing statuses" allowClear className="w-full sm:w-64"
                    options={[{ value: 'pending', label: 'Pending signature' }, { value: 'signed', label: 'Signed' }]}
                    onChange={(status) => onFilter({ status, page: 1 })} />
                {error && <Alert type="error" title={error.data?.message || 'Could not load your documents.'} action={<Button onClick={refetch}>Retry</Button>} />}
                <Table loading={isFetching} pagination={false} rowKey="uuid" dataSource={data?.data || []} scroll={{ x: 650 }}
                    columns={[
                        { title: 'Document', dataIndex: 'title', render: (title, row) => <button className="text-indigo-700 underline focus:ring-2 focus:ring-indigo-500" onClick={() => setSelected(row.uuid)}>{title}</button> },
                        { title: 'Version', dataIndex: 'version' },
                        { title: 'Released', dataIndex: 'released_at', render: (value) => new Date(value).toLocaleDateString() },
                        { title: 'My signature', dataIndex: 'signing_status', render: (value) => <Tag color={value === 'signed' ? 'success' : 'warning'}>{value === 'signed' ? 'Signed' : 'Pending'}</Tag> },
                    ]} locale={{ emptyText: <div className="space-y-2 py-8">
                        <FileSignature className="mx-auto text-slate-400" size={28} />
                        <h2 className="font-bold">No documents found</h2>
                        <p className="text-sm text-slate-500">Released versions assigned to you will appear here. Try another filter.</p>
                        <Link href="/profile" className="text-indigo-700 underline">Prepare your profile e-signature</Link>
                    </div> }} />
                <Pagination current={filters.page} pageSize={15} total={data?.meta?.total || 0} showSizeChanger={false} onChange={(page) => onFilter({ page })} />
                {selected && <ReleasedDocumentDialog key={selected} uuid={selected} onClose={() => setSelected(null)} />}
            </section>
        </App>
    );
}
