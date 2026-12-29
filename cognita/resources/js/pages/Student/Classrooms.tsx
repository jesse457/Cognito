import { Head, Link, router } from "@inertiajs/react";
import {
    ArrowRight,
    Broadcast,
    CalendarCheck,
    ChalkboardTeacher,
    FilePdf,
    Key,
    LockSimple,
    Microphone,
    Users,
} from "@phosphor-icons/react";
import { useEffect, useRef, useState } from "react";
import type { FormEvent } from "react";
import Button from "@/components/ui/Button";
import EmptyState from "@/components/ui/EmptyState";
import KeyChip from "@/components/ui/KeyChip";
import FilterBar from "@/components/ui/FilterBar";
import FilterIndicators from "@/components/ui/FilterIndicators";
import ListToolbar from "@/components/ui/ListToolbar";
import PageHeader from "@/components/ui/PageHeader";
import Pagination from "@/components/ui/Pagination";
import Select from "@/components/ui/Select";
import Stat from "@/components/ui/Stat";
import LiveChip from "@/components/ui/LiveChip";
import { routes } from "@/lib/routes";
import { cn, pluralize } from "@/lib/utils";
import type { Paginated, PaymentState } from "@/types";
import Modal from "@/components/ui/Modal";
import { Field } from "@/components/ui/Field";
import { useForm } from "@inertiajs/react";

/**
 * A class shown in the student classes table.
 *
 * @property id - The class ID.
 * @property name - The class name.
 * @property join_code - The class key.
 * @property course - The course name, or null if the class has no course.
 * @property instructor - The instructor name, or null if unavailable.
 * @property members - The number of students in the class.
 * @property live - Whether a call is currently open for the class.
 * @property is_member - Whether the student is a member of the class.
 * @property last_attended - The date the student last attended, formatted for display.
 * @property sessions - The number of calls joined.
 * @property time_in_class - Total time in class, formatted for display.
 * @property days - The number of days attended.
 * @property materials - The number of files attached to the class.
 * @property payment - Payment state for this class.
 */
interface ClassroomCard {
    id: number;
    name: string;
    join_code: string;
    course: string | null;
    instructor: string | null;
    members: number;
    live: boolean;
    is_member: boolean;
    last_attended: string;
    sessions: number;
    time_in_class: string;
    days: number;
    materials: number;
    payment: PaymentState;
}

/**
 * Props for the student classes page.
 *
 * @property filters - The current search text, course, and live filters.
 * @property stats - Totals for classes, courses, live classes, and files.
 * @property courses - Courses the student can filter by.
 * @property classrooms - Classes shown in the table.
 */
interface ClassroomsPageProps {
    filters: { q: string; course: number | null; live: boolean };
    stats: {
        classes: number;
        courses: number;
        live: number;
        materials: number;
    };
    courses: Array<{ id: number; title: string; classes: number }>;
    classrooms: Paginated<ClassroomCard>;
}

/**
 * The student classes page.
 *
 * This page lists classes the student has joined with a class key. The
 * student can search and filter the list, open a class, join a live call,
 * or join a class with a key.
 *
 * @param props.filters - The current search text, course, and live filters.
 * @param props.stats - Totals shown above the table.
 * @param props.courses - Courses the student can filter by.
 * @param props.classrooms - Classes shown in the table.
 * @returns The classes list page.
 */
export default function StudentClassrooms({
    filters,
    stats,
    courses,
    classrooms,
}: ClassroomsPageProps) {
    const [q, setQ] = useState(filters.q);
    const [course, setCourse] = useState(
        filters.course === null ? "" : String(filters.course),
    );
    const [live, setLive] = useState(filters.live);
    const [joinClass, setJoinClass] = useState(false);
    const form = useForm({ key: "" });
    const errors = form.errors;

    function join(event: FormEvent): void {
        event.preventDefault();

        form.transform((data) => ({ key: data.key.trim().toUpperCase() }));
        form.post(routes.join);
    }
    function navigate(
        overrides: { q?: string; course?: string; live?: boolean } = {},
    ): void {
        const nextQ = overrides.q ?? q;
        const nextCourse = overrides.course ?? course;
        const nextLive = overrides.live ?? live;

        router.get(
            routes.student.classrooms,
            {
                q: nextQ.trim() === "" ? undefined : nextQ.trim(),
                course: nextCourse === "" ? undefined : nextCourse,
                live: nextLive ? 1 : undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    // Text search updates after a short delay. The course select and live
    // toggle navigate immediately. A submit button for text search only
    // would make the same filter bar behave in two different ways.
    const firstSearch = useRef(true);

    useEffect(() => {
        if (firstSearch.current) {
            firstSearch.current = false;
            return;
        }

        const timer = setTimeout(() => navigate({ q }), 400);

        return () => clearTimeout(timer);
        // navigate reads the latest filter state from this render.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [q]);

    function reset(): void {
        setQ("");
        setCourse("");
        setLive(false);
        router.get(
            routes.student.classrooms,
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    const filtering =
        filters.q !== "" || filters.course !== null || filters.live;
    const activeCount = (filters.course !== null ? 1 : 0) + (filters.live ? 1 : 0);
    const selectedCourse = courses.find((option) => option.id === filters.course) ?? null;
    const activeIndicators = [
        ...(selectedCourse === null
            ? []
            : [
                  {
                      id: "course",
                      label: "Course",
                      value: selectedCourse.title,
                      onRemove: () => {
                          setCourse("");
                          navigate({ course: "" });
                      },
                  },
              ]),
        ...(filters.live
            ? [
                  {
                      id: "live",
                      label: "Status",
                      value: "Live only",
                      onRemove: () => {
                          setLive(false);
                          navigate({ live: false });
                      },
                  },
              ]
            : []),
    ];

    return (
        <>
            <Head title="My classes" />

            <PageHeader
                eyebrow="My classroom"
                title="My classes"
                description="Search the classes you joined with a key. Open a class to see its attendance and materials, or open a live room."
                actions={
                    <Button variant="primary" onClick={() => setJoinClass(true)}>
                        <Key size={15} weight="bold" aria-hidden="true" />
                        Join with key
                    </Button>
                }
            />

            <ListToolbar
                value={q}
                onChange={setQ}
                placeholder="Search class, course, instructor or key…"
                ariaLabel="Search classes"
                filters={
                    <FilterBar activeCount={activeCount} onReset={reset} align="end">
                        <label className="block">
                            <span className="label">Course</span>
                            <Select
                                value={course}
                                ariaLabel="Course"
                                onChange={(next) => {
                                    setCourse(next);
                                    navigate({ course: next });
                                }}
                                options={[
                                    { value: "", label: "All courses" },
                                    ...courses.map((option) => ({
                                        value: String(option.id),
                                        label: option.title,
                                    })),
                                ]}
                            />
                        </label>

                        <label className="block">
                            <span className="label">Status</span>
                            <Select
                                value={live ? "live" : "all"}
                                ariaLabel="Status"
                                onChange={(next) => {
                                    const nextLive = next === "live";
                                    setLive(nextLive);
                                    navigate({ live: nextLive });
                                }}
                                options={[
                                    { value: "all", label: "All classes" },
                                    { value: "live", label: "Live only" },
                                ]}
                            />
                        </label>
                    </FilterBar>
                }
            />

            <FilterIndicators indicators={activeIndicators} onClearAll={reset} />

            <section className="card" aria-labelledby="class-list-heading">
                <div className="card-head">
                    <div>
                        <h2 id="class-list-heading" className="section-title">
                            {filtering
                                ? `${pluralize(classrooms.total, "match")}`
                                : "All your classes"}
                        </h2>
                        <p className="meta mt-0.5" role="status" aria-live="polite">
                            {filtering
                                ? `Showing ${classrooms.total} of ${pluralize(stats.classes, "class")}.`
                                : "Each class is one group call and one board."}
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        {stats.live > 0 ? (
                            <span className="chip chip-live">{pluralize(stats.live, "live")}</span>
                        ) : null}
                        <span className="chip chip-neutral" role="status" aria-live="polite">
                            {pluralize(classrooms.total, "class")}
                        </span>
                    </div>
                </div>

                {classrooms.total === 0 ? (
                    <EmptyState
                        title={
                            filtering
                                ? "No classes match those filters"
                                : "No classes yet"
                        }
                        body={
                            filtering
                                ? "Try a different search term or course, or turn off the live filter."
                                : "You only need the key from your instructor. Type it on the overview page and the class appears here."
                        }
                        action={
                            filtering ? (
                                <Button variant="outline" onClick={reset}>
                                    Clear filters
                                </Button>
                            ) : (
                                <Link
                                    href={routes.student.home}
                                    className="btn btn-primary"
                                >
                                    Join a class
                                </Link>
                            )
                        }
                    />
                ) : (
                    <>
                    <div className="table-wrap hidden sm:block">
                        <table className="table">
                            <thead>
                                <tr>
                                    <th className="th">Class</th>
                                    <th className="th">Instructor</th>
                                    <th className="th text-right">Sessions</th>
                                    <th className="th text-right">Time</th>
                                    <th className="th text-right">Files</th>
                                    <th className="th">Last attended</th>
                                    <th className="th">Key</th>
                                    <th className="th text-right">
                                        <span className="sr-only">Actions</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {classrooms.data.map((classroom) => (
                                    <tr
                                        key={classroom.id}
                                        className={cn(
                                            "row-hover",
                                            classroom.live && "bg-live/5",
                                        )}
                                    >
                                        <td className="td">
                                            <span className="flex items-center gap-2">
                                                <Link
                                                    href={routes.student.classroom(classroom.id)}
                                                    className="text-[13.5px] font-semibold tracking-[-0.01em] hover:text-brand"
                                                >
                                                    {classroom.name}
                                                </Link>
                                                {classroom.live ? <LiveChip label="Live" /> : null}
                                                {classroom.payment.required &&
                                                !classroom.payment.can_access ? (
                                                    <span className="chip chip-brand">
                                                        <LockSimple size={12} aria-hidden="true" />
                                                        {classroom.payment.price_label}
                                                    </span>
                                                ) : null}
                                            </span>
                                            <span className="meta mt-0.5 block">
                                                {classroom.course ?? "Class"} · {pluralize(classroom.members, "member")}
                                            </span>
                                        </td>
                                        <td className="td text-ink-muted">
                                            {classroom.instructor ?? "Instructor"}
                                        </td>
                                        <td className="td text-right font-medium tabular-nums">
                                            {classroom.sessions}
                                        </td>
                                        <td className="td text-right font-medium tabular-nums">
                                            {classroom.time_in_class}
                                        </td>
                                        <td className="td text-right font-medium tabular-nums">
                                            {classroom.materials}
                                        </td>
                                        <td className="td whitespace-nowrap text-ink-muted">
                                            {classroom.last_attended}
                                        </td>
                                        <td className="td">
                                            <KeyChip code={classroom.join_code} compact />
                                        </td>
                                        <td className="td">
                                            <div className="flex items-center justify-end gap-2 whitespace-nowrap">
                                                {classroom.is_member ? (
                                                    <Link href={routes.student.classroom(classroom.id)} className="btn btn-outline btn-sm">
                                                        Open class
                                                        <ArrowRight size={13} weight="bold" aria-hidden="true" />
                                                    </Link>
                                                ) : (
                                                    <button
                                                        type="button"
                                                        className="btn btn-outline btn-sm"
                                                        onClick={() => setJoinClass(true)}
                                                    >
                                                        Join class
                                                    </button>
                                                )}
                                                {(classroom.live ||
                                                    (classroom.payment.required && !classroom.payment.can_access)) ? (
                                                    <Link
                                                        href={
                                                            classroom.payment.required &&
                                                            !classroom.payment.can_access &&
                                                            classroom.payment.course_id !== null
                                                                ? routes.student.coursePayment(classroom.payment.course_id)
                                                                : routes.call(classroom.id)
                                                        }
                                                        className={cn(
                                                            "btn btn-sm",
                                                            classroom.live &&
                                                                !(classroom.payment.required && !classroom.payment.can_access)
                                                                ? "btn-primary"
                                                                : "btn-quiet",
                                                        )}
                                                    >
                                                        <Microphone size={15} weight="duotone" aria-hidden="true" />
                                                        {classroom.payment.required && !classroom.payment.can_access
                                                            ? "Pay to join"
                                                            : "Join live class"}
                                                    </Link>
                                                ) : null}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    <ul className="divide-y divide-line sm:hidden">
                        {classrooms.data.map((classroom) => (
                            <li key={classroom.id} className={cn('px-4 py-3.5', classroom.live && 'bg-live/5')}>
                                <div className="flex items-start justify-between gap-3">
                                    <div className="min-w-0">
                                        <div className="flex flex-wrap items-center gap-1.5">
                                            <Link
                                                href={routes.student.classroom(classroom.id)}
                                                className="truncate text-[13.5px] font-semibold tracking-[-0.01em] text-ink hover:text-brand"
                                            >
                                                {classroom.name}
                                            </Link>
                                            {classroom.live ? <LiveChip label="Live" /> : null}
                                            {classroom.payment.required && !classroom.payment.can_access ? (
                                                <span className="chip chip-brand">
                                                    <LockSimple size={12} aria-hidden="true" />
                                                    {classroom.payment.price_label}
                                                </span>
                                            ) : null}
                                        </div>
                                        <p className="meta mt-0.5 truncate">
                                            {classroom.course ?? 'Class'} · {pluralize(classroom.members, 'member')}
                                        </p>
                                        <p className="meta mt-0.5 truncate">
                                            {classroom.instructor ?? 'Instructor'} · Last attended {classroom.last_attended}
                                        </p>
                                    </div>
                                    <KeyChip code={classroom.join_code} compact />
                                </div>

                                <dl className="mt-3 grid grid-cols-3 gap-2 border-t border-line/70 pt-3 text-[12px]">
                                    <div>
                                        <dt className="text-ink-soft">Sessions</dt>
                                        <dd className="mt-0.5 font-medium text-ink tabular">{classroom.sessions}</dd>
                                    </div>
                                    <div>
                                        <dt className="text-ink-soft">Time</dt>
                                        <dd className="mt-0.5 font-medium text-ink tabular">{classroom.time_in_class}</dd>
                                    </div>
                                    <div>
                                        <dt className="text-ink-soft">Files</dt>
                                        <dd className="mt-0.5 font-medium text-ink tabular">{classroom.materials}</dd>
                                    </div>
                                </dl>

                                <div className="mt-3 flex flex-wrap gap-2">
                                    {classroom.is_member ? (
                                        <Link href={routes.student.classroom(classroom.id)} className="btn btn-outline btn-sm min-h-9 flex-1 justify-center">
                                            Open class
                                            <ArrowRight size={13} weight="bold" aria-hidden="true" />
                                        </Link>
                                    ) : (
                                        <button
                                            type="button"
                                            className="btn btn-outline btn-sm min-h-9 flex-1 justify-center"
                                            onClick={() => setJoinClass(true)}
                                        >
                                            Join class
                                        </button>
                                    )}
                                    {(classroom.live ||
                                        (classroom.payment.required && !classroom.payment.can_access)) ? (
                                        <Link
                                            href={
                                                classroom.payment.required &&
                                                !classroom.payment.can_access &&
                                                classroom.payment.course_id !== null
                                                    ? routes.student.coursePayment(classroom.payment.course_id)
                                                    : routes.call(classroom.id)
                                            }
                                            className={cn(
                                                'btn btn-sm min-h-9 flex-1 justify-center',
                                                classroom.live && !(classroom.payment.required && !classroom.payment.can_access)
                                                    ? 'btn-primary'
                                                    : 'btn-quiet',
                                            )}
                                        >
                                            <Microphone size={15} weight="duotone" aria-hidden="true" />
                                            {classroom.payment.required && !classroom.payment.can_access
                                                ? 'Pay to join'
                                                : 'Join live class'}
                                        </Link>
                                    ) : null}
                                </div>
                            </li>
                        ))}
                    </ul>
                    <Pagination paginator={classrooms} />
                    </>
                )}
            </section>

                <Modal
                    open={joinClass}
                    title="Join with a key"
                    description="Type the six-character key your instructor gave you."
                    onClose={() => setJoinClass(false)}
                >
                    <form onSubmit={join} className="flex flex-col gap-4">
                        <Field label="Code" error={errors.key}>
                            {(id) => (
                                <input
                                    id={id}
                                    className="input"
                                    value={form.data.key}
                                    onChange={(event) =>
                                        form.setData(
                                            "key",
                                            event.target.value.toUpperCase(),
                                        )
                                    }
                                    placeholder="DFG6NX"
                                    maxLength={120}

                                      aria-invalid={Boolean(errors.key)}
                                aria-describedby={errors.key ? 'class-key-error' : 'class-key-hint'}
                                />
                            )}
                        </Field>
                        <div className="flex justify-end gap-2 border-t border-line pt-3">
                            <button
                                type="button"
                                className="btn btn-quiet"
                                onClick={() => setJoinClass(false)}
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                className="btn btn-primary"
                                disabled={form.processing}
                            >
                                {form.processing ? "Joining…" : "Join class"}
                            </button>
                        </div>
                    </form>
                </Modal>
        </>
    );
}
