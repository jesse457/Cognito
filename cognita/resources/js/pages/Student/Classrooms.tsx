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
import { useEffect, useRef, useState } from "react";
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

    // Search as you type (debounced): the select and live toggle already
    // navigate immediately, so a submit button only for the text field
    // would make the same bar behave two different ways.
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

            <form
                onSubmit={submit}
                className="flex flex-col gap-2.5 sm:flex-row sm:items-center"
                role="search"
            >
                <SearchInput
                    className="flex-1"
                    value={q}
                    onChange={setQ}
                    placeholder="Class, course, instructor or key"
                    ariaLabel="Search classes"
                />

                <div className="sm:w-[200px]">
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
                </div>

                <button
                    type="button"
                    aria-pressed={live}
                    onClick={() => {
                        setLive(!live);
                        navigate({ live: !live });
                    }}
                    className={cn(
                        "btn btn-sm shrink-0 border",
                        live
                            ? "border-live/40 bg-live/10 text-live hover:bg-live/15"
                            : "border-line-strong bg-surface text-ink-muted hover:text-ink",
                    )}
                >
                    <span
                        className={cn(
                            "size-1.5 rounded-full",
                            live ? "bg-live" : "bg-ink-soft/50",
                        )}
                        aria-hidden="true"
                    />
                    Live only
                </button>

                {filtering ? (
                    <button
                        type="button"
                        onClick={reset}
                        className="shrink-0 text-[13px] font-medium text-ink-muted underline-offset-2 hover:text-ink hover:underline"
                    >
                        Clear all
                    </button>
                ) : null}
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
                    <div className="card overflow-x-auto">
                        <table className="w-full min-w-[820px] text-left">
                            <thead>
                                <tr className="border-b border-line text-[11px] font-medium tracking-[0.06em] text-ink-soft uppercase">
                                    <th scope="col" className="px-4 py-2.5 font-medium">Class</th>
                                    <th scope="col" className="px-4 py-2.5 font-medium">Instructor</th>
                                    <th scope="col" className="px-4 py-2.5 text-right font-medium">Sessions</th>
                                    <th scope="col" className="px-4 py-2.5 text-right font-medium">Time</th>
                                    <th scope="col" className="px-4 py-2.5 text-right font-medium">Files</th>
                                    <th scope="col" className="px-4 py-2.5 font-medium">Last attended</th>
                                    <th scope="col" className="px-4 py-2.5 font-medium">Key</th>
                                    <th scope="col" className="px-4 py-2.5 text-right font-medium"><span className="sr-only">Actions</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                {classrooms.map((classroom) => (
                                    <tr
                                        key={classroom.id}
                                        className={cn(
                                            "border-b border-line/70 align-middle transition last:border-0 hover:bg-surface-sunken/50",
                                            classroom.live && "bg-live/5",
                                        )}
                                    >
                                        <td className="px-4 py-3">
                                            <div className="flex items-center gap-2">
                                                <Link
                                                    href={classroom.class_url}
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
                                            </div>
                                            <p className="meta mt-0.5">
                                                {classroom.course ?? "Class"} · {pluralize(classroom.members, "member")}
                                            </p>
                                        </td>
                                        <td className="px-4 py-3 text-[13px] text-ink-muted">
                                            {classroom.instructor ?? "Instructor"}
                                        </td>
                                        <td className="px-4 py-3 text-right text-[13px] font-medium tabular-nums">
                                            {classroom.sessions}
                                        </td>
                                        <td className="px-4 py-3 text-right text-[13px] font-medium tabular-nums">
                                            {classroom.time_in_class}
                                        </td>
                                        <td className="px-4 py-3 text-right text-[13px] font-medium tabular-nums">
                                            {classroom.materials}
                                        </td>
                                        <td className="px-4 py-3 whitespace-nowrap text-[13px] text-ink-muted">
                                            {classroom.last_attended}
                                        </td>
                                        <td className="px-4 py-3">
                                            <KeyChip code={classroom.join_code} compact />
                                        </td>
                                        <td className="px-4 py-3">
                                            <div className="flex items-center justify-end gap-2 whitespace-nowrap">
                                                {classroom.is_member ? (
                                                    <Link href={classroom.class_url} className="btn btn-outline btn-sm">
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
                                                <Link
                                                    href={
                                                        classroom.payment.required &&
                                                        !classroom.payment.can_access
                                                            ? (classroom.payment.payment_page_url ??
                                                              classroom.call_url)
                                                            : classroom.call_url
                                                    }
                                                    className={cn(
                                                        "btn btn-sm",
                                                        classroom.live ? "btn-primary" : "btn-quiet",
                                                    )}
                                                >
                                                    <Microphone size={15} weight="duotone" aria-hidden="true" />
                                                    {classroom.payment.required &&
                                                    !classroom.payment.can_access
                                                        ? "Pay to join"
                                                        : classroom.live
                                                          ? "Join call"
                                                          : "Open call"}
                                                </Link>
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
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
            </section>
        </>
    );
}
