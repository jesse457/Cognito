import { Head, Link } from '@inertiajs/react';
import { ArrowRight, CheckCircle, ClipboardText, Clock } from '@phosphor-icons/react';
import EmptyState from '@/components/ui/EmptyState';
import { cn, formatMoment } from '@/lib/utils';
import type { StudentAssignmentView } from '@/types';

interface AssignmentsProps {
    assignments: StudentAssignmentView[];
    stats: { total: number; submitted: number; graded: number };
}

export default function StudentAssignments({ assignments, stats }: AssignmentsProps) {
    return (
        <>
            <Head title="Assignments" />

            <header>
                <p className="eyebrow">My classroom</p>
                <h1 className="page-title mt-1.5">Assignments</h1>
                <p className="page-sub max-w-[72ch]">
                    Work set by your instructors for a class or a whole course. Submit an answer or a file, then see
                    your grade and feedback here.
                </p>
            </header>

            <div className="flex flex-wrap gap-2">
                <span className="chip chip-neutral">{stats.total} total</span>
                <span className="chip chip-brand">{stats.submitted} submitted</span>
                <span className="chip chip-live">{stats.graded} graded</span>
            </div>

            {assignments.length === 0 ? (
                <div className="card">
                    <EmptyState
                        title="No assignments yet"
                        body="When an instructor sets work for one of your classes or courses, it will show up here."
                    />
                </div>
            ) : (
                <ul className="flex flex-col gap-3">
                    {assignments.map((assignment) => {
                        const submission = assignment.submission;
                        const audience = assignment.audience ?? assignment.classroom ?? assignment.course ?? 'Course';

                        return (
                            <li key={assignment.id} className="card">
                                <Link href={assignment.url} className="flex flex-wrap items-center gap-4 p-4">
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
