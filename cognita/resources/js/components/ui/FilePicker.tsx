import { File, FilePdf, UploadSimple, X } from '@phosphor-icons/react';
import { useEffect, useId, useState } from 'react';
import type { DragEvent } from 'react';
import { cn, formatBytes } from '@/lib/utils';

/**
 * Props for the file picker.
 *
 * @property file - The currently selected file when used in single-file mode.
 * @property onChange - Called with the selected file, or null when cleared.
 * @property files - The currently selected files when used in multiple-file mode.
 * @property onFilesChange - Called with the selected files when used in multiple-file mode.
 * @property multiple - Allows selecting and keeping more than one file.
 * @property maxFiles - Optional limit for the number of files kept in multiple-file mode.
 * @property label - Text shown inside the picker before a file is selected.
 * @property accept - Optional value for the native file input accept attribute.
 * @property disabled - Disables picking when true.
 * @property tone - "stage" uses the dark live-call stage colours.
 * @property className - Optional extra classes for the wrapper.
 */
interface FilePickerProps {
    file?: File | null;
    onChange?: (file: File | null) => void;
    files?: File[];
    onFilesChange?: (files: File[]) => void;
    multiple?: boolean;
    maxFiles?: number;
    label?: string;
    accept?: string;
    disabled?: boolean;
    tone?: 'default' | 'stage';
    className?: string;
}

/**
 * Shows one selected file as a compact removable preview chip below a picker.
 *
 * @param props.file - The selected file to preview.
 * @param props.onRemove - Called when the remove button is pressed.
 * @param props.disabled - Disables the remove button when true.
 * @param props.stage - Uses the dark live-call stage colours.
 * @returns A small preview row with an image thumbnail or document icon.
 */
function FilePreviewItem({
    file,
    onRemove,
    disabled,
    stage,
}: {
    file: File;
    onRemove: () => void;
    disabled: boolean;
    stage: boolean;
}) {
    const [previewUrl, setPreviewUrl] = useState<string | null>(null);
    const isImage = file.type.startsWith('image/');
    const isPdf = file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf');

    useEffect(() => {
        if (!isImage) {
            setPreviewUrl(null);

            return;
        }

        const url = URL.createObjectURL(file);
        setPreviewUrl(url);

        return () => URL.revokeObjectURL(url);
    }, [file, isImage]);

    return (
        <li
            className={cn(
                'flex items-center gap-2.5 rounded-xl border p-1.5 pr-2',
                stage ? 'border-stage-line bg-stage-ink/5' : 'border-line bg-surface-sunken/40',
                disabled && 'opacity-60',
            )}
        >
            <span
                className={cn(
                    'flex h-11 w-11 shrink-0 items-center justify-center overflow-hidden rounded-lg',
                    stage ? 'bg-stage-ink/10 text-stage-ink/70' : 'bg-surface text-ink-muted',
                    isPdf && !previewUrl && (stage ? 'text-stage-ink/70' : 'bg-danger-soft text-danger'),
                    previewUrl !== null && 'bg-surface-sunken',
                )}
                aria-hidden="true"
            >
                {previewUrl !== null ? (
                    <img src={previewUrl} alt="" className="h-full w-full object-cover" />
                ) : isPdf ? (
                    <FilePdf size={20} aria-hidden="true" />
                ) : (
                    <File size={20} aria-hidden="true" />
                )}
            </span>
            <span className="min-w-0 flex-1">
                <span
                    className={cn(
                        'block truncate text-[12.5px] font-medium',
                        stage ? 'text-stage-ink' : 'text-ink',
                    )}
                    title={file.name}
                >
                    {file.name}
                </span>
                <span className={cn('block text-[11px]', stage ? 'text-stage-ink/50' : 'text-ink-soft')}>
                    {formatBytes(file.size)}
                </span>
            </span>
            <button
                type="button"
                onClick={onRemove}
                disabled={disabled}
                aria-label={`Remove ${file.name}`}
                className={cn(
                    'flex h-7 w-7 shrink-0 items-center justify-center rounded-full transition disabled:opacity-50',
                    stage
                        ? 'text-stage-ink/60 hover:bg-stage-ink/10 hover:text-stage-ink'
                        : 'text-ink-muted hover:bg-surface hover:text-ink',
                )}
            >
                <X size={13} weight="bold" aria-hidden="true" />
            </button>
        </li>
    );
}

/**
 * A modern file picker: a dashed drop zone that opens the native file
 * dialog on click, accepts dragged files, and shows selected files as
 * compact removable previews underneath.
 *
 * It works in single-file mode with `file` and `onChange`, or in
 * multiple-file mode with `multiple`, `files`, and `onFilesChange`.
 *
 * @param props - Selected files, change handlers, label, accept list, disabled state, tone and class name.
 * @returns The drop zone and selected-file previews.
 */
export default function FilePicker({
    file = null,
    onChange,
    files = [],
    onFilesChange,
    multiple = false,
    maxFiles,
    label = multiple ? 'Add files, or drag and drop them here' : 'Choose a file, or drag and drop it here',
    accept,
    disabled = false,
    tone = 'default',
    className,
}: FilePickerProps) {
    const inputId = useId();
    const [dragging, setDragging] = useState(false);
    const selected = multiple ? files : file === null ? [] : [file];

    function addFiles(incoming: File[]): void {
        if (incoming.length === 0) {
            return;
        }

        if (!multiple) {
            onChange?.(incoming[0]);

            return;
        }

        const merged = [...files];

        for (const candidate of incoming) {
            if (maxFiles !== undefined && merged.length >= maxFiles) {
                break;
            }

            const duplicate = merged.some(
                (existing) =>
                    existing.name === candidate.name &&
                    existing.size === candidate.size &&
                    existing.lastModified === candidate.lastModified,
            );

            if (!duplicate) {
                merged.push(candidate);
            }
        }

        onFilesChange?.(merged);
    }

    function onDrop(event: DragEvent): void {
        event.preventDefault();
        setDragging(false);

        if (disabled) {
            return;
        }

        addFiles(Array.from(event.dataTransfer.files ?? []));
    }

    function removeAt(index: number): void {
        if (!multiple) {
            onChange?.(null);

            return;
        }

        onFilesChange?.(files.filter((_, fileIndex) => fileIndex !== index));
    }

    const stage = tone === 'stage';

    return (
        <div className={cn('flex flex-col gap-2', className)}>
            <div>
                <input
                    id={inputId}
                    type="file"
                    multiple={multiple}
                    accept={accept}
                    disabled={disabled}
                    className="sr-only"
                    onChange={(event) => {
                        addFiles(Array.from(event.currentTarget.files ?? []));
                        event.currentTarget.value = '';
                    }}
                />
                <label
                    htmlFor={inputId}
                    onDragOver={(event) => {
                        event.preventDefault();
                        if (!disabled) {
                            setDragging(true);
                        }
                    }}
                    onDragLeave={() => setDragging(false)}
                    onDrop={onDrop}
                    className={cn(
                        'flex cursor-pointer flex-col items-center justify-center gap-1.5 rounded-xl border border-dashed px-4 text-center transition',
                        selected.length > 0 ? 'py-3' : 'py-5',
                        stage
                            ? dragging
                                ? 'border-stage-live/60 bg-stage-ink/10 text-stage-ink'
                                : 'border-stage-line text-stage-ink/60 hover:border-stage-ink/30 hover:text-stage-ink'
                            : dragging
                              ? 'border-brand bg-brand-soft/60 text-brand'
                              : 'border-line-strong bg-surface-sunken/30 text-ink-muted hover:border-brand/50 hover:text-ink',
                        disabled && 'pointer-events-none opacity-50',
                    )}
                >
                    <UploadSimple size={selected.length > 0 ? 17 : 20} aria-hidden="true" />
                    <span className="text-[12.5px] font-medium">{label}</span>
                </label>
            </div>

            {selected.length > 0 ? (
                <ul className="flex flex-col gap-1.5" aria-label="Selected files">
                    {selected.map((selectedFile, index) => (
                        <FilePreviewItem
                            key={`${selectedFile.name}-${selectedFile.size}-${selectedFile.lastModified}-${index}`}
                            file={selectedFile}
                            onRemove={() => removeAt(index)}
                            disabled={disabled}
                            stage={stage}
                        />
                    ))}
                </ul>
            ) : null}
        </div>
    );
}
