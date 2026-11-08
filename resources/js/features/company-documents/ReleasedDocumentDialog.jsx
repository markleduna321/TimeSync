import React, { useState } from 'react';
import { Link } from '@inertiajs/react';
import { Alert, App, Checkbox, Input, Modal } from 'antd';
import Button from '@/components/ui/Button';
import InputError from '@/components/ui/InputError';
import CompanyDocumentPreview from '@/components/ui/CompanyDocumentPreview';
import { useGetMySignatureQuery } from '@/features/profile/profileApi';
import { useGetDocumentReleaseQuery, useSignDocumentReleaseMutation } from './companyDocumentsApi';

export default function ReleasedDocumentDialog({ uuid, onClose }) {
    const { notification } = App.useApp();
    const { data, isFetching, error, refetch } = useGetDocumentReleaseQuery(uuid);
    const signatureQuery = useGetMySignatureQuery();
    const release = data?.data;
    const signature = signatureQuery.data?.data;
    const [sign, { isLoading }] = useSignDocumentReleaseMutation();
    const [preview, setPreview] = useState(false);
    const [confirm, setConfirm] = useState(false);
    const [password, setPassword] = useState('');
    const [consent, setConsent] = useState(false);
    const [signingSignature, setSigningSignature] = useState(null);
    const [errors, setErrors] = useState({});
    const [failure, setFailure] = useState('');
    const [conflict, setConflict] = useState(false);
    const disabled = isLoading || isFetching || signatureQuery.isFetching || !!error || !!signatureQuery.error || conflict;

    async function submit() {
        setErrors({});
        setFailure('');
        try {
            await sign({ uuid, consent, password, signature_uuid: signingSignature.uuid, content_hash: release.content_hash }).unwrap();
            setPassword('');
            setConfirm(false);
            notification.success({ title: 'Document signed.', duration: 4, placement: 'topRight' });
        } catch (response) {
            setPassword('');
            setErrors(response.data?.errors || {});
            setFailure(response.data?.message || (response.status === 429 ? 'Too many attempts. Wait a minute before trying again.' : 'Could not sign this document.'));
            if (response.status === 409) setConflict(true);
        }
    }

    async function reload() {
        const [documentResult, signatureResult] = await Promise.all([refetch(), signatureQuery.refetch()]);
        if (documentResult.error || signatureResult.error) {
            setFailure('Could not refresh the document or signature. Please retry.');
        } else {
            setConflict(false);
            setConfirm(false);
            setConsent(false);
            setPassword('');
            setFailure('');
        }
    }

    return (
        <Modal open title={release?.title || 'Released company document'} width={850} closable={!isLoading}
            mask={{ closable: false }} onCancel={() => { if (!isLoading) onClose(); }}
            footer={<Button variant="secondary" disabled={isLoading} onClick={onClose}>Close</Button>}>
            {isFetching && <p role="status">Loading released document...</p>}
            {error && <Alert type="error" title={error.data?.message || 'Could not load this document.'} action={<Button onClick={refetch}>Retry</Button>} />}
            {release && <div className="space-y-4">
                <p className="text-sm text-slate-500">Released version {release.version} · {release.signing_status === 'signed' ? 'Signed' : release.signing_status === 'pending' ? 'Pending signature' : 'Not assigned to you'}</p>
                <div className="max-h-[45vh] overflow-auto rounded border border-slate-200 bg-white p-4 sm:p-5 md:p-6 lg:p-8
                    [&_p]:my-3 [&_h1]:text-3xl [&_h2]:text-2xl [&_h3]:text-xl [&_ul]:list-disc [&_ol]:list-decimal [&_ul]:pl-6 [&_ol]:pl-6
                    [&_table]:w-full [&_table]:border-collapse [&_td]:border [&_td]:p-2 [&_th]:border [&_th]:p-2 [&_img]:max-w-full">
                    <h2 className="text-xl font-bold">{release.title}</h2>
                    <div dangerouslySetInnerHTML={{ __html: release.html }} />
                </div>
                <Button variant="secondary" disabled={isLoading} onClick={() => setPreview(true)}>{release.signature ? 'Preview signed copy / Print' : 'Preview / Print'}</Button>
                {release.signature ? <div className="space-y-2 rounded border border-green-200 p-4">
                    <h3 className="font-bold">Signed by {release.signature.signer_name}</h3>
                    <img src={release.signature.image} alt="Signature applied to this document" className="max-h-32 max-w-full" />
                    <p className="text-sm text-slate-500">{new Date(release.signature.signed_at).toLocaleString()}</p>
                    <p className="break-all text-xs text-slate-500">Evidence hash: {release.signature.evidence_hash}</p>
                </div> : release.signing_status === 'pending' && <>
                    {signatureQuery.error && <Alert type="error" title="Could not load your saved signature." action={<Button onClick={signatureQuery.refetch}>Retry</Button>} />}
                    {!signature && !signatureQuery.isFetching && !signatureQuery.error && <Alert type="warning" title="Save your e-signature before signing"
                        description={<Link href="/profile" className="text-indigo-700 underline">Open Profile → E-Signature</Link>} />}
                    {signature && <Button disabled={disabled} onClick={() => { setSigningSignature(signature); setConfirm(true); setConsent(false); setPassword(''); setErrors({}); setFailure(''); }}>Sign this document</Button>}
                </>}
            </div>}
            <Modal open={confirm} title="Confirm electronic signing" onCancel={() => { if (!isLoading) { setConfirm(false); setPassword(''); } }}
                closable={!isLoading} mask={{ closable: !isLoading }}
                footer={<div className="flex justify-end gap-2">
                    <Button variant="secondary" disabled={isLoading} onClick={() => { setConfirm(false); setPassword(''); }}>Cancel</Button>
                    <Button loading={isLoading} disabled={disabled || !consent || !password || !signingSignature || release?.signing_status !== 'pending'} onClick={submit}>Apply signature</Button>
                </div>}>
                <div className="space-y-3">
                    <p className="text-sm">You are signing version {release?.version}. Your signature and this exact document version will be preserved.</p>
                    {failure && <Alert type="error" title={failure} />}
                    {conflict && <Button variant="secondary" onClick={reload} loading={isFetching}>Reload document and signature</Button>}
                    {signingSignature && <img src={signingSignature.preview_data_url} alt="Your signature to be applied" className="max-h-24 max-w-full" />}
                    <Checkbox checked={consent} onChange={(event) => setConsent(event.target.checked)} disabled={isLoading}>{release?.consent_text}</Checkbox>
                    <InputError message={errors.consent?.[0]} />
                    <label htmlFor="signing-password" className="block text-sm font-medium">Current password</label>
                    <Input.Password id="signing-password" value={password} onChange={(event) => setPassword(event.target.value)}
                        autoComplete="current-password" disabled={isLoading} />
                    <InputError message={errors.password?.[0]} />
                    <InputError message={errors.signature_uuid?.[0]} />
                    <InputError message={errors.content_hash?.[0]} />
                </div>
            </Modal>
            {preview && release && <CompanyDocumentPreview document={release} onClose={() => setPreview(false)} />}
        </Modal>
    );
}
