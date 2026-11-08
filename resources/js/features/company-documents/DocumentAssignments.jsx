import React, { useState } from 'react';
import { Alert, Input, Pagination, Select } from 'antd';
import Button from '@/components/ui/Button';
import InputError from '@/components/ui/InputError';
import { useGetDocumentAssigneesQuery, useAssignCompanyDocumentMutation } from './companyDocumentsApi';

export function AssigneePicker({ label, approvalOnly, value, selected, onChange, error, disabled, multiple = false }) {
    const [search, setSearch] = useState('');
    const [searchText, setSearchText] = useState('');
    const [page, setPage] = useState(1);
    const { data, isFetching, isError, refetch } = useGetDocumentAssigneesQuery({ search, page, approval_only: approvalOnly ? 1 : 0 });
    const options = (data?.data || []).map((user) => ({ value: user.id, label: user.name }));
    for (const user of (Array.isArray(selected) ? selected : selected ? [selected] : [])) {
        if (!options.some((option) => option.value === user.id)) {
            options.unshift({ value: user.id, label: user.name });
        }
    }
    return (
        <div className="space-y-2">
            <label className="block text-sm font-medium">{label}</label>
            <Input.Search aria-label={`Search ${label.toLowerCase()}`} placeholder="Search by first or last name"
                value={searchText} onChange={(event) => setSearchText(event.target.value)}
                onSearch={(text) => { setSearchText(text); setSearch(text); setPage(1); }} disabled={disabled} allowClear />
            <Select className="w-full" aria-label={label} placeholder={`Select ${label.toLowerCase()}`} value={value}
                mode={multiple ? 'multiple' : undefined} allowClear={multiple} showSearch={false}
                options={isError ? [] : options} onChange={onChange} loading={isFetching} disabled={disabled || isFetching || isError} />
            <Pagination size="small" current={page} pageSize={20} total={data?.meta?.total || 0}
                showSizeChanger={false} onChange={setPage} disabled={disabled} />
            {isError && <Alert type="error" title="Could not load eligible users." action={<Button variant="secondary" onClick={refetch}>Retry</Button>} />}
            {multiple && !isError && !isFetching && data?.data?.length === 0 && <Alert type="info" title="No matching users"
                description="Try another name or clear the search." action={<Button variant="secondary" onClick={() => { setSearchText(''); setSearch(''); setPage(1); }}>Reset search</Button>} />}
            <InputError message={error} />
        </div>
    );
}

export default function DocumentAssignments({ document, onUpdated, disabled }) {
    const [reviewer, setReviewer] = useState(document.reviewer?.id);
    const [approver, setApprover] = useState(document.approver?.id);
    const [errors, setErrors] = useState({});
    const [failure, setFailure] = useState('');
    const [assign, { isLoading }] = useAssignCompanyDocumentMutation();
    async function save() {
        setErrors({});
        setFailure('');
        try {
            const result = await assign({ uuid: document.uuid, lock_version: document.lock_version, reviewer_id: reviewer, approver_id: approver }).unwrap();
            onUpdated(result.data, 'Assignments saved.');
        } catch (error) {
            setErrors(error.data?.errors || {});
            setFailure(error.data?.message || 'Could not save assignments.');
        }
    }
    return (
        <section className="space-y-4 rounded-xl border border-slate-200 p-4">
            <h2 className="font-bold">Review & approval assignments</h2>
            <p className="text-sm text-slate-500">Any user may review. Approvers must be managers, admins, or superadmins. Assignments can only change in Draft.</p>
            {failure && <Alert type="error" showIcon title={failure} />}
            <div className="grid gap-4 sm:grid-cols-1 md:grid-cols-2 lg:grid-cols-2">
                <AssigneePicker label="Reviewer" value={reviewer} selected={document.reviewer} onChange={setReviewer}
                    error={errors.reviewer_id?.[0]} disabled={disabled || isLoading} />
                <AssigneePicker label="Approver" approvalOnly value={approver} selected={document.approver} onChange={setApprover}
                    error={errors.approver_id?.[0]} disabled={disabled || isLoading} />
            </div>
            <Button onClick={save} loading={isLoading} disabled={disabled}>Save assignments</Button>
        </section>
    );
}
