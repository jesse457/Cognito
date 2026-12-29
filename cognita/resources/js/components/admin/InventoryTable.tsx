import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import EmptyState from '@/components/ui/EmptyState';
import ListToolbar from '@/components/ui/ListToolbar';
import PageHeader from '@/components/ui/PageHeader';
import Pagination from '@/components/ui/Pagination';
import type { Paginated } from '@/types';

/**
 * One column in the inventory table.
 *
 * @property header - The column heading shown in the table header row.
 * @property cell - Returns the content of the cell for one row.
 * @property numeric - When true, numbers in this column are shown in tabular figures.
 */
export interface InventoryColumn<T> {
    header: string;
    cell: (row: T) => ReactNode;
    numeric?: boolean;
}

/**
 * A read only table of courses or classes for the administrator inventory pages.
 *
 * Courses and classes use the same columns, so both pages use this table.
 * Search is sent to the server so it covers the whole inventory, not only the
 * current page.
 *
 * @param props - Table title, subtitle, rows, columns, and empty state text.
 * @param props.title - The page heading. The card heading and search placeholder are derived from it.
 * @param props.subtitle - The text shown under the page heading.
 * @param props.count - The count text shown in the card header. The caller formats this text, including plural forms.
 * @param props.paginator - Paginated rows and pagination metadata.
 * @param props.initialQuery - The search query applied by the server.
 * @param props.searchUrl - The inventory route that receives the search query.
 * @param props.columns - The columns shown in the table.
 * @param props.emptyTitle - The title shown when there are no rows and no search is active.
 * @param props.emptyBody - The body text shown when there are no rows and no search is active.
 * @returns The page heading and the table card.
 */
export default function InventoryTable<T extends { id: number }>({
    title,
    subtitle,
    count,
    paginator,
    initialQuery,
    searchUrl,
    columns,
    emptyTitle,
    emptyBody,
}: {
    title: string;
    subtitle: string;
    count: string;
    paginator: Paginated<T>;
    initialQuery: string;
    searchUrl: string;
    columns: InventoryColumn<T>[];
    emptyTitle: string;
    emptyBody: string;
}) {
    const [query, setQuery] = useState(initialQuery);
    const firstSearch = useRef(true);
    const rows = paginator.data;
    const filtering = initialQuery.trim() !== '';

    useEffect(() => {
        if (firstSearch.current) {
            firstSearch.current = false;
            return;
        }

        const timer = setTimeout(() => {
            const term = query.trim();

            router.get(searchUrl, term === '' ? {} : { q: term }, {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            });
        }, 350);

        return () => clearTimeout(timer);
    }, [query, searchUrl]);

    return (
        <>
            <PageHeader eyebrow="Administration" title={title} description={subtitle} />

            <ListToolbar
                value={query}
                onChange={setQuery}
                placeholder={`Search ${title.toLowerCase()}…`}
                ariaLabel={`Search ${title.toLowerCase()}`}
            />

            <div className="card">
                <div className="card-head">
                    <h2 className="section-title">All {title.toLowerCase()}</h2>
                    <span className="chip chip-neutral" role="status" aria-live="polite">
                        {count}
                    </span>
                </div>

                {rows.length === 0 ? (
                    <EmptyState
                        title={filtering ? 'No results were found for that search.' : emptyTitle}
                        body={filtering ? 'Try another word, or clear the search box.' : emptyBody}
                    />
                ) : (
                    <>
                        <div className="table-wrap hidden sm:block">
                            <table className="table">
                                <thead>
                                    <tr>
                                        {columns.map((column) => (
                                            <th key={column.header} className="th">
                                                {column.header}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {rows.map((row) => (
                                        <tr key={row.id} className="row-hover">
                                            {columns.map((column) => (
                                                <td
                                                    key={column.header}
                                                    className={column.numeric ? 'td tabular' : 'td'}
                                                >
                                                    {column.cell(row)}
                                                </td>
                                            ))}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <ul className="divide-y divide-line sm:hidden">
                            {rows.map((row) => (
                                <li key={row.id} className="px-4 py-3.5">
                                    <dl className="flex flex-col gap-2.5 text-[12.5px]">
                                        {columns.map((column, index) => (
                                            <div
                                                key={column.header}
                                                className={index === 0 ? undefined : 'flex items-start justify-between gap-3'}
                                            >
                                                {index === 0 ? (
                                                    column.cell(row)
                                                ) : (
                                                    <>
                                                        <dt className="shrink-0 text-ink-soft">{column.header}</dt>
                                                        <dd className={column.numeric ? 'text-right font-medium text-ink tabular' : 'min-w-0 text-right text-ink'}>
                                                            {column.cell(row)}
                                                        </dd>
                                                    </>
                                                )}
                                            </div>
                                        ))}
                                    </dl>
                                </li>
                            ))}
                        </ul>
                        <Pagination paginator={paginator} />
                    </>
                )}
            </div>
        </>
    );
}
