import { router } from '@inertiajs/react';
import { ArrowRight, MagnifyingGlass } from '@phosphor-icons/react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { useSidebar } from '@/context/SidebarContext';
import { appPages } from '@/lib/pages';
import { cn } from '@/lib/utils';

interface CommandPaletteProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
}

interface PaletteItem {
    name: string;
    description: string;
    path: string;
    group: string;
    icon: (typeof appPages)[number]['icon'];
}

/**
 * A quick-navigation palette opened with Cmd+K (or Ctrl+K).
 *
 * The list holds every page available to the signed-in roles, including
 * pages that are not in the sidebar, such as the profile and notifications.
 * Each result shows a short description so similarly named pages are easy
 * to tell apart. Arrow keys move, Enter opens, Escape closes. This is the
 * fastest way around the app for keyboard users and the search affordance
 * in the header opens the same palette on touch.
 *
 * @param props - Whether the palette is open, and the setter for it.
 * @param props.open - Whether the palette is shown.
 * @param props.onOpenChange - Called with the next open state.
 * @returns The palette overlay, or null when closed.
 */
export default function CommandPalette({ open, onOpenChange }: CommandPaletteProps) {
    const { roles } = useSidebar();
    const [query, setQuery] = useState('');
    const [activeIndex, setActiveIndex] = useState(0);
    const listRef = useRef<HTMLDivElement | null>(null);

    const items = useMemo<PaletteItem[]>(() => {
        const visible =
            roles.length === 0
                ? appPages
                : appPages.filter((page) => page.roles.some((role) => roles.includes(role)));

        return visible.map((page) => ({
            name: page.name,
            description: page.description,
            path: page.path,
            icon: page.icon,
            group: page.group,
        }));
    }, [roles]);

    const filtered = useMemo(() => {
        const needle = query.trim().toLowerCase();

        return needle === ''
            ? items
            : items.filter(
                  (item) =>
                      item.name.toLowerCase().includes(needle) ||
                      item.description.toLowerCase().includes(needle),
              );
    }, [items, query]);

    // Cmd+K toggles the palette from anywhere in the shell.
    useEffect(() => {
        function onKey(event: KeyboardEvent): void {
            if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
                event.preventDefault();
                onOpenChange(!open);
            }

            if (open && event.key === 'Escape') {
                onOpenChange(false);
            }
        }

        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, [onOpenChange, open]);

    useEffect(() => {
        if (open) {
            setQuery('');
            setActiveIndex(0);
        }
    }, [open]);

    useEffect(() => {
        setActiveIndex(0);
    }, [query]);

    useEffect(() => {
        listRef.current
            ?.querySelector<HTMLElement>(`[data-palette-index="${activeIndex}"]`)
            ?.scrollIntoView({ block: 'nearest' });
    }, [activeIndex]);

    if (!open) {
        return null;
    }

    function activate(index: number): void {
        const item = filtered[index];

        if (item === undefined) {
            return;
        }

        onOpenChange(false);
        router.visit(item.path);
    }

    function onInputKey(event: React.KeyboardEvent<HTMLInputElement>): void {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            setActiveIndex((current) => (filtered.length === 0 ? 0 : (current + 1) % filtered.length));
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            setActiveIndex((current) =>
                filtered.length === 0 ? 0 : (current - 1 + filtered.length) % filtered.length,
            );
        } else if (event.key === 'Enter') {
            event.preventDefault();
            activate(activeIndex);
        }
    }

    let lastGroup = '';

    return (
        <div className="fixed inset-0 z-[100] flex items-start justify-center px-4 pt-[10dvh]" role="dialog" aria-modal="true" aria-label="Quick navigation">
            <button
                type="button"
                className="fade-in fixed inset-0 cursor-default bg-ink/40 backdrop-blur-sm"
                aria-label="Close quick navigation"
                onClick={() => onOpenChange(false)}
            />

            <div className="dialog-in relative flex max-h-[78dvh] w-full max-w-xl flex-col overflow-hidden rounded-2xl border border-line bg-surface shadow-float">
                <div className="flex items-center gap-2.5 border-b border-line px-4">
                    <MagnifyingGlass size={17} className="shrink-0 text-ink-soft" aria-hidden="true" />
                    <input
                        autoFocus
                        value={query}
                        onChange={(event) => setQuery(event.target.value)}
                        onKeyDown={onInputKey}
                        placeholder="Search or jump to a page…"
                        aria-label="Search pages"
                        className="h-12 min-w-0 flex-1 bg-transparent text-[15px] text-ink outline-none placeholder:text-ink-soft"
                    />
                    <span className="kbd hidden shrink-0 sm:inline-flex">esc</span>
                </div>

                <p className="border-b border-line px-4 py-2 text-[11.5px] leading-snug text-ink-soft">
                    Every page available to your role, including account pages.
                </p>

                <div ref={listRef} className="min-h-0 flex-1 overflow-y-auto overscroll-contain p-2" role="listbox" aria-label="Pages">
                    {filtered.length === 0 ? (
                        <p className="px-3 py-8 text-center text-[13px] text-ink-muted">
                            No page matches “{query}”. Try fewer letters.
                        </p>
                    ) : (
                        filtered.map((item, index) => {
                            const Icon = item.icon;
                            const active = index === activeIndex;
                            const heading = item.group !== lastGroup ? item.group : null;
                            lastGroup = item.group;

                            return (
                                <div key={`${item.path}-${index}`}>
                                    {heading !== null ? (
                                        <p className="px-3 pt-3 pb-1 text-[11px] font-medium tracking-wide text-ink-soft uppercase">
                                            {heading}
                                        </p>
                                    ) : null}
                                    <button
                                        type="button"
                                        role="option"
                                        aria-selected={active}
                                        data-palette-index={index}
                                        onMouseEnter={() => setActiveIndex(index)}
                                        onClick={() => activate(index)}
                                        className={cn(
                                            'flex min-h-12 w-full touch-manipulation items-center gap-3 rounded-lg px-3 py-2 text-left text-[13.5px] text-ink-muted transition-colors',
                                            active && 'bg-surface-sunken text-ink',
                                        )}
                                    >
                                        <Icon size={17} className={cn('shrink-0', active ? 'text-brand' : 'text-ink-soft')} aria-hidden="true" />
                                        <span className="min-w-0 flex-1">
                                            <span className={cn('block truncate', active && 'font-medium')}>{item.name}</span>
                                            <span className="block truncate text-[11.5px] leading-snug text-ink-soft">
                                                {item.description}
                                            </span>
                                        </span>
                                        {active ? <ArrowRight size={14} className="shrink-0 text-ink-soft" aria-hidden="true" /> : null}
                                    </button>
                                </div>
                            );
                        })
                    )}
                </div>

                <div className="hidden items-center gap-4 border-t border-line px-4 py-2.5 text-[11px] text-ink-soft sm:flex">
                    <span className="flex items-center gap-1.5">
                        <span className="kbd">↑↓</span> navigate
                    </span>
                    <span className="flex items-center gap-1.5">
                        <span className="kbd">↵</span> open
                    </span>
                    <span className="flex items-center gap-1.5">
                        <span className="kbd">esc</span> close
                    </span>
                </div>
            </div>
        </div>
    );
}
