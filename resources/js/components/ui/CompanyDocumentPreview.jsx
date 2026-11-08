import React, { useRef } from 'react';
import { Modal } from 'antd';
import Button from './Button';

function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[char]));
}

export default function CompanyDocumentPreview({ document, onClose }) {
    const frame = useRef(null);
    const html = `<!doctype html><html><head><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src 'none'; img-src data:; style-src 'unsafe-inline'"><title>${escapeHtml(document.title)}</title>
        <style>@page{size:A4;margin:20mm}body{font:12pt Arial;color:#111;margin:24px;line-height:1.5}h1{font-size:24pt}h2{font-size:20pt}h3{font-size:16pt}table{border-collapse:collapse;width:100%}td,th{border:1px solid #999;padding:8px}th{background:#eee}img{max-width:100%;height:auto}pre{white-space:pre-wrap}blockquote{border-left:3px solid #999;padding-left:16px}header{color:#555;border-bottom:1px solid #ccc;padding-bottom:8px}footer{color:#555;margin-top:24px;font-size:10pt}@media print{body{margin:0}tr,img{break-inside:avoid}}</style>
        </head><body><header>${escapeHtml(document.header || document.category)}</header><h1>${escapeHtml(document.title)}</h1>
        ${document.html}${document.signature ? `<section><h2>Electronic signature</h2><img src="${escapeHtml(document.signature.image)}" alt="Electronic signature" style="max-height:120px"><p>${escapeHtml(document.signature.signer_name)} | ${escapeHtml(document.signature.signed_at)}</p><p>${escapeHtml(document.signature.consent)}</p><p>Document hash: ${escapeHtml(document.content_hash)}</p><p>Evidence hash: ${escapeHtml(document.signature.evidence_hash)}</p></section>` : ''}
        <footer>Version ${document.version} | ${escapeHtml(document.status.replaceAll('_', ' '))} | ${document.status === 'released' ? 'Released '+escapeHtml(document.released_at || '') : 'Not released'}</footer></body></html>`;

    return (
        <Modal open title="Saved document preview" width={900} onCancel={onClose}
            footer={<Button onClick={() => frame.current?.contentWindow?.print()}>Print / Save as PDF</Button>}>
            <p className="mb-3 text-sm text-slate-500">Prints the saved version only. Select “Save as PDF” in your browser print dialog.</p>
            <iframe ref={frame} title="Company document print preview" sandbox="allow-same-origin allow-modals"
                srcDoc={html} className="h-[65vh] w-full rounded border border-slate-200" />
        </Modal>
    );
}
