import React, { useRef, useState } from 'react';
import { EditorContent, useEditor } from '@tiptap/react';
import { Extension } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import Underline from '@tiptap/extension-underline';
import TextStyle from '@tiptap/extension-text-style';
import FontFamily from '@tiptap/extension-font-family';
import Color from '@tiptap/extension-color';
import Highlight from '@tiptap/extension-highlight';
import TextAlign from '@tiptap/extension-text-align';
import Table from '@tiptap/extension-table';
import TableRow from '@tiptap/extension-table-row';
import TableHeader from '@tiptap/extension-table-header';
import TableCell from '@tiptap/extension-table-cell';
import Image from '@tiptap/extension-image';
import { Bold, Italic, Underline as UnderlineIcon, Strikethrough, Undo2, Redo2, List, ListOrdered, AlignLeft, AlignCenter, AlignRight, AlignJustify, ImagePlus, Table2, Highlighter } from 'lucide-react';
import InputError from './InputError';

const FontSize = Extension.create({
    name: 'fontSize',
    addGlobalAttributes() {
        return [{
            types: ['textStyle'],
            attributes: {
                fontSize: {
                    default: null,
                    parseHTML: (element) => element.style.fontSize,
                    renderHTML: (attrs) => attrs.fontSize ? { style: `font-size: ${attrs.fontSize}` } : {},
                },
            },
        }];
    },
});

export const EMPTY_DOCUMENT = { type: 'doc', content: [{ type: 'paragraph' }] };

function Tool({ label, icon: Icon, active = false, disabled = false, onClick }) {
    return (
        <button type="button" title={label} aria-label={label} aria-pressed={active}
            disabled={disabled} onClick={onClick}
            className={`rounded p-2 focus:outline-none focus:ring-2 focus:ring-indigo-500 disabled:opacity-40 ${active ? 'bg-indigo-100 text-indigo-700' : 'text-slate-700 hover:bg-slate-100'}`}>
            <Icon size={17} />
        </button>
    );
}

export default function DocumentEditor({ content, onChange, disabled = false }) {
    const imageInput = useRef(null);
    const [imageError, setImageError] = useState('');
    const [readingImage, setReadingImage] = useState(false);
    const editor = useEditor({
        extensions: [
            StarterKit, Underline, TextStyle, FontSize, FontFamily, Color,
            Highlight.configure({ multicolor: true }),
            TextAlign.configure({ types: ['heading', 'paragraph'] }),
            Table.configure({ resizable: false }), TableRow, TableHeader, TableCell,
            Image.configure({ allowBase64: true }),
        ],
        content,
        editable: !disabled,
        onUpdate: ({ editor: updated }) => onChange(updated.getJSON()),
        editorProps: {
            attributes: {
                role: 'textbox', 'aria-label': 'Document body', 'aria-multiline': 'true',
                class: 'min-h-[50vh] bg-white p-6 sm:p-10 md:p-12 lg:p-16 outline-none text-slate-900 leading-relaxed [&_p]:my-3 [&_h1]:text-3xl [&_h2]:text-2xl [&_h3]:text-xl [&_h4]:text-lg [&_h5]:font-bold [&_h6]:font-bold [&_h1]:font-bold [&_h2]:font-bold [&_h3]:font-bold [&_ul]:list-disc [&_ol]:list-decimal [&_ul]:pl-6 [&_ol]:pl-6 [&_blockquote]:border-l-4 [&_blockquote]:pl-4 [&_pre]:whitespace-pre-wrap [&_pre]:bg-slate-100 [&_pre]:p-3 [&_table]:w-full [&_table]:border-collapse [&_td]:border [&_td]:border-slate-300 [&_td]:p-2 [&_th]:border [&_th]:border-slate-300 [&_th]:bg-slate-100 [&_th]:p-2 [&_img]:max-w-full [&_.selectedCell]:bg-indigo-100',
            },
        },
    });

    React.useEffect(() => {
        editor?.setEditable(!disabled, false);
    }, [editor, disabled]);

    async function addImage(event) {
        const file = event.target.files?.[0];
        event.target.value = '';
        if (!file) return;
        setImageError('');
        if (!['image/png', 'image/jpeg'].includes(file.type) || file.size > 500 * 1024) {
            setImageError('Choose a PNG/JPEG image up to 500 KB.');
            return;
        }
        setReadingImage(true);
        try {
            const src = await new Promise((resolve, reject) => {
                const reader = new FileReader();
                reader.onload = () => typeof reader.result === 'string' ? resolve(reader.result) : reject(new Error('Could not read this image.'));
                reader.onerror = () => reject(new Error('Could not read this image.'));
                reader.readAsDataURL(file);
            });
            editor.chain().focus().setImage({ src, alt: file.name }).run();
        } catch (error) {
            setImageError(error.message);
        } finally {
            setReadingImage(false);
        }
    }

    if (!editor) return <p role="status" className="p-6">Loading document editor...</p>;

    const run = (command) => command(editor.chain().focus()).run();
    const inTable = editor.isActive('table');

    return (
        <div className="overflow-hidden rounded-xl border border-slate-200">
            <fieldset disabled={disabled || readingImage} className="border-b border-slate-200 bg-white p-3">
                <legend className="sr-only">Document formatting</legend>
                <div className="flex flex-wrap items-center gap-1">
                    <Tool label="Undo" icon={Undo2} disabled={!editor.can().undo()} onClick={() => run((c) => c.undo())} />
                    <Tool label="Redo" icon={Redo2} disabled={!editor.can().redo()} onClick={() => run((c) => c.redo())} />
                    <select aria-label="Paragraph style" className="rounded border-slate-200 text-sm"
                        value={[1, 2, 3].find((level) => editor.isActive('heading', { level })) || 'paragraph'}
                        onChange={(e) => run((c) => e.target.value === 'paragraph' ? c.setParagraph() : c.setHeading({ level: Number(e.target.value) }))}>
                        <option value="paragraph">Normal text</option>
                        <option value="1">Heading 1</option><option value="2">Heading 2</option><option value="3">Heading 3</option>
                    </select>
                    <select aria-label="Font family" className="rounded border-slate-200 text-sm"
                        value={editor.getAttributes('textStyle').fontFamily || 'Arial'}
                        onChange={(e) => run((c) => c.setFontFamily(e.target.value))}>
                        {['Arial', 'Calibri', 'Georgia', 'Times New Roman'].map((font) => <option key={font}>{font}</option>)}
                    </select>
                    <select aria-label="Font size" className="rounded border-slate-200 text-sm"
                        value={editor.getAttributes('textStyle').fontSize || '12pt'}
                        onChange={(e) => run((c) => c.setMark('textStyle', { fontSize: e.target.value }))}>
                        {['10pt', '11pt', '12pt', '14pt', '16pt', '18pt', '24pt', '32pt'].map((size) => <option key={size}>{size}</option>)}
                    </select>
                    <Tool label="Bold" icon={Bold} active={editor.isActive('bold')} onClick={() => run((c) => c.toggleBold())} />
                    <Tool label="Italic" icon={Italic} active={editor.isActive('italic')} onClick={() => run((c) => c.toggleItalic())} />
                    <Tool label="Underline" icon={UnderlineIcon} active={editor.isActive('underline')} onClick={() => run((c) => c.toggleUnderline())} />
                    <Tool label="Strikethrough" icon={Strikethrough} active={editor.isActive('strike')} onClick={() => run((c) => c.toggleStrike())} />
                    <label className="flex items-center gap-1 px-2 text-xs">Color
                        <input type="color" aria-label="Text color" className="h-7 w-7"
                            value={editor.getAttributes('textStyle').color || '#000000'}
                            onChange={(e) => run((c) => c.setColor(e.target.value))} />
                    </label>
                    <Tool label="Highlight" icon={Highlighter} active={editor.isActive('highlight')} onClick={() => run((c) => c.toggleHighlight({ color: '#ffff00' }))} />
                    {[
                        ['left', AlignLeft], ['center', AlignCenter], ['right', AlignRight], ['justify', AlignJustify],
                    ].map(([align, icon]) => <Tool key={align} label={`Align ${align}`} icon={icon}
                        active={editor.isActive({ textAlign: align })} onClick={() => run((c) => c.setTextAlign(align))} />)}
                    <Tool label="Bullet list" icon={List} active={editor.isActive('bulletList')} onClick={() => run((c) => c.toggleBulletList())} />
                    <Tool label="Numbered list" icon={ListOrdered} active={editor.isActive('orderedList')} onClick={() => run((c) => c.toggleOrderedList())} />
                    <Tool label="Insert table" icon={Table2} onClick={() => run((c) => c.insertTable({ rows: 3, cols: 3, withHeaderRow: true }))} />
                    <Tool label="Insert image" icon={ImagePlus} onClick={() => imageInput.current?.click()} />
                    <input ref={imageInput} type="file" accept="image/png,image/jpeg" className="hidden" onChange={addImage} />
                </div>
                {inTable && <div className="mt-2 flex flex-wrap gap-2 text-xs">
                    {[
                        ['Add row', 'addRowAfter'], ['Add column', 'addColumnAfter'],
                        ['Remove row', 'deleteRow'], ['Remove column', 'deleteColumn'],
                        ['Merge cells', 'mergeCells'], ['Split cell', 'splitCell'], ['Remove table', 'deleteTable'],
                    ].map(([label, command]) => <button key={command} type="button"
                        className="rounded border border-slate-300 px-2 py-1 focus:ring-2 focus:ring-indigo-500"
                        onClick={() => run((c) => c[command]())}>{label}</button>)}
                </div>}
                {readingImage && <p role="status" className="mt-2 text-sm">Adding image...</p>}
                <InputError message={imageError} />
            </fieldset>
            <div className="overflow-auto bg-slate-100 p-3 sm:p-5 md:p-6 lg:p-8">
                <div className="mx-auto max-w-3xl shadow">
                    <EditorContent editor={editor} />
                </div>
            </div>
        </div>
    );
}
