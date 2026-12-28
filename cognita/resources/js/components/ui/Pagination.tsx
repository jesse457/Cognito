import { Link } from '@inertiajs/react';
import { CaretLeft, CaretRight } from '@phosphor-icons/react';
import type { Paginated } from '@/types';

/**
 * Pagination links for a paginated list.
 *
 * Desktop shows numbered page links and the item range. Phones use a compact
 * previous / page count / next row so the controls stay easy to tap without
 * wrapping or crowding the card.
 *
 * @param props - The paginator data from the server and an optional landmark label.
 * @param props.paginator - Pagination state, links, and the item range and total.
 * @param props.ariaLabel - Accessible label for the navigation landmark.
 * @returns The pagination navigation, or null when there is only one page.
 */
export default function Pagination({
    paginator,
    ariaLabel = 'Pagination',
}: {
    paginator: Paginated<unknown>;
    ariaLabel?: string;
}) {
    if (paginator.last_page <= 1) {
        return null;
    }

    const previous = paginator.links.find((link) => link.label.includes('&laquo;'));
    const next = paginator.links.find((link) => link.label.includes('&raquo;'));
    const links = paginator.links.filter((link) => link !== previous && link !== next);

    return (
        <nav className="flex items-center gap-1.5 border-t border-line px-4 py-2.5" aria-label={ariaLabel}>
            {previous?.url ? (
                <Link
                    href={previous.url}
                    preserveScroll
                    className="btn btn-quiet btn-sm min-h-9 min-w-9 px-0 sm:px-3"
                    aria-label="Previous page"
                >
                    <CaretLeft size={15} weight="bold" aria-hidden="true" />
                    <span className="sr-only sm:not-sr-only">Previous</span>
                </Link>
            ) : (
                <span
                    className="btn btn-quiet btn-sm min-h-9 min-w-9 px-0 opacity-40 sm:px-3"
                    aria-hidden="true"
                >
                    <CaretLeft size={15} weight="bold" />
                    <span className="sr-only sm:not-sr-only">Previous</span>
                </span>
            )}

            <div className="hidden items-center gap-1.5 sm:flex">
                {links.map((link, index) =>
                    link.url === null ? (
                        <span
                            key={`${link.label}-${index}`}
                            className="rounded-md px-2 text-[13px] text-ink-soft"
                        >
                            {link.label}
                        </span>
                    ) : (
                        <Link
                            key={`${link.label}-${index}`}
                            href={link.url}
                            preserveScroll
                            className={link.active ? 'btn btn-tonal btn-sm' : 'btn btn-quiet btn-sm'}
                            aria-current={link.active ? 'page' : undefined}
                        >
                            {link.label}
                        </Link>
                    ),
                )}
            </div>

            <span className="flex-1 text-center text-[12px] font-medium text-ink-muted tabular sm:hidden">
                Page {paginator.current_page} of {paginator.last_page}
            </span>

            {next?.url ? (
                <Link
                    href={next.url}
                    preserveScroll
                    className="btn btn-quiet btn-sm min-h-9 min-w-9 px-0 sm:px-3"
                    aria-label="Next page"
                >
                    <span className="sr-only sm:not-sr-only">Next</span>
                    <CaretRight size={15} weight="bold" aria-hidden="true" />
                </Link>
            ) : (
                <span
                    className="btn btn-quiet btn-sm min-h-9 min-w-9 px-0 opacity-40 sm:px-3"
                    aria-hidden="true"
                >
                    <span className="sr-only sm:not-sr-only">Next</span>
                    <CaretRight size={15} weight="bold" />
                </span>
            )}

            <span className="ml-auto hidden text-[12px] text-ink-muted tabular sm:inline">
                {paginator.from ?? 0}–{paginator.to ?? 0} of {paginator.total}
            </span>
        </nav>
    );
}
