import { useMemo, useState } from 'react';
import type { ReactNode } from 'react';
import EmptyState from '@/components/ui/EmptyState';
import SearchInput from '@/components/ui/SearchInput';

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
 * When searchText is provided, the table shows a search box and filters the
 * rows by the text that searchText returns for each row.
 *
 * @param props - Table title, subtitle, rows, columns, and empty state text.
 * @param props.title - The page heading. The card heading and search placeholder are derived from it.
 * @param props.subtitle - The text shown under the page heading.
 * @param props.count - The count text shown in the card header. The caller formats this text, including plural forms.
 * @param props.rows - The rows shown in the table.
 * @param props.columns - The columns shown in the table.
 * @param props.emptyTitle - The title shown when there are no rows and no search is active.
 * @param props.emptyBody - The body text shown when there are no rows and no search is active.
 * @param props.searchText - Returns the text that a row is searched by. When omitted, no search box is shown and the rows are not filtered.
 * @returns The page heading and the table card.
 */
export default function InventoryTable<T extends { id: number }>({
    title,
    subtitle,
    count,
    rows,
    columns,
    emptyTitle,
    emptyBody,
    searchText,
}: {
    title: string;
    subtitle: string;
    count: string;
    rows: T[];
    columns: InventoryColumn<T>[];
    emptyTitle: string;
    emptyBody: string;
    searchText?: (row: T) => string;
}) {
    const [query, setQuery] = useState('');

    const visible = useMemo(() => {
        const needle = query.trim().toLowerCase();

        if (needle === '' || searchText === undefined) {
            return rows;
        }

        return rows.filter((row) => searchText(row).toLowerCase().includes(needle));
    }, [query, rows, searchText]);

    const filtering = query.trim() !== '';

    return (
        <>
            <header>
                <h1 className="page-title">{title}</h1>
                <p className="page-sub">{subtitle}</p>
            </header>

            <div className="card">
                <div className="card-head">
                    <h2 className="section-title">All {title.toLowerCase()}</h2>
                    <span className="chip chip-neutral">
                        {filtering ? `${visible.length} of ${rows.length}` : count}
                    </span>
                </div>

                {searchText !== undefined ? (
                    <div className="border-b border-line px-4 py-3">
                        <SearchInput
                            className="sm:w-72"
                            value={query}
                            onChange={setQuery}
                            placeholder={`Search ${title.toLowerCase()}`}
                            ariaLabel={`Search ${title.toLowerCase()}`}
                        />
                    </div>
                ) : null}

                {visible.length === 0 ? (
                    <EmptyState
                        title={filtering ? 'No results were found for that search.' : emptyTitle}
                        body={filtering ? 'Try another word, or clear the search box.' : emptyBody}
                    />
                ) : (
                    <div className="table-wrap">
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
                                {visible.map((row) => (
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
                )}
            </div>
        </>
    );
}
