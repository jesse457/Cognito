import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowRight,
    FilePdf,
} from '@phosphor-icons/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import Button from '@/components/ui/Button';
import EmptyState from '@/components/ui/EmptyState';
import SearchInput from '@/components/ui/SearchInput';
import { routes } from '@/lib/routes';
import { pluralize } from '@/lib/utils';

/**
 * A PDF file shown in the student materials library.
 *
 * @property id - The file ID.
 * @property name - The file name.
 * @property pages - The number of pages in the PDF.
 * @property size - The file size formatted for display.
 * @property classroom - The class name the file belongs to.
 * @property classroom_id - The class ID the file belongs to.
 * @property course - The course name, or null if the class has no course.
 * @property added - The date the file was added, formatted for display.
 */
interface Material {
    id: number;
    name: string;
    pages: number;
    size: string;
    classroom: string;
    classroom_id: number;
    course: string | null;
    added: string;
}

/**
 * Props for the student materials page.
 *
 * @property filters - The current search text.
 * @property stats - Totals for files, classes, pages, and size.
 * @property documents - PDF files shown in the library.
 */
interface MaterialsPageProps {
    filters: { q: string };
    stats: { documents: number; classes: number; pages: number; size: string };
    documents: Material[];
}

/**
 * The student materials page.
 *
 * This page lists PDF files attached to classes the student has joined,
 * grouped by class. It uses the same library as the live board.
 *
 * @param props.filters - The current search text.
 * @param props.stats - Totals for files, classes, pages, and size.
 * @param props.documents - PDF files shown in the library.
 * @returns The materials library page.
 */
export default function StudentMaterials({ filters, stats, documents }: MaterialsPageProps) {
    const [q, setQ] = useState(filters.q);

    const grouped = documents.reduce<Record<number, { name: string; course: string | null; classroom_id: number; items: Material[] }>>(
        (groups, document) => {
            groups[document.classroom_id] ??= {
                name: document.classroom,
                course: document.course,
                classroom_id: document.classroom_id,
                items: [],
            };
            groups[document.classroom_id].items.push(document);

            return groups;
        },
        {},
    );

    function submit(event: FormEvent): void {
        event.preventDefault();
        router.get(
            routes.student.materials,
            q.trim() === '' ? {} : { q: q.trim() },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    return (
        <>
            <Head title="Materials" />

            <header>
                <h1 className="page-title">Materials</h1>
                <p className="page-sub">
                    This page lists every PDF attached to a class you joined. It is the same library that the live
                    board presents. You can read these PDFs between calls.
                </p>
            </header>

            <form onSubmit={submit} className="card flex flex-col gap-3 p-4 sm:flex-row sm:items-end">
                <SearchInput
                    className="flex-1"
                    label="Search materials"
                    value={q}
                    onChange={setQ}
                    placeholder="File name"
                    ariaLabel="Search materials by file name"
                />
                <div className="flex gap-2">
                    <Button type="submit" variant="primary">
                        Search
                    </Button>
                    {filters.q !== '' ? (
                        <Button
                            type="button"
                            variant="quiet"
                            onClick={() => {
                                setQ('');
                                router.get(
                                    routes.student.materials,
                                    {},
                                    { preserveState: true, preserveScroll: true, replace: true },
                                );
                            }}
                        >
                            Clear
                        </Button>
                    ) : null}
                </div>
            </form>

            <section aria-labelledby="library-heading" className="flex flex-col gap-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h2 id="library-heading" className="section-title">
                        {filters.q === '' ? 'Your library' : `Results for “${filters.q}”`}
                    </h2>
                    <p className="meta">{pluralize(documents.length, 'file')} across {pluralize(Object.keys(grouped).length, 'class')}.</p>
                </div>

                {documents.length === 0 ? (
                    <div className="card">
                        <EmptyState
                            title={filters.q === '' ? 'No materials yet' : 'No files match that search'}
                            body={
                                filters.q === ''
                                    ? 'When an instructor adds a PDF to a class board, it is kept in that class library and appears here.'
                                    : 'Try a shorter file name, or clear the search to see the whole library.'
                            }
                            action={
                                filters.q === '' ? (
                                    <Link href={routes.student.classrooms} className="btn btn-outline">
                                        Open my classes
                                    </Link>
                                ) : undefined
                            }
                        />
                    </div>
                ) : (
                    <div className="flex flex-col gap-5">
                        {Object.entries(grouped).map(([id, group]) => (
                            <section key={id} className="card" aria-label={`Materials for ${group.name}`}>
                                <div className="card-head">
                                    <div className="min-w-0">
                                        <h3 className="truncate text-[14px] font-semibold tracking-[-0.01em]">
                                            <Link href={routes.student.classroom(group.classroom_id)} className="hover:text-brand">
                                                {group.name}
                                            </Link>
                                        </h3>
                                        <p className="meta mt-0.5 truncate">{group.course ?? 'Class'}</p>
                                    </div>
                                    <Link href={routes.student.classroom(group.classroom_id)} className="btn btn-quiet btn-sm shrink-0">
                                        Open class
                                        <ArrowRight size={13} weight="bold" aria-hidden="true" />
                                    </Link>
                                </div>

                                <ul className="divide-y divide-line">
                                    {group.items.map((document) => (
                                        <li key={document.id} className="flex items-center gap-3 px-4 py-2.5">
                                            <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-danger-soft text-danger">
                                                <FilePdf size={16} aria-hidden="true" />
                                            </span>
                                            <div className="min-w-0 flex-1">
                                                <a
                                                    href={routes.boardDocumentShow(document.classroom_id, document.id)}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    className="block truncate text-sm font-medium text-ink hover:text-brand"
                                                >
                                                    {document.name}
                                                </a>
                                                <p className="text-xs text-ink-muted">
                                                    {pluralize(document.pages, 'page')} · {document.size} · added{' '}
                                                    {document.added}
                                                </p>
                                            </div>
                                            <a
                                                href={routes.boardDocumentShow(document.classroom_id, document.id)}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="btn btn-outline btn-sm shrink-0"
                                            >
                                                Open PDF
                                            </a>
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        ))}
                    </div>
                )}
            </section>
        </>
    );
}
