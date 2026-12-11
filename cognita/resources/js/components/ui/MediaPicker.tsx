import { Check, FilePdf, FileText, FilmSlate, ImageSquare, PlayCircle } from '@phosphor-icons/react';
import type { Icon } from '@phosphor-icons/react';
import { useEffect, useRef } from 'react';
import { cn } from '@/lib/utils';

/** The kind of media shown by a picker item. Controls the thumbnail icon and badge. */
export type MediaPickerKind = 'video' | 'image' | 'pdf' | 'document' | 'embed' | 'external';

/**
 * One selectable media item.
 *
 * @property key - Unique item key, used as the picker value.
 * @property title - Item title shown under (or beside) the thumbnail.
 * @property subtitle - Optional secondary line, for example page count or file size.
 * @property kind - Media kind, used for the icon and badge.
 * @property thumbnailUrl - Optional image URL used as the thumbnail. When absent, a styled tile with the kind icon is shown.
 */
export interface MediaPickerItem {
    key: string;
    title: string;
    subtitle?: string;
    kind: MediaPickerKind;
    thumbnailUrl?: string | null;
}

/**
 * Props for the media picker.
 *
 * @property items - Media items to choose from.
 * @property value - Key of the selected item.
 * @property onChange - Called with the key of the newly selected item.
 * @property ariaLabel - Label for the picker group.
 * @property layout - "strip" shows a horizontal filmstrip of thumbnail cards. "list" shows vertical rows with small square thumbnails, for use inside menus.
 * @property tone - "stage" uses the dark live-call stage colours, for menus inside the call toolbar.
 * @property className - Optional extra classes for the wrapper.
 */
interface MediaPickerProps {
    items: MediaPickerItem[];
    value: string | null;
    onChange: (key: string) => void;
    ariaLabel: string;
    layout?: 'strip' | 'list';
    tone?: 'default' | 'stage';
    className?: string;
}

const KIND_ICON: Record<MediaPickerKind, Icon> = {
    video: FilmSlate,
    embed: PlayCircle,
    external: PlayCircle,
    image: ImageSquare,
    pdf: FilePdf,
    document: FileText,
};

const KIND_LABEL: Record<MediaPickerKind, string> = {
    video: 'Video',
    embed: 'Video',
    external: 'Video',
    image: 'Image',
    pdf: 'PDF',
    document: 'Document',
};

const KIND_TILE: Record<MediaPickerKind, string> = {
    video: 'bg-gradient-to-br from-ink/85 via-ink/70 to-brand/50 text-white',
    embed: 'bg-gradient-to-br from-ink/85 via-ink/70 to-brand/50 text-white',
    external: 'bg-gradient-to-br from-ink/85 via-ink/70 to-brand/50 text-white',
    image: 'bg-brand-soft text-brand',
    pdf: 'bg-danger-soft text-danger',
    document: 'bg-surface-sunken text-ink-muted',
};

/**
 * A media picker for choosing one media item, styled as thumbnail cards.
 *
 * In the "strip" layout items are 16:9 thumbnail cards in a horizontal
 * scroll row, like a video attachment picker. In the "list" layout items
 * are compact rows with a small square thumbnail, for menus. The selected
 * item has a brand ring and a check badge. Arrow keys move the selection.
 *
 * @param props - Items, selected key, change handler, label, layout and class name.
 * @returns The picker group, or nothing when there are no items.
 */
export default function MediaPicker({
    items,
    value,
    onChange,
    ariaLabel,
    layout = 'strip',
    tone = 'default',
    className,
}: MediaPickerProps) {
    const itemRefs = useRef<Array<HTMLButtonElement | null>>([]);
    const selectedIndex = items.findIndex((item) => item.key === value);

    useEffect(() => {
        if (selectedIndex >= 0) {
            itemRefs.current[selectedIndex]?.scrollIntoView({ behavior: 'smooth', inline: 'nearest', block: 'nearest' });
        }
    }, [selectedIndex]);

    if (items.length === 0) {
        return null;
    }

    function focusItem(index: number): void {
        itemRefs.current[index]?.focus();
    }

    function onKeyDown(event: React.KeyboardEvent, index: number): void {
        let nextIndex: number | null = null;

        if (event.key === 'ArrowRight' || event.key === 'ArrowDown') {
            nextIndex = (index + 1) % items.length;
        } else if (event.key === 'ArrowLeft' || event.key === 'ArrowUp') {
            nextIndex = (index - 1 + items.length) % items.length;
        } else if (event.key === 'Home') {
            nextIndex = 0;
        } else if (event.key === 'End') {
            nextIndex = items.length - 1;
        }

        if (nextIndex !== null) {
            event.preventDefault();
            onChange(items[nextIndex].key);
            focusItem(nextIndex);
        }
    }

    if (layout === 'list') {
        return (
            <div role="radiogroup" aria-label={ariaLabel} className={className}>
                {items.map((item, index) => {
                    const selected = item.key === value;
                    const IconComponent = KIND_ICON[item.kind];

                    return (
                        <button
                            key={item.key}
                            ref={(element) => {
                                itemRefs.current[index] = element;
                            }}
                            type="button"
                            role="radio"
                            aria-checked={selected}
                            tabIndex={selected || (selectedIndex < 0 && index === 0) ? 0 : -1}
                            onClick={() => onChange(item.key)}
                            onKeyDown={(event) => onKeyDown(event, index)}
                            className={cn(
                                'flex w-full items-center gap-2.5 rounded-lg px-2 py-2 text-left transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/40',
                                tone === 'stage'
                                    ? selected
                                        ? 'bg-stage-ink/10 text-stage-ink'
                                        : 'text-stage-ink/75 hover:bg-stage-ink/10 hover:text-stage-ink'
                                    : selected
                                      ? 'bg-brand-soft text-brand-strong dark:text-brand'
                                      : 'text-ink-muted hover:bg-surface-sunken hover:text-ink',
                            )}
                        >
                            <span
                                className={cn(
                                    'flex h-9 w-9 shrink-0 items-center justify-center overflow-hidden rounded-md',
                                    item.thumbnailUrl ? 'bg-surface-sunken' : KIND_TILE[item.kind],
                                )}
                                aria-hidden="true"
                            >
                                {item.thumbnailUrl ? (
                                    <img src={item.thumbnailUrl} alt="" className="h-full w-full object-cover" />
                                ) : (
                                    <IconComponent size={17} aria-hidden="true" />
                                )}
                            </span>
                            <span className="min-w-0 flex-1">
                                <span className="block truncate text-[12.5px] font-medium">{item.title}</span>
                                {item.subtitle ? (
                                    <span className="block truncate text-[11px] opacity-70">{item.subtitle}</span>
                                ) : null}
                            </span>
                            {selected ? (
                                <span
                                    className={cn(
                                        'flex h-4.5 w-4.5 shrink-0 items-center justify-center rounded-full',
                                        tone === 'stage' ? 'text-stage-live' : 'bg-brand text-white',
                                    )}
                                    aria-hidden="true"
                                >
                                    <Check size={12} weight="bold" aria-hidden="true" />
                                </span>
                            ) : null}
                        </button>
                    );
                })}
            </div>
        );
    }

    return (
        <div
            role="radiogroup"
            aria-label={ariaLabel}
            className={cn('flex gap-3 overflow-x-auto pb-1', className)}
        >
            {items.map((item, index) => {
                const selected = item.key === value;
                const IconComponent = KIND_ICON[item.kind];

                return (
                    <button
                        key={item.key}
                        ref={(element) => {
                            itemRefs.current[index] = element;
                        }}
                        type="button"
                        role="radio"
                        aria-checked={selected}
                        tabIndex={selected || (selectedIndex < 0 && index === 0) ? 0 : -1}
                        onClick={() => onChange(item.key)}
                        onKeyDown={(event) => onKeyDown(event, index)}
                        className={cn(
                            'group w-[168px] shrink-0 rounded-xl border bg-surface text-left shadow-sm transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/40',
                            selected
                                ? 'border-brand ring-2 ring-brand/30'
                                : 'border-line hover:border-line-strong hover:shadow',
                        )}
                    >
                        <span className={cn('relative block aspect-video overflow-hidden rounded-t-[11px]', KIND_TILE[item.kind])} aria-hidden="true">
                            {item.thumbnailUrl ? (
                                <img src={item.thumbnailUrl} alt="" className="h-full w-full object-cover" />
                            ) : (
                                <span className="flex h-full w-full items-center justify-center">
                                    <IconComponent
                                        size={30}
                                        weight="duotone"
                                        className="transition-transform duration-150 group-hover:scale-110"
                                        aria-hidden="true"
                                    />
                                </span>
                            )}
                            <span className="absolute bottom-1.5 left-1.5 rounded-md bg-black/55 px-1.5 py-0.5 text-[10px] font-medium text-white">
                                {KIND_LABEL[item.kind]}
                            </span>
                            {selected ? (
                                <span className="absolute top-1.5 right-1.5 flex h-5 w-5 items-center justify-center rounded-full bg-brand text-white shadow" aria-hidden="true">
                                    <Check size={12} weight="bold" aria-hidden="true" />
                                </span>
                            ) : null}
                        </span>
                        <span className="block px-2.5 py-2">
                            <span className={cn('block truncate text-[12px] font-medium', selected ? 'text-brand' : 'text-ink')}>
                                {item.title}
                            </span>
                            {item.subtitle ? (
                                <span className="meta mt-0.5 block truncate">{item.subtitle}</span>
                            ) : null}
                        </span>
                    </button>
                );
            })}
        </div>
    );
}
