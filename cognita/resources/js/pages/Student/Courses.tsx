import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowRight, Chalkboard, LockKey, PlayCircle, Plus } from '@phosphor-icons/react';
import CourseCover from '@/components/learning/CourseCover';
import { useEffect, useRef, useState } from 'react';
import Button from '@/components/ui/Button';
import EmptyState from '@/components/ui/EmptyState';
import FilterBar from '@/components/ui/FilterBar';
import FilterIndicators from '@/components/ui/FilterIndicators';
import ListToolbar from '@/components/ui/ListToolbar';
import PageHeader from '@/components/ui/PageHeader';
import Pagination from '@/components/ui/Pagination';
import Select from '@/components/ui/Select';
import { routes } from '@/lib/routes';
import { pluralize } from '@/lib/utils';
import type { Paginated, SharedProps, StudentCourseView } from '@/types';

/** Access filter values for the course list. */
type AccessFilter = 'all' | 'free' | 'paid';
/** Sort values for the course list. */
type CourseSort = 'title' | 'sections' | 'lessons';

/**
 * Shows the access or payment badge for a course.
 *
 * @param props.course - The course to label.
 * @returns The badge for the course status.
 */
function CourseBadge({ course }: { course: StudentCourseView }) {
    if (course.payment_status === 'pending') {
        return <span className="chip chip-brand">Payment pending</span>;
    }

    if (course.payment_status === 'unpaid') {
        return (
            <span className="chip chip-brand">
                <LockKey size={12} aria-hidden="true" />
                Payment due
            </span>
        );
    }

    if (course.enrolled && course.can_access) {
        return <span className="chip chip-live">Enrolled</span>;
    }

    if (course.enrolled) {
        return <span className="chip chip-brand">Payment pending</span>;
    }

    return course.is_paid ? (
        <span className="chip chip-neutral">
            <LockKey size={12} aria-hidden="true" />
            {course.price_label ?? 'Paid'}
        </span>
    ) : (
        <span className="chip chip-neutral">Free</span>
    );
}

/**
 * The student courses page.
 *
 * This page lists courses the student is studying first, with progress.
 * It also lists published courses the student has not joined. The student
 * can search, filter by access, and sort the course list.
 *
 * @param props.filters - The current search, access, and sort values.
 * @param props.explore - Paginated published courses the student has not joined.
 * @param props.mine - Paginated courses the student is enrolled in.
 * @returns The courses page.
 */
export default function StudentCourses({
    filters,
    explore,
    mine,
}: {
    filters: { q: string; access: AccessFilter; sort: CourseSort };
    explore: Paginated<StudentCourseView>;
    mine: Paginated<StudentCourseView>;
}) {
    const user = usePage<SharedProps>().props.auth.user;
    const [query, setQuery] = useState(filters.q);
    const [access, setAccess] = useState<AccessFilter>(filters.access);
    const [sort, setSort] = useState<CourseSort>(filters.sort);
    const firstSearch = useRef(true);
    const filtering = filters.q !== '' || filters.access !== 'all';

    function navigate(overrides: { q?: string; access?: AccessFilter; sort?: CourseSort } = {}): void {
        const nextQuery = (overrides.q ?? query).trim();
        const nextAccess = overrides.access ?? access;
        const nextSort = overrides.sort ?? sort;

        router.get(
            routes.student.courses,
            {
                q: nextQuery === '' ? undefined : nextQuery,
                access: nextAccess === 'all' ? undefined : nextAccess,
                sort: nextSort === 'title' ? undefined : nextSort,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    useEffect(() => {
        if (firstSearch.current) {
            firstSearch.current = false;
            return;
        }

        const timer = setTimeout(() => navigate({ q: query }), 350);

        return () => clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [query]);

    const activeCount = filters.access === 'all' ? 0 : 1;
    const activeIndicators =
        filters.access === 'all'
            ? []
            : [
                  {
                      id: 'access',
                      label: 'Access',
                      value: filters.access === 'free' ? 'Free' : 'Paid',
                      onRemove: () => {
                          setAccess('all');
                          navigate({ access: 'all' });
                      },
                  },
              ];

    function reset(): void {
        setQuery('');
        setAccess('all');
        setSort('title');
        router.get(routes.student.courses, {}, { preserveState: true, preserveScroll: true, replace: true });
    }

    return (
        <>
            <Head title="Courses" />

            <PageHeader
                eyebrow="My classroom"
                title="Courses"
                description="Your courses are listed first, with their progress. The rest of the catalogue is below. It includes free and paid courses you have not joined yet."
            />

            <section aria-labelledby="my-courses-heading" className="flex flex-col gap-3">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h2 id="my-courses-heading" className="section-title">Your courses</h2>
                        <p className="meta mt-0.5">
                            {mine.total === 0
                                ? 'Courses you teach or study will appear here.'
                                : `${pluralize(mine.total, 'course')} you are studying`}
                        </p>
                    </div>
                    {user?.role === 'instructor' ? (
                        <Link href={routes.instructor.courses} className="btn btn-primary btn-sm">
                            <Plus size={14} weight="bold" aria-hidden="true" />
                            Manage courses
                        </Link>
                    ) : null}
                </div>

                {mine.total === 0 ? (
                    <div className="card">
                        <EmptyState
                            title="No courses of your own yet"
                            body="Join a class with its key to study a course, or create one from the teaching dashboard."
                            action={
                                <Link href={routes.student.classrooms} className="btn btn-tonal btn-sm">
                                    <Chalkboard size={15} aria-hidden="true" />
                                    Go to my classes
                                </Link>
                            }
                        />
                    </div>
                ) : (
                    <div
                        className="-mx-1 flex snap-x snap-mandatory gap-3 overflow-x-auto px-1 pt-1 pb-3"
                        aria-label="Your courses, scroll horizontally"
                    >
                        {mine.data.map((course) => (
                            <article
                                key={course.id}
                                className="card group flex w-[268px] shrink-0 snap-start flex-col overflow-hidden transition hover:border-line-strong"
                            >
                                <Link
                                    href={routes.student.course(course.id)}
                                    className="relative flex h-28 items-center justify-center overflow-hidden border-b border-line bg-surface-sunken"
                                    aria-label={course.title}
                                >
                                    <CourseCover title={course.title} description={course.description} />
                                    <span
                                        className="absolute inset-0 bg-gradient-to-t from-ink/50 via-transparent to-transparent"
                                        aria-hidden="true"
                                    />
                                    <span className="absolute top-2 left-2">
                                        <CourseBadge course={course} />
                                    </span>
                                    <span className="absolute right-2 bottom-2 rounded-md bg-surface/85 px-2 py-0.5 text-[10.5px] font-medium text-ink">
                                        {pluralize(course.lessons_count, 'lesson')}
                                    </span>
                                </Link>

                                <div className="flex flex-1 flex-col gap-2 p-3.5">
                                    <Link
                                        href={routes.student.course(course.id)}
                                        className="line-clamp-2 text-[14px] leading-snug font-semibold text-ink group-hover:text-brand"
                                    >
                                        {course.title}
                                    </Link>

                                    <div className="flex flex-wrap items-center gap-x-3 gap-y-0.5 text-[11px] text-ink-muted">
                                        <span>{course.instructor ?? 'Instructor'}</span>
                                        <span>{pluralize(course.sections_count, 'section')}</span>
                                        {course.is_private ? <span>Private</span> : null}
                                        {course.price_label ? <span>{course.price_label}</span> : null}
                                    </div>

                                    <div className="mt-auto pt-1">
                                        <div className="flex items-center justify-between text-[11px] text-ink-muted">
                                            <span>Your progress</span>
                                            <span className="tabular">{course.progress.percent}%</span>
                                        </div>
                                        <div
                                            className="mt-1 h-1.5 overflow-hidden rounded-full bg-surface-sunken"
                                            role="progressbar"
                                            aria-label={`${course.title} progress`}
                                            aria-valuenow={course.progress.percent}
                                            aria-valuemin={0}
                                            aria-valuemax={100}
                                        >
                                            <div className="h-full rounded-full bg-brand" style={{ width: `${course.progress.percent}%` }} />
                                        </div>
                                    </div>

                                    <Link
                                        href={
                                            course.needs_payment
                                                ? routes.student.coursePayment(course.id)
                                                : course.next_lesson_id !== null
                                                  ? routes.student.lesson(course.next_lesson_id)
                                                  : routes.student.course(course.id)
                                        }
                                        className="btn btn-primary btn-sm mt-1 w-full justify-center"
                                    >
                                        {course.needs_payment ? (
                                            <LockKey size={14} aria-hidden="true" />
                                        ) : (
                                            <PlayCircle size={14} aria-hidden="true" />
                                        )}
                                        {course.needs_payment
                                            ? course.payment_status === 'pending'
                                                ? 'Payment pending'
                                                : 'Pay now'
                                            : course.progress.completed > 0
                                              ? 'Continue'
                                              : 'Start'}
                                    </Link>
                                </div>
                            </article>
                        ))}
                    </div>
                )}

                <Pagination paginator={mine} />
            </section>

            <section aria-labelledby="explore-heading" className="flex flex-col gap-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h2 id="explore-heading" className="section-title">Explore courses</h2>
                        <p className="meta mt-0.5">New courses are listed here. Courses you have joined are not listed here.</p>
                    </div>
                    <p className="meta" role="status" aria-live="polite">
                        {pluralize(explore.total, 'course')}
                    </p>
                </div>

                <ListToolbar
                    value={query}
                    onChange={setQuery}
                    placeholder="Search course, teacher or topic…"
                    ariaLabel="Search courses"
                    filters={
                        <FilterBar activeCount={activeCount} onReset={reset} align="end">
                            <label className="block">
                                <span className="label">Access</span>
                                <Select
                                    value={access}
                                    onChange={(value) => {
                                        const next = value as AccessFilter;
                                        setAccess(next);
                                        navigate({ access: next });
                                    }}
                                    options={[
                                        { value: 'all', label: 'All courses' },
                                        { value: 'free', label: 'Free' },
                                        { value: 'paid', label: 'Paid' },
                                    ]}
                                />
                            </label>

                            <label className="block">
                                <span className="label">Sort by</span>
                                <Select
                                    value={sort}
                                    onChange={(value) => {
                                        const next = value as CourseSort;
                                        setSort(next);
                                        navigate({ sort: next });
                                    }}
                                    options={[
                                        { value: 'title', label: 'Title' },
                                        { value: 'sections', label: 'Most sections' },
                                        { value: 'lessons', label: 'Most lessons' },
                                    ]}
                                />
                            </label>
                        </FilterBar>
                    }
                />

                <FilterIndicators indicators={activeIndicators} onClearAll={reset} />

                {explore.total === 0 ? (
                    <div className="card">
                        <EmptyState
                            title={filtering ? 'No courses match' : 'No more courses yet'}
                            body={filtering
                                ? 'Try another word, or clear the filter to see the whole catalogue.'
                                : 'There are no more published courses to show. New courses will appear here.'}
                            action={
                                filtering ? (
                                    <Button variant="outline" onClick={reset}>
                                        Clear filters
                                    </Button>
                                ) : undefined
                            }
                        />
                    </div>
                ) : (
                    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        {explore.data.map((course) => (
                            <Link
                                key={course.id}
                                href={routes.student.course(course.id)}
                                className="card group flex flex-col overflow-hidden transition hover:border-line-strong"
                            >
                                <div className="relative h-32 shrink-0 overflow-hidden border-b border-line bg-surface-sunken">
                                    <CourseCover title={course.title} description={course.description} />
                                    <span
                                        className="absolute inset-0 bg-gradient-to-t from-ink/40 via-transparent to-transparent"
                                        aria-hidden="true"
                                    />
                                    <span className="absolute top-2 right-2">
                                        <CourseBadge course={course} />
                                    </span>
                                </div>

                                <div className="flex flex-1 flex-col p-4">
                                    <h3 className="text-[15px] font-semibold tracking-[-0.01em] group-hover:text-brand">
                                        {course.title}
                                    </h3>
                                    <p className="mt-1 line-clamp-2 text-[13px] leading-relaxed text-ink-muted">
                                        {course.description ?? 'No description yet.'}
                                    </p>

                                    <div className="mt-auto flex items-end justify-between gap-3 pt-4">
                                        <div>
                                            <p className="meta">{course.instructor ?? 'Instructor'}</p>
                                            <p className="meta mt-0.5">
                                                {pluralize(course.sections_count, 'section')} ·{' '}
                                                {pluralize(course.lessons_count, 'lesson')}
                                            </p>
                                        </div>
                                        <span className="flex h-7 w-7 items-center justify-center rounded-full bg-surface-sunken text-ink-muted transition group-hover:bg-brand group-hover:text-white">
                                            <ArrowRight size={14} aria-hidden="true" />
                                        </span>
                                    </div>
                                </div>
                            </Link>
                        ))}
                    </div>
                )}

                <Pagination paginator={explore} />
            </section>
        </>
    );
}
