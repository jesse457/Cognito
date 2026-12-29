import { DownloadSimple } from '@phosphor-icons/react';
import Modal from '@/components/ui/Modal';
import { routes } from '@/lib/routes';
import type { CourseMaterialView } from '@/types';

/**
 * A dialog that previews a course material file.
 *
 * PDF and image files are previewed in the dialog. Other file types cannot
 * be previewed in the browser, so the dialog states this and offers a
 * download.
 *
 * @param props - The material to preview and the close callback.
 * @param props.material - The course material to preview, or null when the dialog is closed.
 * @param props.onClose - Called when the dialog closes.
 * @returns The document preview modal.
 */
export default function DocumentViewer({
    material,
    onClose,
}: {
    material: CourseMaterialView | null;
    onClose: () => void;
}) {
    const kind = material?.kind;
    const canPreview = kind === 'pdf' || kind === 'image';

    return (
        <Modal
            open={material !== null}
            title={material?.title ?? ''}
            description={material ? `${material.size_label} · ${kind === 'pdf' ? 'PDF document' : kind === 'image' ? 'Image' : 'Lesson file'}` : undefined}
            onClose={onClose}
            size="xl"
            footer={
                <div className="flex justify-end">
                    <a href={material !== null ? routes.courseMaterialDownload(material.id) : '#'} className="btn btn-outline btn-sm">
                        <DownloadSimple size={14} aria-hidden="true" />
                        Download
                    </a>
                </div>
            }
        >
            {material === null ? null : canPreview ? (
                <div className="overflow-hidden rounded-lg border border-line bg-surface-sunken">
                    {kind === 'image' ? (
                        <img src={routes.courseMaterial(material.id)} alt={material.title} className="max-h-[65vh] w-full object-contain" />
                    ) : (
                        <iframe
                            src={routes.courseMaterial(material.id)}
                            title={material.title}
                            className="h-[65vh] w-full bg-white"
                        />
                    )}
                </div>
            ) : (
                <div className="flex flex-col items-center gap-3 py-8 text-center">
                    <p className="text-[13px] text-ink-muted">
                        This file type cannot be previewed in the browser. Download it to open it with an app on your device.
                    </p>
                </div>
            )}
        </Modal>
    );
}
