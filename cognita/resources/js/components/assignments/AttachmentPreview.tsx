import { DownloadSimple, File, FilePdf, ImageSquare } from '@phosphor-icons/react';
import { cn } from '@/lib/utils';

type PreviewKind = 'image' | 'pdf' | null;

interface AttachmentPreviewProps {
    fileName: string | null;
    kind: PreviewKind;
    url: string;
    title?: string;
    className?: string;
}

/**
 * Shows an uploaded assignment file inside the app.
 *
 * Images render directly and PDFs render in an embedded viewer. Other file
 * types show a download action instead of attempting a preview.
 *
 * @param props.fileName - Original file name shown in the header.
 * @param props.kind - The preview type from the server, or null for a download-only file.
 * @param props.url - Inline URL that serves the file.
 * @param props.title - Accessible title for the preview element.
 * @param props.className - Optional extra classes for the wrapper.
 * @returns The attachment preview panel.
 */
export default function AttachmentPreview({ fileName, kind, url, title, className }: AttachmentPreviewProps) {
    const name = fileName ?? 'Attachment';
    const downloadUrl = `${url}${url.includes('?') ? '&' : '?'}download=1`;
    const label = title ?? name;

    return (
        <div className={cn('overflow-hidden rounded-xl border border-line bg-surface', className)}>
            <div className="flex flex-wrap items-center justify-between gap-2 border-b border-line px-3 py-2">
                <div className="flex min-w-0 items-center gap-2">
                    <span
                        className={cn(
                            'flex h-7 w-7 shrink-0 items-center justify-center rounded-lg',
                            kind === 'pdf'
                                ? 'bg-danger-soft text-danger'
                                : kind === 'image'
                                  ? 'bg-brand-soft text-brand'
                                  : 'bg-surface-sunken text-ink-muted',
                        )}
                        aria-hidden="true"
                    >
                        {kind === 'pdf' ? (
                            <FilePdf size={14} />
                        ) : kind === 'image' ? (
                            <ImageSquare size={14} />
                        ) : (
                            <File size={14} />
                        )}
                    </span>
                    <p className="truncate text-[12.5px] font-medium text-ink" title={name}>
                        {name}
                    </p>
                </div>
                <div className="flex items-center gap-1.5">
                    {kind !== null ? (
                        <a href={url} target="_blank" rel="noreferrer" className="btn btn-quiet btn-sm">
                            Open
                        </a>
                    ) : null}
                    <a href={downloadUrl} className="btn btn-outline btn-sm">
                        <DownloadSimple size={14} aria-hidden="true" />
                        Download
                    </a>
                </div>
            </div>

            {kind === 'image' ? (
                <a href={url} target="_blank" rel="noreferrer" className="block bg-surface-sunken/50 p-2">
                    <img
                        src={url}
                        alt={label}
                        loading="lazy"
                        className="mx-auto max-h-[420px] w-auto max-w-full rounded-lg object-contain"
                    />
                </a>
            ) : kind === 'pdf' ? (
                <iframe
                    src={url}
                    title={label}
                    loading="lazy"
                    className="block h-[420px] w-full bg-white"
                />
            ) : (
                <p className="px-3 py-3 text-[12px] leading-relaxed text-ink-muted">
                    This file type cannot be previewed here. Download it to open it on your device.
                </p>
            )}
        </div>
    );
}
