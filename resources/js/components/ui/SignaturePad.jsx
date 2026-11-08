import React, { useRef, useState } from 'react';
import Button from './Button';

export default function SignaturePad({ onReady, onError, disabled }) {
    const canvas = useRef(null);
    const pointer = useRef(null);
    const [hasInk, setHasInk] = useState(false);
    const [preparing, setPreparing] = useState(false);

    function point(event) {
        const bounds = canvas.current.getBoundingClientRect();
        return {
            x: (event.clientX - bounds.left) * canvas.current.width / bounds.width,
            y: (event.clientY - bounds.top) * canvas.current.height / bounds.height,
        };
    }

    function start(event) {
        if (disabled || preparing || !event.isPrimary || event.button !== 0) return;
        const context = canvas.current.getContext('2d');
        if (!context) {
            onError('Drawing is unavailable in this browser. Please upload a signature instead.');
            return;
        }
        pointer.current = event.pointerId;
        canvas.current.setPointerCapture(event.pointerId);
        const position = point(event);
        context.strokeStyle = '#111827';
        context.fillStyle = '#111827';
        context.lineWidth = 3;
        context.lineCap = 'round';
        context.lineJoin = 'round';
        context.beginPath();
        context.arc(position.x, position.y, 1.5, 0, Math.PI * 2);
        context.fill();
        context.beginPath();
        context.moveTo(position.x, position.y);
        setHasInk(true);
    }

    function move(event) {
        if (pointer.current !== event.pointerId || disabled || preparing) return;
        const position = point(event);
        const context = canvas.current.getContext('2d');
        context.lineTo(position.x, position.y);
        context.stroke();
    }

    function stop(event) {
        if (pointer.current !== event.pointerId) return;
        pointer.current = null;
        if (canvas.current.hasPointerCapture(event.pointerId)) canvas.current.releasePointerCapture(event.pointerId);
    }

    function clear() {
        canvas.current.getContext('2d')?.clearRect(0, 0, 1000, 300);
        setHasInk(false);
    }

    function prepare() {
        setPreparing(true);
        canvas.current.toBlob((blob) => {
            setPreparing(false);
            if (!blob) {
                onError('Could not prepare the drawing. Please try again or upload an image.');
                return;
            }
            onReady(new File([blob], 'signature.png', { type: 'image/png' }));
        }, 'image/png');
    }

    return (
        <div className="space-y-3">
            <p id="signature-drawing-help" className="text-sm text-slate-500">Draw with a mouse, pen, or touch. For a keyboard-accessible alternative, choose Upload image.</p>
            <canvas ref={canvas} width={1000} height={300} role="img" aria-label="Signature drawing area"
                aria-describedby="signature-drawing-help" className="w-full touch-none rounded-lg border border-slate-300 bg-white"
                onPointerDown={start} onPointerMove={move} onPointerUp={stop} onPointerCancel={stop}
                onLostPointerCapture={() => { pointer.current = null; }} />
            <div className="flex flex-wrap gap-2">
                <Button variant="secondary" disabled={disabled || preparing || !hasInk} onClick={clear}>Clear drawing</Button>
                <Button disabled={disabled || !hasInk} loading={preparing} onClick={prepare}>Use drawing</Button>
            </div>
        </div>
    );
}
