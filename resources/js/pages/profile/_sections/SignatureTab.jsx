import React, { useEffect, useRef, useState } from 'react';
import { Alert, App, Modal, Radio, Skeleton } from 'antd';
import { PenLine, Upload } from 'lucide-react';
import Button from '@/components/ui/Button';
import InputError from '@/components/ui/InputError';
import SignaturePad from '@/components/ui/SignaturePad';
import { useGetMySignatureQuery, useSaveMySignatureMutation, useRemoveMySignatureMutation } from '@/features/profile/profileApi';

function SignatureContent() {
    const { notification } = App.useApp();
    const { data, isLoading, isFetching, error, refetch } = useGetMySignatureQuery();
    const signature = data?.data;
    const [save, saveState] = useSaveMySignatureMutation();
    const [remove, removeState] = useRemoveMySignatureMutation();
    const [mode, setMode] = useState('draw');
    const [candidate, setCandidate] = useState(null);
    const [preview, setPreview] = useState('');
    const [preparing, setPreparing] = useState(false);
    const [failure, setFailure] = useState('');
    const [errors, setErrors] = useState({});
    const [confirm, setConfirm] = useState(null);
    const [conflict, setConflict] = useState(false);
    const generation = useRef(0);
    const upload = useRef(null);
    const busy = saveState.isLoading || removeState.isLoading;
    const disabled = busy || preparing || isFetching || !!error || conflict;

    useEffect(() => {
        if (!candidate) {
            setPreview('');
            return;
        }
        const url = URL.createObjectURL(candidate);
        setPreview(url);
        return () => URL.revokeObjectURL(url);
    }, [candidate]);

    useEffect(() => () => { generation.current++; }, []);

    async function choose(file) {
        const request = ++generation.current;
        setErrors({});
        setFailure('');
        setCandidate(null);
        setPreparing(false);
        if (!['image/png', 'image/jpeg'].includes(file.type) || file.size > 512 * 1024) {
            setErrors({ signature: ['Choose a PNG/JPEG image up to 512 KB.'] });
            return;
        }
        setPreparing(true);
        const url = URL.createObjectURL(file);
        try {
            const dimensions = await new Promise((resolve, reject) => {
                const image = new Image();
                image.onload = () => resolve({ width: image.naturalWidth, height: image.naturalHeight });
                image.onerror = () => reject(new Error('This image could not be decoded.'));
                image.src = url;
            });
            if (dimensions.width < 20 || dimensions.height < 10 || dimensions.width > 2000 || dimensions.height > 2000) {
                throw new Error('Use an image between 20 x 10 and 2000 x 2000 pixels.');
            }
            if (request === generation.current) setCandidate(file);
        } catch (imageError) {
            if (request === generation.current) setErrors({ signature: [imageError.message] });
        } finally {
            URL.revokeObjectURL(url);
            if (request === generation.current) setPreparing(false);
        }
    }

    async function apply(action) {
        setErrors({});
        setFailure('');
        try {
            if (action === 'remove') {
                await remove(signature.uuid).unwrap();
                notification.success({ title: 'Saved signature removed.', duration: 4, placement: 'topRight' });
            } else {
                const body = new FormData();
                body.append('signature', candidate);
                body.append('expected_signature', signature?.uuid || '');
                await save(body).unwrap();
                setCandidate(null);
                notification.success({ title: 'Signature saved.', duration: 4, placement: 'topRight' });
            }
            setConfirm(null);
        } catch (response) {
            setConfirm(null);
            setErrors(response.data?.errors || {});
            setFailure(response.data?.message || 'Could not update your signature. Please try again.');
            if (response.status === 409) setConflict(true);
        }
    }

    async function reload() {
        const result = await refetch();
        if (result.error) {
            setFailure(result.error.data?.message || 'Could not reload your saved signature.');
        } else {
            setConflict(false);
            setFailure('');
        }
    }

    if (isLoading) return <Skeleton active paragraph={{ rows: 5 }} />;

    return (
        <section className="space-y-5">
            <div>
                <h2 className="flex items-center gap-2 text-lg font-bold text-slate-900"><PenLine size={20} />E-Signature</h2>
                <p className="mt-1 text-sm text-slate-500">Save your own signature for future company-document signing. It is private and is never applied automatically.</p>
            </div>
            <Alert type="info" showIcon title="Saving a signature does not sign a document."
                description="Document signing will require explicit consent and your current password in the release/signing phase. This is an image-based e-signature, not a certificate-backed digital signature." />
            {error && <Alert type="error" showIcon title={error.data?.message || 'Could not load your signature.'}
                action={<Button variant="secondary" onClick={reload} loading={isFetching}>Retry</Button>} />}
            {failure && <Alert type="error" showIcon title={failure} />}
            {conflict && <Alert type="warning" showIcon title="Your saved signature changed in another session."
                action={<Button variant="secondary" onClick={reload} loading={isFetching}>Reload signature</Button>} />}
            {!error && (signature ? <div className="space-y-3 rounded-xl border border-slate-200 p-4">
                <h3 className="font-bold">Saved signature</h3>
                <img src={signature.preview_data_url} alt="Your saved e-signature" className="max-h-40 max-w-full rounded bg-white" />
                <p className="text-sm text-slate-500">Version {signature.version} · Saved {new Date(signature.created_at).toLocaleString()}</p>
                <Button variant="danger" disabled={disabled} onClick={() => setConfirm('remove')}>Remove saved signature</Button>
            </div> : <div className="space-y-2 rounded-xl border border-dashed border-slate-300 p-4">
                <PenLine size={24} className="text-slate-400" />
                <h3 className="font-bold">No signature saved</h3>
                <p className="text-sm text-slate-500">Draw below or upload a clean image of your signature.</p>
                <Button variant="secondary" onClick={() => setMode('upload')} disabled={disabled}>Choose upload</Button>
            </div>)}
            <div className="space-y-4">
                <h3 className="font-bold">{signature ? 'Prepare a replacement' : 'Create your signature'}</h3>
                <Radio.Group aria-label="Signature input method" value={mode} onChange={(event) => setMode(event.target.value)} disabled={busy || preparing}>
                    <Radio.Button value="draw">Draw signature</Radio.Button>
                    <Radio.Button value="upload">Upload image</Radio.Button>
                </Radio.Group>
                {mode === 'draw' ? <SignaturePad onReady={choose} disabled={disabled}
                    onError={(text) => setErrors({ signature: [text] })} /> : <div className="space-y-2">
                    <label htmlFor="signature-upload" className="flex items-center gap-2 text-sm font-medium"><Upload size={16} />Signature image</label>
                    <input ref={upload} id="signature-upload" type="file" accept="image/png,image/jpeg"
                        disabled={disabled} className="block w-full rounded border border-slate-300 p-2 text-sm focus:ring-2 focus:ring-indigo-500"
                        onChange={(event) => { const file = event.target.files?.[0]; event.target.value = ''; if (file) choose(file); }} />
                    <p className="text-sm text-slate-500">PNG/JPEG, up to 512 KB. Dimensions: 20 x 10 to 2000 x 2000 pixels. Only upload your own signature.</p>
                </div>}
                {preparing && <p role="status" className="text-sm">Preparing signature preview...</p>}
                <InputError message={errors.signature?.[0]} />
                <InputError message={errors.expected_signature?.[0]} />
                {preview && <div className="space-y-3 rounded-xl border border-indigo-200 p-4">
                    <h3 className="font-bold">Unsaved signature preview</h3>
                    <img src={preview} alt="Signature ready to save" className="max-h-40 max-w-full rounded bg-white" />
                    <p className="text-sm text-slate-500">Check the image before explicitly saving it.</p>
                    <div className="flex flex-col gap-2 sm:flex-row md:gap-3 lg:gap-4">
                        <Button loading={saveState.isLoading} disabled={disabled} onClick={() => signature ? setConfirm('replace') : apply('save')}>
                            {signature ? 'Replace saved signature' : 'Save signature'}
                        </Button>
                        <Button variant="secondary" disabled={busy} onClick={() => setCandidate(null)}>Discard preview</Button>
                    </div>
                </div>}
            </div>
            {isFetching && <p role="status" className="text-sm text-slate-500">Refreshing saved signature...</p>}
            <Modal open={!!confirm} title={confirm === 'remove' ? 'Remove saved signature?' : 'Replace saved signature?'}
                onCancel={() => { if (!busy) setConfirm(null); }} closable={!busy} mask={{ closable: !busy }}
                footer={<div className="flex justify-end gap-2">
                    <Button variant="secondary" disabled={busy} onClick={() => setConfirm(null)}>Cancel</Button>
                    <Button variant="danger" loading={busy} onClick={() => apply(confirm)}>{confirm === 'remove' ? 'Remove signature' : 'Replace signature'}</Button>
                </div>}>
                <p>The current signature will no longer be available for new signing. Historical versions are retained for signature evidence; previously signed documents will not be changed.</p>
            </Modal>
        </section>
    );
}

export default function SignatureTab() {
    return <App notification={{ placement: 'topRight' }}><SignatureContent /></App>;
}
