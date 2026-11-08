import React, { useState } from 'react';
import { Alert, Input, Modal } from 'antd';
import Button from '@/components/ui/Button';
import InputError from '@/components/ui/InputError';
import { useTransitionCompanyDocumentMutation, useReleaseCompanyDocumentMutation } from './companyDocumentsApi';
import { AssigneePicker } from './DocumentAssignments';

export default function DocumentWorkflow({ document, disabled, onUpdated }) {
    const [action, setAction] = useState(null);
    const [comment, setComment] = useState('');
    const [errors, setErrors] = useState({});
    const [failure, setFailure] = useState('');
    const [recipients, setRecipients] = useState([]);
    const [transition, transitionState] = useTransitionCompanyDocumentMutation();
    const [release, releaseState] = useReleaseCompanyDocumentMutation();
    const isLoading = transitionState.isLoading || releaseState.isLoading;
    const choices = [];
    const permissions = document.permissions;
    if (permissions.manage && document.status === 'draft') choices.push(['submit_review', 'Submit for review']);
    if (permissions.review && document.status === 'in_review') choices.push(['review', 'Mark reviewed'], ['request_changes', 'Request changes']);
    if (permissions.manage && document.status === 'reviewed') choices.push(['submit_approval', 'Submit for approval'], ['request_changes', 'Return to draft']);
    if (permissions.approve && document.status === 'pending_approval') choices.push(['approve', 'Approve'], ['request_changes', 'Request changes']);
    if (permissions.approve && document.status === 'approved') choices.push(['request_changes', 'Return to draft']);
    if (permissions.manage && document.status === 'approved') choices.push(['release', 'Release to all users'], ['release_selected', 'Release to selected users']);
    const isRelease = action?.[0] === 'release' || action?.[0] === 'release_selected';
    const isSelectedRelease = action?.[0] === 'release_selected';

    async function confirm() {
        setErrors({});
        setFailure('');
        try {
            if (isRelease) {
                const response = await release({
                    uuid: document.uuid, lock_version: document.lock_version, confirm_release: true,
                    audience: isSelectedRelease ? 'selected' : 'all',
                    ...(isSelectedRelease ? { recipient_ids: recipients.map((user) => user.id) } : {}),
                }).unwrap();
                setAction(null);
                onUpdated({ ...document, status: 'released', lock_version: document.lock_version + 1 },
                    `Document released to ${response.data.recipients_count} users. In-app notifications sent; email invitations queued.`);
                return;
            }
            const response = await transition({ uuid: document.uuid, lock_version: document.lock_version, action: action[0], comment }).unwrap();
            setAction(null);
            onUpdated(response.data, 'Document status updated.');
        } catch (error) {
            setErrors(error.data?.errors || {});
            setFailure(error.data?.message || 'Could not change document status.');
        }
    }

    return (
        <section className="space-y-3 rounded-xl border border-slate-200 p-4">
            <h2 className="font-bold">Workflow actions</h2>
            {choices.length ? <div className="flex flex-wrap gap-2">
                {choices.map((choice) => <Button key={choice[0]} variant={choice[0] === 'request_changes' ? 'danger' : 'primary'}
                    disabled={disabled || isLoading} onClick={() => { setAction(choice); setComment(''); setRecipients([]); setErrors({}); setFailure(''); }}>{choice[1]}</Button>)}
            </div> : <p className="text-sm text-slate-500">There are no workflow actions available to you at this stage.</p>}
            {document.status === 'approved' && <p className="text-sm text-slate-500">Approved, but not released. Release this saved version to request employee signatures.</p>}
            {document.status === 'released' && <p className="text-sm text-slate-500">This version has been released. Edit and save to start a new draft; earlier released copies remain unchanged.</p>}
            <Modal open={!!action} title={action?.[1]} onCancel={() => { if (!isLoading) setAction(null); }}
                closable={!isLoading} mask={{ closable: !isLoading }}
                footer={<div className="flex justify-end gap-2">
                    <Button variant="secondary" disabled={isLoading} onClick={() => setAction(null)}>Cancel</Button>
                    <Button variant={action?.[0] === 'request_changes' ? 'danger' : 'primary'} loading={isLoading}
                        disabled={disabled || (isSelectedRelease && !recipients.length)} onClick={confirm}>{isRelease ? 'Confirm release' : 'Confirm'}</Button>
                </div>}>
                <p className="mb-3 text-sm">This action applies to saved version {document.version}. {action?.[0] === 'request_changes' && 'The document will return to Draft and require review and approval again.'}</p>
                {isRelease && <Alert className="mb-3" type="warning" showIcon
                    title={isSelectedRelease ? `Release to ${recipients.length} selected users only` : 'Release to all users registered now'}
                    description="This creates an immutable released copy. Only the chosen audience receives in-app notifications and queued HTML email invitations to sign. Recipients cannot be changed after release; future users are not added retroactively." />}
                {isSelectedRelease && <div className="mb-4">
                    <AssigneePicker label="Recipients" multiple value={recipients.map((user) => user.id)} selected={recipients}
                        onChange={(ids, options) => setRecipients(options.map((option) => ({ id: option.value, name: option.label })))}
                        disabled={isLoading || disabled} />
                </div>}
                {failure && <Alert className="mb-3" type="error" showIcon title={failure} />}
                {!isRelease && <>
                    <label htmlFor="document-workflow-comment" className="text-sm font-medium">Comment {action?.[0] === 'request_changes' ? '(required)' : '(optional)'}</label>
                    <Input.TextArea id="document-workflow-comment" value={comment} onChange={(e) => setComment(e.target.value)}
                        maxLength={2000} rows={3} disabled={isLoading} />
                </>}
                <InputError message={errors.comment?.[0]} />
                <InputError message={errors.action?.[0]} />
                <InputError message={errors.content?.[0]} />
                <InputError message={errors.approver_id?.[0]} />
                <InputError message={errors.confirm_release?.[0]} />
                <InputError message={errors.audience?.[0]} />
                {Object.entries(errors).filter(([key]) => key === 'recipient_ids' || key.startsWith('recipient_ids.'))
                    .map(([key, messages]) => <InputError key={key} message={messages[0]} />)}
            </Modal>
        </section>
    );
}
