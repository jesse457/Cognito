import { DownloadSimple, File, FilePdf, ImageSquare } from '@phosphor-icons/react';
import type { AssignmentDocumentView } from '@/types';
import { cn } from '@/lib/utils';

interface AttachmentGalleryProps {
    documents: AssignmentDocumentView[];
    urlFor: (document: AssignmentDocumentView) => string;
    className?: string;
}

/**
 * Shows uploaded assignment documents as small preview tiles. Images render
 * as thumbnails, PDFs show a document icon, and every file can be opened
 * inline or downloaded.
 *
 * @param props.documents - Documents returned by the server.
 * @param props.urlFor - Builds the inline URL for one document.
 * @param props.className - Optional extra classes for the grid.
 * @returns A compact responsive grid of document previews.
 */
export default function AttachmentGallery({ documents, urlFor, className }: AttachmentGalleryProps) {
    if (documents.length === 0) {
        return null;
    }

    return (
        <ul className={cn('grid gap-2 sm:grid-cols-2', className)}>
            {documents.map((document) => {
                const url = urlFor(document);
                const downloadUrl = `${url}${url.includes('?') ? '&' : '?'}download=1`;
                const isImage = document.preview_kind === 'image';
                const isPdf = document.preview_kind === 'pdf';

                return (
                    <li key={document.id}>
                        <div className="flex items-center gap-2.5 rounded-xl border border-line bg-surface-sunken/35 p-1.5 pr-2 transition hover:border-brand/40 hover:bg-surface">
                            <a
                                href={url}
                                target="_blank"
                                rel="noreferrer"
                                className={cn(
                                    'flex h-11 w-11 shrink-0 items-center justify-center overflow-hidden rounded-lg',
                                    isPdf && 'bg-danger-soft text-danger',
                                    isImage && 'bg-surface-sunken text-brand',
                                    !isPdf && !isImage && 'bg-surface text-ink-muted',
                                )}
                                aria-label={`Open ${document.file_name}`}
                            >
                                {isImage ? (
                                    <img
                                        src={url}
                                        alt=""
                                        loading="lazy"
                                        className="h-full w-full object-cover"
                                    />
                                ) : isPdf ? (
                                    <FilePdf size={20} aria-hidden="true" />
                                ) : (
                                    <File size={20} aria-hidden="true" />
                                )}
                            </a>
                            <a
                                href={url}
                                target="_blank"
                                rel="noreferrer"
                                className="min-w-0 flex-1"
                            >
                                <span className="block truncate text-[12.5px] font-medium text-ink" title={document.file_name}>
                                    {document.file_name}
                                </span>
                                <span className="flex items-center gap-1 text-[10.5px] text-ink-soft">
                                    {isImage ? (
                                        <ImageSquare size={11} aria-hidden="true" />
                                    ) : isPdf ? (
                                        <FilePdf size={11} aria-hidden="true" />
                                    ) : (
                                        <File size={11} aria-hidden="true" />
                                    )}
                                    {isImage ? 'Image' : isPdf ? 'PDF' : 'File'}
                                </span>
                            </a>
                            <a
                                href={downloadUrl}
                                download
                                className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-ink-muted transition hover:bg-surface hover:text-ink"
                                aria-label={`Download ${document.file_name}`}
                            >
                                <DownloadSimple size={14} aria-hidden="true" />
                            </a>
                        </div>
                    </li>
                );
            })}
        </ul>
    );
}
