import { File, UploadSimple, X } from '@phosphor-icons/react';
import { useId, useState } from 'react';
import type { DragEvent } from 'react';
import { cn, formatBytes } from '@/lib/utils';

/**
 * Props for the file picker.
 *
 * @property file - The currently selected file, or null when none is selected.
 * @property onChange - Called with the selected file, or null when cleared.
 * @property label - Text shown inside the picker before a file is selected.
 * @property accept - Optional value for the native file input accept attribute.
 * @property disabled - Disables picking when true.
 * @property tone - "stage" uses the dark live-call stage colours.
 * @property className - Optional extra classes for the wrapper.
 */
interface FilePickerProps {
    file: File | null;
    onChange: (file: File | null) => void;
    label?: string;
    accept?: string;
    disabled?: boolean;
    tone?: 'default' | 'stage';
    className?: string;
}

/**
 * A modern file picker: a dashed drop zone that opens the native file
 * dialog on click, accepts dragged files, and shows the selected file as a
 * removable chip.
 *
 * @param props - Selected file, change handler, label, accept list, disabled state, tone and class name.
 * @returns The drop zone button, or the selected-file chip when a file is picked.
 */
export default function FilePicker({
    file,
    onChange,
    label = 'Choose a file, or drag and drop it here',
    accept,
    disabled = false,
    tone = 'default',
    className,
}: FilePickerProps) {
    const inputId = useId();
    const [dragging, setDragging] = useState(false);

    function onDrop(event: DragEvent): void {
        event.preventDefault();
        setDragging(false);

        if (disabled) {
            return;
        }

        const dropped = event.dataTransfer.files?.[0] ?? null;

        if (dropped !== null) {
            onChange(dropped);
        }
    }

    const stage = tone === 'stage';

    if (file !== null) {
        return (
            <div
                className={cn(
                    'flex items-center gap-2.5 rounded-xl border px-3 py-2.5',
                    stage ? 'border-stage-line bg-stage-ink/5' : 'border-line bg-surface-sunken/50',
                    disabled && 'opacity-60',
                    className,
                )}
            >
                <span
                    className={cn(
                        'flex h-8 w-8 shrink-0 items-center justify-center rounded-lg',
                        stage ? 'bg-stage-ink/10 text-stage-ink' : 'bg-brand-soft text-brand',
                    )}
                    aria-hidden="true"
                >
                    <File size={16} aria-hidden="true" />
                </span>
                <span className="min-w-0 flex-1">
                    <span className={cn('block truncate text-[12.5px] font-medium', stage ? 'text-stage-ink' : 'text-ink')}>
                        {file.name}
                    </span>
                    <span className={cn('block text-[11px]', stage ? 'text-stage-ink/50' : 'text-ink-soft')}>
                        {formatBytes(file.size)}
                    </span>
                </span>
                <button
                    type="button"
                    onClick={() => onChange(null)}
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
            </div>
        );
    }

    return (
        <div className={className}>
            <input
                id={inputId}
                type="file"
                accept={accept}
                disabled={disabled}
                className="sr-only"
                onChange={(event) => onChange(event.target.files?.[0] ?? null)}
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
                    'flex cursor-pointer flex-col items-center justify-center gap-1.5 rounded-xl border border-dashed px-4 py-5 text-center transition',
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
                <UploadSimple size={20} aria-hidden="true" />
                <span className="text-[12.5px] font-medium">{label}</span>
            </label>
        </div>
    );
}
