import { Link } from '@inertiajs/react';
import type { Paginated } from '@/types';

/**
 * Pagination links for a paginated list.
 *
 * The previous and next links from the server are not shown. The range of
 * items shown and the total item count are shown at the right.
 *
 * @param props - The paginator data from the server.
 * @param props.paginator - Pagination state, links, and the item range and total.
 * @returns The pagination navigation, or null when there is only one page.
 */
export default function Pagination({ paginator }: { paginator: Paginated<unknown> }) {
    if (paginator.last_page <= 1) {
        return null;
    }

    const links = paginator.links.filter((link) => !link.label.includes('&laquo;') && !link.label.includes('&raquo;'));

    return (
        <nav className="flex flex-wrap items-center gap-1.5 border-t border-line px-4 py-2.5" aria-label="Pagination">
            {links.map((link) =>
                link.url === null ? (
                    <span key={link.label} className="rounded-md px-3 py-1.5 text-[13px] text-ink-soft">
                        {link.label}
                    </span>
                ) : (
                    <Link
                        key={link.label}
                        href={link.url}
                        preserveScroll
                        className={link.active ? 'btn btn-tonal btn-sm' : 'btn btn-quiet btn-sm'}
                        aria-current={link.active ? 'page' : undefined}
                    >
                        {link.label}
                    </Link>
                ),
            )}
            <span className="ml-auto text-[12px] text-ink-muted tabular">
                {paginator.from ?? 0}–{paginator.to ?? 0} of {paginator.total}
            </span>
        </nav>
    );
}
