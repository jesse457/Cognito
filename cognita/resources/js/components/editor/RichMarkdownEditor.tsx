import { EditorContent, useEditor } from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';
import { Markdown } from '@tiptap/markdown';
import Image from '@tiptap/extension-image';
import Link from '@tiptap/extension-link';
import Placeholder from '@tiptap/extension-placeholder';
import { Table, TableCell, TableHeader, TableRow } from '@tiptap/extension-table';
import {
    ArrowCounterClockwise,
    ArrowClockwise,
    Code,
    ImageSquare,
    LinkSimple,
    ListBullets,
    ListNumbers,
    Minus,
    Quotes,
    Table as TableIcon,
    TextB,
    Paragraph,
    TextHOne,
    TextHThree,
    TextHTwo,
    TextItalic,
    TextStrikethrough,
    Trash,
} from '@phosphor-icons/react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

interface RichMarkdownEditorProps {
    /** Markdown source — the lesson storage format. */
    value: string;
    onChange: (markdown: string) => void;
    /** Uploads an image file and resolves the URL to embed. */
    onImageUpload?: (file: File) => Promise<string>;
    placeholder?: string;
    disabled?: boolean;
}

/**
 * The lesson editor: a textbook writing surface over plain Markdown.
 *
 * Built on TiPTap with the official Markdown extension, so what the
 * teacher writes is stored as Markdown (the student renderer already
 * speaks it) while tables, images and lists behave like a document
 * editor. Images are uploaded through the course-materials endpoint and
 * embedded by URL; paste and drag-and-drop work the same way.
 */
export default function RichMarkdownEditor({
    value,
    onChange,
    onImageUpload,
    placeholder = 'Start writing this lesson…',
    disabled = false,
}: RichMarkdownEditorProps) {
    const fileRef = useRef<HTMLInputElement>(null);
    const lastEmitted = useRef(value);
    const [, setTick] = useState(0);
    const [linkOpen, setLinkOpen] = useState(false);
    const [linkUrl, setLinkUrl] = useState('');
    const [uploading, setUploading] = useState(false);
    const uploadRef = useRef(onImageUpload);
    uploadRef.current = onImageUpload;

    const editor = useEditor({
        editable: !disabled,
        immediatelyRender: false,
        extensions: [
            StarterKit.configure({ link: false }),
            Markdown,
            Image.configure({
                allowBase64: false,
                resize: {
                    enabled: true,
                    directions: ['bottom-right', 'bottom-left', 'top-right', 'top-left'],
                    minWidth: 80,
                    alwaysPreserveAspectRatio: true,
                },
            }),
            Link.configure({ openOnClick: false, autolink: true, HTMLAttributes: { rel: 'noopener noreferrer' } }),
            Table.configure({ resizable: false }),
            TableRow,
            TableHeader,
            TableCell,
            Placeholder.configure({ placeholder }),
        ],
        content: value,
        contentType: 'markdown',
        onUpdate: ({ editor: active }) => {
            const markdown = withImageWidths(active);

            if (markdown !== lastEmitted.current) {
                lastEmitted.current = markdown;
                onChange(markdown);
            }
        },
        editorProps: {
            attributes: {
                class: 'tiptap-editor',
                'aria-label': 'Lesson content',
            },
            handlePaste: (_view, event) => {
                const files = imageFiles(event.clipboardData);

                if (files.length === 0 || uploadRef.current === undefined) {
                    return false;
                }

                event.preventDefault();
                void insertFiles(files);

                return true;
            },
            handleDrop: (_view, event) => {
                const files = imageFiles(event.dataTransfer);

                if (files.length === 0 || uploadRef.current === undefined) {
                    return false;
                }

                event.preventDefault();
                void insertFiles(files);

                return true;
            },
        },
    });

    async function insertFiles(files: File[]): Promise<void> {
        const upload = uploadRef.current;

        if (editor === null || upload === undefined) {
            return;
        }

        setUploading(true);

        try {
            for (const file of files) {
                const url = await upload(file);
                editor.chain().focus().setImage({ src: url, alt: file.name.replace(/\.[^.]+$/, '') }).run();
            }
        } finally {
            setUploading(false);
        }
    }

    // Reflect external changes (switching lessons, AI drafts loaded in)
    // without echoing our own keystrokes back into the document.
    useEffect(() => {
        if (editor === null || value === lastEmitted.current) {
            return;
        }

        if (value !== withImageWidths(editor)) {
            lastEmitted.current = value;
            editor.commands.setContent(value, { contentType: 'markdown' });
            syncImageWidthsFromTitles(editor);
        }
    }, [editor, value]);

    useEffect(() => {
        if (editor === null) {
            return;
        }

        const bump = (): void => setTick((tick) => tick + 1);
        editor.on('transaction', bump);

        return () => {
            editor.off('transaction', bump);
        };
    }, [editor]);

    if (editor === null) {
        return <div className="min-h-[320px] rounded-xl border border-line bg-surface" aria-busy="true" />;
    }

    const ed = editor;

    const inTable = ed.isActive('table');

    function applyLink(): void {
        const href = linkUrl.trim();

        if (href === '') {
            return;
        }

        ed.chain().focus().extendMarkRange('link').setLink({ href }).run();
        setLinkOpen(false);
        setLinkUrl('');
    }

    const tools: Array<{ label: string; icon: ReactNode; active?: boolean; disabled?: boolean; run: () => void }> = [
        {
            label: 'Heading 1',
            icon: <TextHOne size={16} aria-hidden="true" />,
            active: ed.isActive('heading', { level: 1 }),
            run: () => ed.chain().focus().toggleHeading({ level: 1 }).run(),
        },
        {
            label: 'Heading 2',
            icon: <TextHTwo size={16} aria-hidden="true" />,
            active: ed.isActive('heading', { level: 2 }),
            run: () => ed.chain().focus().toggleHeading({ level: 2 }).run(),
        },
        {
            label: 'Heading 3',
            icon: <TextHThree size={16} aria-hidden="true" />,
            active: ed.isActive('heading', { level: 3 }),
            run: () => ed.chain().focus().toggleHeading({ level: 3 }).run(),
        },
        {
            label: 'Body text',
            icon: <Paragraph size={16} aria-hidden="true" />,
            active: ed.isActive('paragraph'),
            run: () => ed.chain().focus().setParagraph().run(),
        },
        { label: 'Bold', icon: <TextB size={16} aria-hidden="true" />, active: ed.isActive('bold'), run: () => ed.chain().focus().toggleBold().run() },
        { label: 'Italic', icon: <TextItalic size={16} aria-hidden="true" />, active: ed.isActive('italic'), run: () => ed.chain().focus().toggleItalic().run() },
        { label: 'Strikethrough', icon: <TextStrikethrough size={16} aria-hidden="true" />, active: ed.isActive('strike'), run: () => ed.chain().focus().toggleStrike().run() },
        { label: 'Inline code', icon: <Code size={16} aria-hidden="true" />, active: ed.isActive('code'), run: () => ed.chain().focus().toggleCode().run() },
        { label: 'Bullet list', icon: <ListBullets size={16} aria-hidden="true" />, active: ed.isActive('bulletList'), run: () => ed.chain().focus().toggleBulletList().run() },
        { label: 'Numbered list', icon: <ListNumbers size={16} aria-hidden="true" />, active: ed.isActive('orderedList'), run: () => ed.chain().focus().toggleOrderedList().run() },
        { label: 'Quote', icon: <Quotes size={16} aria-hidden="true" />, active: ed.isActive('blockquote'), run: () => ed.chain().focus().toggleBlockquote().run() },
        { label: 'Divider', icon: <Minus size={16} aria-hidden="true" />, run: () => ed.chain().focus().setHorizontalRule().run() },
        { label: 'Code block', icon: <Code size={16} aria-hidden="true" />, active: ed.isActive('codeBlock'), run: () => ed.chain().focus().toggleCodeBlock().run() },
    ];

    return (
        <div className="overflow-hidden rounded-xl border border-line bg-surface focus-within:border-brand/60 focus-within:ring-2 focus-within:ring-brand/15">
            <div
                className="flex flex-wrap items-center gap-1 border-b border-line bg-surface-sunken/50 px-2 py-1.5"
                role="toolbar"
                aria-label="Formatting"
            >
                {tools.map((tool) => (
                    <button
                        key={tool.label}
                        type="button"
                        title={tool.label}
                        aria-label={tool.label}
                        aria-pressed={tool.active ?? false}
                        disabled={tool.disabled}
                        onClick={tool.run}
                        className={cn(
                            'flex size-8 items-center justify-center rounded-md text-ink-muted transition hover:bg-surface hover:text-ink',
                            tool.active && 'bg-brand-soft text-brand hover:text-brand',
                        )}
                    >
                        {tool.icon}
                    </button>
                ))}

                <span className="mx-1 h-5 w-px bg-line" aria-hidden="true" />

                <button
                    type="button"
                    title="Insert link"
                    aria-label="Insert link"
                    aria-pressed={ed.isActive('link')}
                    onClick={() => setLinkOpen((open) => !open)}
                    className={cn(
                        'flex size-8 items-center justify-center rounded-md text-ink-muted transition hover:bg-surface hover:text-ink',
                        ed.isActive('link') && 'bg-brand-soft text-brand',
                    )}
                >
                    <LinkSimple size={16} aria-hidden="true" />
                </button>

                <button
                    type="button"
                    title="Insert image"
                    aria-label="Insert image"
                    disabled={onImageUpload === undefined || uploading}
                    onClick={() => fileRef.current?.click()}
                    className="flex size-8 items-center justify-center rounded-md text-ink-muted transition hover:bg-surface hover:text-ink disabled:opacity-40"
                >
                    <ImageSquare size={16} aria-hidden="true" />
                </button>

                <button
                    type="button"
                    title="Insert table"
                    aria-label="Insert table"
                    onClick={() => ed.chain().focus().insertTable({ rows: 3, cols: 3, withHeaderRow: true }).run()}
                    className="flex size-8 items-center justify-center rounded-md text-ink-muted transition hover:bg-surface hover:text-ink"
                >
                    <TableIcon size={16} aria-hidden="true" />
                </button>

                {inTable ? (
                    <>
                        <button
                            type="button"
                            title="Add row below"
                            aria-label="Add row below"
                            onClick={() => ed.chain().focus().addRowAfter().run()}
                            className="flex h-8 items-center rounded-md px-2 text-[12px] font-medium text-ink-muted transition hover:bg-surface hover:text-ink"
                        >
                            + Row
                        </button>
                        <button
                            type="button"
                            title="Add column after"
                            aria-label="Add column after"
                            onClick={() => ed.chain().focus().addColumnAfter().run()}
                            className="flex h-8 items-center rounded-md px-2 text-[12px] font-medium text-ink-muted transition hover:bg-surface hover:text-ink"
                        >
                            + Column
                        </button>
                        <button
                            type="button"
                            title="Delete table"
                            aria-label="Delete table"
                            onClick={() => ed.chain().focus().deleteTable().run()}
                            className="flex size-8 items-center justify-center rounded-md text-ink-muted transition hover:bg-surface hover:text-red-600"
                        >
                            <Trash size={15} aria-hidden="true" />
                        </button>
                    </>
                ) : null}

                <span className="ml-auto flex items-center gap-1">
                    <button
                        type="button"
                        title="Undo"
                        aria-label="Undo"
                        onClick={() => ed.chain().focus().undo().run()}
                        className="flex size-8 items-center justify-center rounded-md text-ink-muted transition hover:bg-surface hover:text-ink disabled:opacity-40"
                        disabled={!ed.can().undo()}
                    >
                        <ArrowCounterClockwise size={15} aria-hidden="true" />
                    </button>
                    <button
                        type="button"
                        title="Redo"
                        aria-label="Redo"
                        onClick={() => ed.chain().focus().redo().run()}
                        className="flex size-8 items-center justify-center rounded-md text-ink-muted transition hover:bg-surface hover:text-ink disabled:opacity-40"
                        disabled={!ed.can().redo()}
                    >
                        <ArrowClockwise size={15} aria-hidden="true" />
                    </button>
                </span>

                <input
                    ref={fileRef}
                    type="file"
                    accept="image/png,image/jpeg,image/webp,image/gif"
                    multiple
                    className="hidden"
                    aria-label="Upload an image to insert"
                    onChange={(event) => {
                        const files = Array.from(event.target.files ?? []);
                        event.target.value = '';

                        if (files.length > 0) {
                            void insertFiles(files);
                        }
                    }}
                />
            </div>

            {linkOpen ? (
                <form
                    className="flex items-center gap-2 border-b border-line bg-surface px-3 py-2"
                    onSubmit={(event) => {
                        event.preventDefault();
                        applyLink();
                    }}
                >
                    <input
                        autoFocus
                        value={linkUrl}
                        onChange={(event) => setLinkUrl(event.target.value)}
                        placeholder="https://…"
                        className="input h-8 flex-1 text-[13px]"
                        aria-label="Link address"
                    />
                    <button type="submit" className="btn btn-primary btn-sm">Apply link</button>
                    <button
                        type="button"
                        className="btn btn-quiet btn-sm"
                        onClick={() => {
                            ed.chain().focus().extendMarkRange('link').unsetLink().run();
                            setLinkOpen(false);
                        }}
                    >
                        Remove
                    </button>
                </form>
            ) : null}

            <EditorContent editor={editor} className="rich-editor" />

            {uploading ? (
                <p className="border-t border-line px-4 py-2 text-[12.5px] text-ink-muted" role="status">
                    Uploading image…
                </p>
            ) : null}
        </div>
    );
}

function imageFiles(data: DataTransfer | null): File[] {
    if (data === null) {
        return [];
    }

    return Array.from(data.files).filter((file) => file.type.startsWith('image/'));
}


/**
 * Persist resized widths through the Markdown title convention
 * (`![alt](src "400")`): marked parses the title back into the image
 * node's title attribute, and the student renderer reads it as width.
 */
function withImageWidths(editor: NonNullable<ReturnType<typeof useEditor>>): string {
    const widths: number[] = [];
    editor.state.doc.descendants((node) => {
        if (node.type.name === 'image' && typeof node.attrs.width === 'number') {
            widths.push(node.attrs.width);
        }
    });

    let markdown = editor.getMarkdown();
    let index = 0;
    markdown = markdown.replace(
        /!\[([^\]]*)\]\(([^)\s]+)(?:\s+"\d+")?\)/g,
        (match: string, alt: string, src: string) => {
            const width = widths[index];
            index += 1;

            return width === undefined ? match : `![${alt}](${src} "${width}")`;
        },
    );

    return markdown;
}

/** After loading Markdown, restore resized widths from image titles. */
function syncImageWidthsFromTitles(editor: NonNullable<ReturnType<typeof useEditor>>): void {
    const { state, view } = editor;
    const tr = state.tr;
    let changed = false;

    state.doc.descendants((node, pos) => {
        const title = node.attrs.title as unknown;

        if (
            node.type.name === 'image' &&
            node.attrs.width === undefined &&
            typeof title === 'string' &&
            /^\d+$/.test(title)
        ) {
            tr.setNodeMarkup(pos, undefined, { ...node.attrs, width: Number(title) });
            changed = true;
        }
    });

    if (changed) {
        view.dispatch(tr);
    }
}
