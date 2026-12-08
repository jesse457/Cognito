import { Head, Link, router } from "@inertiajs/react";
import {
    ArrowRight,
    Broadcast,
    CalendarCheck,
    ChalkboardTeacher,
    FilePdf,
    LockSimple,
    Microphone,
    Users,
} from "@phosphor-icons/react";
import { useState } from "react";
import type { FormEvent } from "react";
import Button from "@/components/ui/Button";
import EmptyState from "@/components/ui/EmptyState";
import KeyChip from "@/components/ui/KeyChip";
import SearchInput from "@/components/ui/SearchInput";
import Select from "@/components/ui/Select";
import Stat from "@/components/ui/Stat";
import LiveChip from "@/components/ui/LiveChip";
import { routes } from "@/lib/routes";
import { cn, pluralize } from "@/lib/utils";
import type { PaymentState } from "@/types";
import Modal from "@/components/ui/Modal";
import { Field } from "@/components/ui/Field";
import { useForm } from "@inertiajs/react";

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
    call_url: string;
    class_url: string;
}

interface ClassroomsPageProps {
    filters: { q: string; course: number | null; live: boolean };
    stats: {
        classes: number;
        courses: number;
        live: number;
        materials: number;
    };
    courses: Array<{ id: number; title: string; classes: number }>;
    classrooms: ClassroomCard[];
}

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

    function submit(event: FormEvent): void {
        event.preventDefault();
        navigate();
    }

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

    return (
        <>
            <Head title="My classes" />

            <header>
                <h1 className="page-title">My classes</h1>
                <p className="page-sub">
                    Search the classes you joined with a key, open one for its
                    attendance and materials, or jump straight into a live room.
                </p>
            </header>

            <section
                aria-label="Classes at a glance"
                className="kpi-row grid-cols-2 xl:grid-cols-4"
            >
                <Stat
                    label="Classes"
                    value={stats.classes}
                    hint="joined with a key"
                    icon={ChalkboardTeacher}
                />
                <Stat
                    label="Live now"
                    value={stats.live}
                    hint={
                        stats.live === 0
                            ? "No room is open"
                            : "rooms you can join"
                    }
                    tone={stats.live > 0 ? "live" : "neutral"}
                    icon={Broadcast}
                />
                <Stat
                    label="Courses"
                    value={stats.courses}
                    hint="your classes are grouped into"
                    icon={Users}
                />
                <Stat
                    label="Materials"
                    value={stats.materials}
                    hint="PDFs shared in your classes"
                    icon={FilePdf}
                />
            </section>

            <form
                onSubmit={submit}
                className="card flex flex-col gap-3 p-4 sm:flex-row sm:items-end"
            >
                <SearchInput
                    className="flex-1"
                    label="Search"
                    value={q}
                    onChange={setQ}
                    placeholder="Class, course, instructor or key"
                    ariaLabel="Search classes"
                />

                <label className="sm:w-[220px]">
                    <span className="label">Course</span>
                    <Select
                        value={course}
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

                <label className="flex h-[42px] cursor-pointer items-center gap-2.5 rounded-xl border border-line-strong bg-surface px-3.5 text-sm">
                    <input
                        type="checkbox"
                        checked={live}
                        onChange={(event) => {
                            setLive(event.target.checked);
                            navigate({ live: event.target.checked });
                        }}
                        className="h-4 w-4 rounded border-line-strong text-brand focus:ring-brand"
                    />
                    <span className="whitespace-nowrap">Live only</span>
                </label>

                <div className="flex gap-2">
                    <Button type="submit" variant="primary">
                        Search
                    </Button>
                    {filtering ? (
                        <Button type="button" variant="quiet" onClick={reset}>
                            Reset
                        </Button>
                    ) : null}
                </div>
            </form>

            <section
                aria-labelledby="class-list-heading"
                className="flex flex-col gap-4"
            >
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h2 id="class-list-heading" className="section-title">
                        {filtering
                            ? `${pluralize(classrooms.length, "match")}`
                            : "All your classes"}
                    </h2>
                    <p className="meta">
                        Each class is one group call and one board.
                    </p>
                </div>

                {classrooms.length === 0 ? (
                    <div className="card">
                        <EmptyState
                            title={
                                filtering
                                    ? "No classes match those filters"
                                    : "No classes yet"
                            }
                            body={
                                filtering
                                    ? "Try a different search, course or turn off the live filter."
                                    : "The key from your instructor is all you need. Type it on the overview page and the class appears here."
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
                    </div>
                ) : (
                    <ul className="grid gap-4 md:grid-cols-2">
                        {classrooms.map((classroom) => (
                            <li
                                key={classroom.id}
                                className={cn(
                                    "card flex flex-col gap-3.5 p-4 transition hover:border-line-strong",
                                    classroom.live && "border-live/30",
                                )}
                            >
                                <div className="flex items-start justify-between gap-3">
                                    <div className="min-w-0">
                                        <h3 className="truncate text-[14px] font-semibold tracking-[-0.01em]">
                                            <Link
                                                href={classroom.class_url}
                                                className="hover:text-brand"
                                            >
                                                {classroom.name}
                                            </Link>
                                        </h3>
                                        <p className="meta mt-0.5 truncate">
                                            {classroom.course ?? "Class"}
                                        </p>
                                        <p className="meta mt-1 truncate">
                                            {classroom.instructor ??
                                                "Instructor"}{" "}
                                            ·{" "}
                                            {pluralize(
                                                classroom.members,
                                                "member",
                                            )}
                                        </p>
                                    </div>

                                    <div className="flex shrink-0 flex-col items-end gap-1.5">
                                        {classroom.live ? (
                                            <LiveChip label="Live" />
                                        ) : null}
                                        {classroom.payment.required &&
                                        !classroom.payment.can_access ? (
                                            <span className="chip chip-brand">
                                                <LockSimple
                                                    size={12}
                                                    aria-hidden="true"
                                                />
                                                {classroom.payment.price_label}
                                            </span>
                                        ) : null}
                                    </div>
                                </div>

                                <dl className="grid grid-cols-3 gap-2 rounded-xl border border-line bg-surface-sunken/60 p-3 text-center">
                                    <div>
                                        <dt className="text-[10px] font-semibold tracking-[0.08em] text-ink-soft uppercase">
                                            Sessions
                                        </dt>
                                        <dd className="mt-0.5 text-sm font-semibold text-ink tabular">
                                            {classroom.sessions}
                                        </dd>
                                    </div>
                                    <div className="border-x border-line">
                                        <dt className="text-[10px] font-semibold tracking-[0.08em] text-ink-soft uppercase">
                                            In class
                                        </dt>
                                        <dd className="mt-0.5 text-sm font-semibold text-ink tabular">
                                            {classroom.time_in_class}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="text-[10px] font-semibold tracking-[0.08em] text-ink-soft uppercase">
                                            Materials
                                        </dt>
                                        <dd className="mt-0.5 text-sm font-semibold text-ink tabular">
                                            {classroom.materials}
                                        </dd>
                                    </div>
                                </dl>

                                <p className="meta flex items-center gap-1.5">
                                    <CalendarCheck
                                        size={13}
                                        aria-hidden="true"
                                    />
                                    {classroom.last_attended}
                                </p>

                                <div className="mt-auto flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
                                    <KeyChip
                                        code={classroom.join_code}
                                        compact
                                    />
                                    <div className="flex flex-wrap gap-2">

                                        {classroom.is_member ? (
                                            <Link
                                                href={classroom.class_url}
                                                className="btn btn-outline btn-sm"
                                            >
                                                Open class
                                                {classroom.members}
                                                <ArrowRight
                                                    size={13}
                                                    weight="bold"
                                                    aria-hidden="true"
                                                />
                                            </Link>
                                        ) : (
                                            <button
                                                type="button"
                                                className="btn btn-outline btn-sm   "
                                                onClick={() =>
                                                    setJoinClass(true)
                                                }
                                            >
                                              Enter Code
                                            </button>
                                        )}


                                        <Link
                                            href={
                                                classroom.payment.required &&
                                                !classroom.payment.can_access
                                                    ? (classroom.payment
                                                          .payment_page_url ??
                                                      classroom.call_url)
                                                    : classroom.call_url
                                            }
                                            className={cn(
                                                "btn btn-sm",
                                                classroom.live
                                                    ? "btn-primary"
                                                    : "btn-quiet",
                                            )}
                                        >
                                            <Microphone
                                                size={15}
                                                weight="duotone"
                                                aria-hidden="true"
                                            />
                                            {classroom.payment.required &&
                                            !classroom.payment.can_access
                                                ? "Pay to join"
                                                : classroom.live
                                                  ? "Join call"
                                                  : "Open call"}
                                        </Link>
                                    </div>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
                <Modal
                    open={joinClass}
                    title="Enter Code"
                    description="Enter unique code to join class"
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
            </section>
        </>
    );
}
