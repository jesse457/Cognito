import { X } from '@phosphor-icons/react';
import { useEffect, useId, useRef, useState } from 'react';
import type { ReactNode, RefObject } from 'react';
import { createPortal } from 'react-dom';
import { cn } from '@/lib/utils';

export type ModalSize = 'sm' | 'md' | 'lg' | 'xl' | '2xl' | 'full';
export type ModalPlacement = 'center' | 'left' | 'right';

const SIZES: Record<ModalSize, string> = {
    sm: 'sm:max-w-sm',
    md: 'sm:max-w-lg',
    lg: 'sm:max-w-2xl',
    xl: 'sm:max-w-4xl',
    '2xl': 'sm:max-w-6xl',
    full: 'sm:max-w-[calc(100vw-2rem)]',
};

const SIDE_SIZES: Record<ModalSize, string> = {
    sm: 'sm:max-w-sm',
    md: 'sm:max-w-lg',
    lg: 'sm:max-w-2xl',
    xl: 'sm:max-w-4xl',
    '2xl': 'sm:max-w-6xl',
    full: 'sm:max-w-full',
};

const TRANSITION = 'transition-[opacity,transform] duration-300 ease-[cubic-bezier(0.16,1,0.3,1)] motion-reduce:transition-none';
const BACKDROP_TRANSITION = 'transition-opacity duration-300 ease-out motion-reduce:transition-none';
const EXIT_MS = 300;

const FOCUSABLE =
    'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

/**
 * Props for the shared modal component.
 *
 * @property open - Whether the dialog is visible.
 * @property title - The dialog heading. Optional when hideHeader or ariaLabel is supplied.
 * @property description - Optional supporting text shown under the heading.
 * @property onClose - Called when the dialog is dismissed.
 * @property onClosed - Called after the closing transition has finished.
 * @property children - The modal body content.
 * @property footer - Optional fixed footer content.
 * @property headerActions - Optional controls placed beside the close button.
 * @property size - Maximum panel width. Defaults to md.
 * @property placement - Center dialog or left/right side panel. Defaults to center.
 * @property hideHeader - Hide the built-in heading row for custom layouts.
 * @property showCloseButton - Show the built-in close button. Defaults to true unless the header is hidden.
 * @property closeOnBackdrop - Close when the backdrop is clicked. Defaults to true.
 * @property closeOnEscape - Close when Escape is pressed. Defaults to true.
 * @property ariaLabel - Accessible label when no visible title is used.
 * @property initialFocusRef - Element that should receive focus when the modal opens.
 * @property className - Extra classes for the dialog panel.
 * @property bodyClassName - Extra classes for the scrollable body.
 * @property headerClassName - Extra classes for the heading row.
 * @property footerClassName - Extra classes for the footer row.
 * @property rootClassName - Extra classes for the fixed outer container.
 * @property backdropClassName - Extra classes for the dimmed backdrop.
 */
export interface ModalProps {
    open: boolean;
    title?: string;
    description?: string;
    onClose: () => void;
    onClosed?: () => void;
    children?: ReactNode;
    footer?: ReactNode;
    headerActions?: ReactNode;
    size?: ModalSize;
    placement?: ModalPlacement;
    hideHeader?: boolean;
    showCloseButton?: boolean;
    closeOnBackdrop?: boolean;
    closeOnEscape?: boolean;
    ariaLabel?: string;
    initialFocusRef?: RefObject<HTMLElement | null>;
    className?: string;
    bodyClassName?: string;
    headerClassName?: string;
    footerClassName?: string;
    rootClassName?: string;
    backdropClassName?: string;
}

/**
 * The single base dialog used for forms, confirmations, previews, sheets and
 * side panels across the app.
 *
 * On phones a centered modal is presented as a bottom sheet. On larger
 * screens it is centered unless a left or right side placement is requested.
 * It renders in a portal, animates in and out, locks page scrolling, traps
 * keyboard focus, restores focus when it closes, and dismisses on Escape or
 * backdrop click unless the caller disables those behaviours.
 *
 * Individual modals provide their own content through children, footer or
 * header actions and can change the layout through size, placement and
 * class name props.
 *
 * @param props - Dialog state, structure, content and behaviour options.
 * @returns The modal dialog in a portal, or null while closed.
 */
export default function Modal({
    open,
    title,
    description,
    onClose,
    onClosed,
    children,
    footer,
    headerActions,
    size = 'md',
    placement = 'center',
    hideHeader = false,
    showCloseButton,
    closeOnBackdrop = true,
    closeOnEscape = true,
    ariaLabel,
    initialFocusRef,
    className,
    bodyClassName,
    headerClassName,
    footerClassName,
    rootClassName,
    backdropClassName,
}: ModalProps) {
    const titleId = useId();
    const descriptionId = useId();
    const panelRef = useRef<HTMLDivElement | null>(null);
    const onCloseRef = useRef(onClose);
    const onClosedRef = useRef(onClosed);
    const restoreFocusRef = useRef<HTMLElement | null>(null);
    const [mounted, setMounted] = useState(open);
    const [visible, setVisible] = useState(false);

    useEffect(() => {
        onCloseRef.current = onClose;
        onClosedRef.current = onClosed;
    }, [onClose, onClosed]);

    useEffect(() => {
        if (open) {
            setMounted(true);
            const frame = window.requestAnimationFrame(() => setVisible(true));

            return () => window.cancelAnimationFrame(frame);
        }

        setVisible(false);

        if (!mounted) {
            return;
        }

        const timer = window.setTimeout(() => {
            setMounted(false);
            onClosedRef.current?.();
        }, EXIT_MS);

        return () => window.clearTimeout(timer);
    }, [open, mounted]);

    useEffect(() => {
        if (!mounted) {
            return;
        }

        restoreFocusRef.current =
            document.activeElement instanceof HTMLElement ? document.activeElement : null;

        const previousOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';

        const panel = panelRef.current;
        const preferred =
            initialFocusRef?.current ??
            panel?.querySelector<HTMLElement>('[data-autofocus]') ??
            panel?.querySelector<HTMLElement>('input:not([disabled]), textarea:not([disabled]), select:not([disabled])') ??
            panel?.querySelector<HTMLElement>(FOCUSABLE) ??
            panel;

        preferred?.focus({ preventScroll: true });

        return () => {
            document.body.style.overflow = previousOverflow;
            restoreFocusRef.current?.focus({ preventScroll: true });
        };
    }, [initialFocusRef, mounted]);

    useEffect(() => {
        if (!mounted || !open) {
            return;
        }

        function onKey(event: KeyboardEvent): void {
            if (event.key === 'Escape' && closeOnEscape) {
                event.preventDefault();
                event.stopPropagation();
                onCloseRef.current();

                return;
            }

            if (event.key !== 'Tab') {
                return;
            }

            const panel = panelRef.current;

            if (panel === null) {
                return;
            }

            const focusable = Array.from(panel.querySelectorAll<HTMLElement>(FOCUSABLE)).filter(
                (element) => element.getClientRects().length > 0,
            );

            if (focusable.length === 0) {
                event.preventDefault();
                panel.focus();
                return;
            }

            const first = focusable[0];
            const last = focusable[focusable.length - 1];

            if (event.shiftKey && (document.activeElement === first || document.activeElement === panel)) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        }

        document.addEventListener('keydown', onKey);

        return () => document.removeEventListener('keydown', onKey);
    }, [closeOnEscape, mounted, open]);

    if (!mounted || typeof document === 'undefined') {
        return null;
    }

    const closeButtonVisible = showCloseButton ?? !hideHeader;
    const labelledBy = !hideHeader && title !== undefined ? titleId : undefined;
    const label = ariaLabel ?? (hideHeader ? title : undefined);
    const describedBy = !hideHeader && description ? descriptionId : undefined;

    return createPortal(
        <div
            className={cn(
                'fixed inset-0 z-50',
                placement === 'center'
                    ? 'flex items-end justify-center p-0 sm:items-center sm:p-4'
                    : cn('flex', placement === 'right' ? 'justify-end' : 'justify-start'),
                rootClassName,
            )}
            role="presentation"
        >
            {closeOnBackdrop ? (
                <button
                    type="button"
                    aria-label="Close dialog"
                    onClick={() => onCloseRef.current()}
                    className={cn(
                        'absolute inset-0 cursor-default bg-ink/45 backdrop-blur-sm',
                        BACKDROP_TRANSITION,
                        visible ? 'opacity-100' : 'pointer-events-none opacity-0',
                        backdropClassName,
                    )}
                />
            ) : (
                <div
                    aria-hidden="true"
                    className={cn(
                        'absolute inset-0 bg-ink/45 backdrop-blur-sm',
                        BACKDROP_TRANSITION,
                        visible ? 'opacity-100' : 'opacity-0',
                        backdropClassName,
                    )}
                />
            )}

            <div
                ref={panelRef}
                role="dialog"
                aria-modal="true"
                aria-labelledby={labelledBy}
                aria-label={label}
                aria-describedby={describedBy}
                tabIndex={-1}
                className={cn(
                    'relative z-10 flex min-h-0 flex-col overflow-hidden border border-line bg-surface shadow-float outline-none will-change-transform',
                    TRANSITION,
                    placement === 'center' &&
                        cn(
                            'max-h-[92dvh] w-full rounded-t-2xl sm:rounded-2xl',
                            SIZES[size],
                            visible
                                ? 'translate-y-0 scale-100 opacity-100'
                                : 'translate-y-full opacity-0 sm:translate-y-4 sm:scale-[0.97]',
                        ),
                    placement === 'right' &&
                        cn(
                            'h-full w-full border-y-0 border-r-0 rounded-l-2xl',
                            SIDE_SIZES[size],
                            visible ? 'translate-x-0 opacity-100' : 'translate-x-full opacity-0',
                        ),
                    placement === 'left' &&
                        cn(
                            'h-full w-full border-y-0 border-l-0 rounded-r-2xl',
                            SIDE_SIZES[size],
                            visible ? 'translate-x-0 opacity-100' : '-translate-x-full opacity-0',
                        ),
                    !visible && 'pointer-events-none',
                    className,
                )}
            >
                {!hideHeader ? (
                    <>
                        {placement === 'center' ? (
                            <div className="mx-auto mt-2 h-1.5 w-10 shrink-0 rounded-full bg-line-strong sm:hidden" aria-hidden="true" />
                        ) : null}
                        <div
                            className={cn(
                                'flex shrink-0 items-start justify-between gap-4 border-b border-line px-5 py-4',
                                headerClassName,
                            )}
                        >
                            <div className="min-w-0">
                                <h2 id={titleId} className="text-[16px] font-semibold tracking-[-0.02em] text-ink">
                                    {title}
                                </h2>
                                {description ? (
                                    <p id={descriptionId} className="page-sub mt-1">
                                        {description}
                                    </p>
                                ) : null}
                            </div>
                            <div className="flex shrink-0 items-center gap-1">
                                {headerActions}
                                {closeButtonVisible ? (
                                    <button
                                        type="button"
                                        onClick={() => onCloseRef.current()}
                                        className="btn btn-quiet btn-icon btn-sm -mr-1 shrink-0"
                                        aria-label="Close"
                                    >
                                        <X size={16} weight="bold" aria-hidden="true" />
                                    </button>
                                ) : null}
                            </div>
                        </div>
                    </>
                ) : closeButtonVisible ? (
                    <button
                        type="button"
                        onClick={() => onCloseRef.current()}
                        className="btn btn-quiet btn-icon btn-sm absolute top-3 right-3 z-20"
                        aria-label="Close"
                    >
                        <X size={16} weight="bold" aria-hidden="true" />
                    </button>
                ) : null}

                {children !== null && children !== undefined ? (
                    <div
                        className={cn(
                            'min-h-0 flex-1 overflow-y-auto overscroll-contain',
                            !hideHeader && 'p-5',
                            bodyClassName,
                        )}
                    >
                        {children}
                    </div>
                ) : null}

                {footer ? (
                    <div
                        className={cn(
                            'shrink-0 border-t border-line bg-surface px-5 py-4 pb-[max(1rem,env(safe-area-inset-bottom))] sm:pb-4',
                            footerClassName,
                        )}
                    >
                        {footer}
                    </div>
                ) : null}
            </div>
        </div>,
        document.body,
    );
}
