import { CaretDown, FilePdf, UploadSimple } from '@phosphor-icons/react';
import { useEffect, useRef } from 'react';
import MediaPicker from '@/components/ui/MediaPicker';
import { formatBytes, pluralize } from '@/lib/utils';
import type { BoardDocumentSummary, BoardSurface } from '@/types';

/**
 * A menu of the PDF documents attached to the class, with an upload option.
 *
 * @param props - Menu state, documents, and callbacks.
 * @param props.open - Whether the menu is open.
 * @param props.onOpenChange - Called when the menu opens or closes.
 * @param props.documents - The PDF documents attached to the class.
 * @param props.uploading - Whether a PDF upload is in progress.
 * @param props.surface - The current surface, used to mark the active document.
 * @param props.onSelect - Called when the user selects a document.
 * @param props.onUpload - Called when the user chooses to upload a new PDF.
 * @returns The menu button and, when open, the document list.
 */
export default function PdfLibrary({
    open,
    onOpenChange,
    documents,
    uploading,
    surface,
    onSelect,
    onUpload,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    documents: BoardDocumentSummary[];
    uploading: boolean;
    surface: BoardSurface;
    onSelect: (document: BoardDocumentSummary) => void;
    onUpload: () => void;
}) {
    const wrap = useRef<HTMLDivElement | null>(null);

    useEffect(() => {
        if (!open) {
            return;
        }

        function onPointerDown(event: PointerEvent): void {
            if (!wrap.current?.contains(event.target as Node)) {
                onOpenChange(false);
            }
        }

        function onKeyDown(event: KeyboardEvent): void {
            if (event.key === 'Escape') {
                onOpenChange(false);
            }
        }

        document.addEventListener('pointerdown', onPointerDown);
        document.addEventListener('keydown', onKeyDown);

        return () => {
            document.removeEventListener('pointerdown', onPointerDown);
            document.removeEventListener('keydown', onKeyDown);
        };
    }, [open, onOpenChange]);

    return (
        <div ref={wrap} className="relative">
            <button
                type="button"
                className="call-control h-10 min-w-10 touch-manipulation px-2.5 text-[12px] sm:h-9 sm:min-w-9"
                onClick={() => onOpenChange(!open)}
                disabled={uploading}
                aria-expanded={open}
                aria-haspopup="menu"
                title="Choose a PDF already attached to this class"
            >
                <FilePdf size={15} aria-hidden="true" />
                <span className="hidden sm:inline">
                    {uploading ? 'Opening the PDF…' : documents.length > 0 ? 'Class PDFs' : 'Upload PDF'}
                </span>
                {documents.length > 0 ? <CaretDown size={11} aria-hidden="true" /> : null}
            </button>

            {open ? (
                <div role="menu" aria-label="PDFs attached to this class" className="pdf-library">
                    <p className="px-2 py-1.5 text-[10px] font-semibold tracking-[0.12em] text-stage-ink/40 uppercase">
                        Class PDFs
                    </p>

                    <div className="max-h-64 overflow-y-auto overscroll-contain">
                        <MediaPicker
                            layout="list"
                            tone="stage"
                            ariaLabel="Class PDFs"
                            value={surface === 'pdf' ? (documents.find((document) => document.active)?.id.toString() ?? null) : null}
                            onChange={(key) => {
                                const document = documents.find((item) => String(item.id) === key);

                                if (document !== undefined) {
                                    onSelect(document);
                                    onOpenChange(false);
                                }
                            }}
                            items={documents.map((document) => ({
                                key: String(document.id),
                                title: document.name,
                                subtitle: document.size > 0 ? `${pluralize(document.pages, 'page')} · ${formatBytes(document.size)}` : pluralize(document.pages, 'page'),
                                kind: 'pdf' as const,
                            }))}
                        />
                    </div>

                    <div className="mt-1 border-t border-stage-line pt-1">
                        <button
                            type="button"
                            role="menuitem"
                            onClick={() => {
                                onUpload();
                                onOpenChange(false);
                            }}
                            className="flex w-full items-center gap-2.5 rounded-xl px-2 py-2 text-left text-[12px] font-medium text-stage-ink/75 transition hover:bg-stage-ink/10 hover:text-stage-ink"
                        >
                            <UploadSimple size={16} aria-hidden="true" />
                            Upload a new PDF
                        </button>
                    </div>
                </div>
            ) : null}
        </div>
    );
}
