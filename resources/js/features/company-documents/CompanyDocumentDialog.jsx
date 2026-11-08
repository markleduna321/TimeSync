import React, { useEffect, useState } from 'react';
import { Alert, App, Input, Modal } from 'antd';
import Button from '@/components/ui/Button';
import InputError from '@/components/ui/InputError';
import DocumentEditor, { EMPTY_DOCUMENT } from '@/components/ui/DocumentEditor';
import CompanyDocumentPreview from '@/components/ui/CompanyDocumentPreview';
import { DocumentStatus } from '@/components/ui/CompanyDocumentList';
import DocumentAssignments from './DocumentAssignments';
import DocumentWorkflow from './DocumentWorkflow';
import DocumentHistory from './DocumentHistory';
import DocumentReleaseTracking from './DocumentReleaseTracking';
import { useGetCompanyDocumentQuery, useCreateCompanyDocumentMutation, useUpdateCompanyDocumentMutation } from './companyDocumentsApi';

export default function CompanyDocumentDialog({ uuid, onClose, onCreated }) {
    const { notification, modal } = App.useApp();
    const { data, isLoading, isFetching, error, refetch } = useGetCompanyDocumentQuery(uuid, { skip: !uuid });
    const [saved, setSaved] = useState(null);
    const [draft, setDraft] = useState({ title: '', category: 'Company Policy', header: '', content: EMPTY_DOCUMENT });
    const [dirty, setDirty] = useState(false);
    const [errors, setErrors] = useState({});
    const [failure, setFailure] = useState('');
    const [preview, setPreview] = useState(false);
    const [create, createState] = useCreateCompanyDocumentMutation();
    const [update, updateState] = useUpdateCompanyDocumentMutation();
    const saving = createState.isLoading || updateState.isLoading;
    const editable = !uuid || saved?.permissions.manage;
    const conflict = saved && data?.data && data.data.lock_version !== saved.lock_version;

    useEffect(() => {
        if (data?.data && !saved) {
            setSaved(data.data);
            setDraft({ title: data.data.title, category: data.data.category, header: data.data.header || '', content: data.data.content });
        }
    }, [data, saved]);

    useEffect(() => {
        if (!dirty) return;
        const warn = (event) => { event.preventDefault(); event.returnValue = ''; };
        window.addEventListener('beforeunload', warn);
        return () => window.removeEventListener('beforeunload', warn);
    }, [dirty]);

    function close() {
        if (saving) return;
        if (dirty) {
            modal.confirm({
                title: 'Discard unsaved changes?', content: 'Your unsaved document changes will be lost.',
                okText: 'Discard changes', okButtonProps: { danger: true }, cancelText: 'Keep editing', onOk: onClose,
            });
        } else onClose();
    }

    function change(field, value) {
        setDraft((current) => ({ ...current, [field]: value }));
        setDirty(true);
    }

    function updated(document, text) {
        setSaved(document);
        setDraft({ title: document.title, category: document.category, header: document.header || '', content: document.content });
        setDirty(false);
        setFailure('');
        setErrors({});
        notification.success({ title: text, duration: 4, placement: 'topRight' });
    }

    async function save() {
        setErrors({});
        setFailure('');
        try {
            const response = uuid
                ? await update({ uuid, lock_version: saved.lock_version, ...draft }).unwrap()
                : await create(draft).unwrap();
            updated(response.data, 'Document saved.');
            if (!uuid) onCreated(response.data.uuid);
        } catch (failureResponse) {
            setErrors(failureResponse.data?.errors || {});
            setFailure(failureResponse.data?.message || 'Could not save this document.');
        }
    }

    function reload() {
        const load = async () => {
            const response = await refetch();
            if (response.error) {
                setFailure(response.error.data?.message || 'Could not reload the document.');
                return;
            }
            updated(response.data.data, 'Latest document loaded.');
        };
        if (dirty) modal.confirm({
            title: 'Discard changes and reload?', okText: 'Discard and reload',
            okButtonProps: { danger: true }, onOk: load,
        });
        else load();
    }

    return (
        <Modal open title={uuid ? 'Company document' : 'Create company document'} width={1200} onCancel={close}
            closable={!saving} maskClosable={false} footer={<div className="flex flex-wrap justify-end gap-2">
                <Button variant="secondary" onClick={close} disabled={saving}>Close</Button>
                {saved && <Button variant="secondary" onClick={() => setPreview(true)} disabled={saving}>Preview / Print</Button>}
                {editable && <Button loading={saving} disabled={uuid ? !saved || !dirty || conflict : false} onClick={save}>Save draft</Button>}
            </div>}>
            {isLoading && <p role="status" className="py-10 text-center">Loading document...</p>}
            {error && <Alert type="error" showIcon title={error.data?.message || 'Could not load this document.'} action={<Button variant="secondary" onClick={refetch}>Retry</Button>} />}
            {(!uuid || saved) && <div className="space-y-5">
                {saved && <div className="flex flex-wrap items-center gap-3 text-sm"><DocumentStatus status={saved.status} /><span>Version {saved.version}</span><span>Created by {saved.creator?.name}</span></div>}
                {dirty && <Alert type="warning" showIcon title="Unsaved changes" description={saved ? 'Saving creates a new version, returns the document to Draft, and invalidates prior review and approval.' : 'Save your draft before assigning reviewers.'} />}
                {conflict && <Alert type="warning" title="This document has changed since you opened it." description="Reload before saving or performing workflow actions."
                    action={<Button variant="secondary" onClick={reload} loading={isFetching}>Reload</Button>} />}
                {failure && <Alert type="error" showIcon title={failure} />}
                <div className="grid gap-4 sm:grid-cols-1 md:grid-cols-2 lg:grid-cols-3">
                    {[['title', 'Document title', 200], ['category', 'Category', 100], ['header', 'Document header (optional)', 200]].map(([field, label, limit]) => <div key={field}>
                        <label htmlFor={`document-${field}`} className="mb-1 block text-sm font-medium">{label}</label>
                        <Input id={`document-${field}`} value={draft[field]} maxLength={limit} disabled={!editable || saving} onChange={(e) => change(field, e.target.value)} />
                        <InputError message={errors[field]?.[0]} />
                    </div>)}
                </div>
                <DocumentEditor key={`${uuid || 'new'}-${saved?.version || 0}`} content={draft.content}
                    disabled={!editable || saving} onChange={(content) => change('content', content)} />
                <InputError message={errors.content?.[0]} />
                <InputError message={errors.lock_version?.[0]} />
                {saved && <>
                    {saved.permissions.manage && saved.status === 'draft' && <DocumentAssignments key={`assign-${saved.lock_version}`} document={saved} onUpdated={updated} disabled={dirty || saving || conflict} />}
                    {saved.status !== 'draft' && <p className="text-sm text-slate-500">Reviewer: {saved.reviewer?.name || 'Unassigned'} · Approver: {saved.approver?.name || 'Unassigned'}</p>}
                    <DocumentWorkflow document={saved} onUpdated={updated} disabled={dirty || saving || conflict} />
                    <DocumentHistory uuid={saved.uuid} />
                    {saved.permissions.manage && <DocumentReleaseTracking uuid={saved.uuid} />}
                </>}
            </div>}
            {preview && saved && <CompanyDocumentPreview document={saved} onClose={() => setPreview(false)} />}
        </Modal>
    );
}
