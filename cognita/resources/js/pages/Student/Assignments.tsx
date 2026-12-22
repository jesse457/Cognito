import { Head, Link } from '@inertiajs/react';
import { ArrowRight, CheckCircle, ClipboardText, Clock } from '@phosphor-icons/react';
import { useMemo, useState } from 'react';
import EmptyState from '@/components/ui/EmptyState';
import ListToolbar from '@/components/ui/ListToolbar';
import PageHeader from '@/components/ui/PageHeader';
import { cn, formatMoment, pluralize } from '@/lib/utils';
import type { StudentAssignmentView } from '@/types';
import { routes } from '@/lib/routes';

/**
 * Props for the student assignments page.
 *
 * @property assignments - Assignments set for the student's classes and courses.
 * @property stats - Totals for assignments, submissions, and graded assignments.
 */
interface AssignmentsProps {
    assignments: StudentAssignmentView[];
    stats: { total: number; submitted: number; graded: number };
}

/**
 * The student assignments page.
 *
 * This page lists assignments set by instructors for the student's
 * classes and courses, with submission status and due dates.
 *
 * @param props.assignments - Assignments set for the student's classes and courses.
 * @param props.stats - Totals for assignments, submissions, and graded assignments.
 * @returns The assignments list page.
 */
export default function StudentAssignments({ assignments, stats }: AssignmentsProps) {
    const [query, setQuery] = useState('');

    const visible = useMemo(() => {
        const needle = query.trim().toLowerCase();

        if (needle === '') {
            return assignments;
        }

        return assignments.filter((assignment) => {
            const audience = assignment.audience ?? assignment.classroom ?? assignment.course ?? 'Course';
            const haystack = `${assignment.title} ${assignment.description ?? ''} ${audience}`.toLowerCase();

            return haystack.includes(needle);
        });
    }, [assignments, query]);

    return (
        <>
            <Head title="Assignments" />

            <PageHeader
                eyebrow="My classroom"
                title="Assignments"
                description="This page lists work set by your instructors for a class or a whole course. Submit an answer or a file, then see your grade and feedback here."
            />

            <div className="flex flex-wrap items-center gap-2">
                <span className="chip chip-neutral">{stats.total} total</span>
                <span className="chip chip-brand">{stats.submitted} submitted</span>
                <span className="chip chip-live">{stats.graded} graded</span>
                {query.trim() !== '' ? (
                    <p className="meta ml-auto" role="status" aria-live="polite">
                        Showing {visible.length} of {pluralize(assignments.length, 'assignment')}
                    </p>
                ) : null}
            </div>

            {assignments.length > 0 ? (
                <ListToolbar
                    value={query}
                    onChange={setQuery}
                    placeholder="Search assignments…"
                    ariaLabel="Search assignments"
                />
            ) : null}

            {assignments.length === 0 ? (
                <div className="card">
                    <EmptyState
                        title="No assignments yet"
                        body="When an instructor sets work for one of your classes or courses, it will show up here."
                    />
                </div>
            ) : visible.length === 0 ? (
                <div className="card">
                    <EmptyState
                        title="No assignments match"
                        body="Try another word, or clear the search to see every assignment."
                        action={
                            <button type="button" className="btn btn-outline" onClick={() => setQuery('')}>
                                Clear search
                            </button>
                        }
                    />
                </div>
            ) : (
                <ul className="flex flex-col gap-3">
                    {visible.map((assignment) => {
                        const submission = assignment.submission;
                        const audience = assignment.audience ?? assignment.classroom ?? assignment.course ?? 'Course';

                        return (
                            <li key={assignment.id} className="card">
                                <Link href={routes.student.assignment(assignment.id)} className="flex flex-wrap items-center gap-4 p-4">
                                    <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand-soft text-brand">
                                        {submission?.status === 'graded' ? (
                                            <CheckCircle size={19} weight="fill" aria-hidden="true" />
                                        ) : (
                                            <ClipboardText size={19} aria-hidden="true" />
                                        )}
                                    </span>
                                    <div className="min-w-0 flex-1">
                                        <p className="text-[14px] font-semibold tracking-[-0.01em]">{assignment.title}</p>
                                        <p className="meta mt-0.5">{audience}</p>
                                        {assignment.description ? (
                                            <p className="mt-1.5 line-clamp-2 max-w-[75ch] text-[12.5px] leading-relaxed text-ink-muted">
                                                {assignment.description}
                                            </p>
                                        ) : null}
                                    </div>
                                    <div className="flex shrink-0 flex-col items-end gap-1.5">
                                        <span
                                            className={cn(
                                                'chip',
                                                submission?.status === 'graded'
                                                    ? 'chip-live'
                                                    : submission
                                                      ? 'chip-brand'
                                                      : assignment.overdue
                                                        ? 'chip-danger'
                                                        : 'chip-neutral',
                                            )}
                                        >
                                            {submission?.status === 'graded'
                                                ? `Graded · ${submission.grade}/${assignment.max_points}`
                                                : submission
                                                  ? 'Submitted'
                                                  : assignment.overdue
                                                    ? 'Overdue'
                                                    : 'To do'}
                                        </span>
                                        <span className="meta flex items-center gap-1">
                                            {assignment.due_at ? (
                                                <>
                                                    <Clock size={12} aria-hidden="true" />
                                                    Due {formatMoment(assignment.due_at)}
                                                </>
                                            ) : (
                                                'No due date'
                                            )}
                                        </span>
                                        <span className="flex items-center gap-1 text-[11.5px] font-medium text-brand">
                                            Open
                                            <ArrowRight size={13} aria-hidden="true" />
                                        </span>
                                    </div>
                                </Link>
                            </li>
                        );
                    })}
                </ul>
            )}
        </>
    );
}
