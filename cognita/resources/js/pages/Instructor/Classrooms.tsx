import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowRight,
    CalendarCheck,
    Microphone,
    Plus,
} from '@phosphor-icons/react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import NewClassModal from '@/components/instructor/NewClassModal';
import Button from '@/components/ui/Button';
import EmptyState from '@/components/ui/EmptyState';
import KeyChip from '@/components/ui/KeyChip';
import SearchInput from '@/components/ui/SearchInput';
import Select from '@/components/ui/Select';
import LiveChip from '@/components/ui/LiveChip';
import { routes } from '@/lib/routes';
import { cn, pluralize } from '@/lib/utils';

interface TeachingClassCard {
    id: number;
    name: string;
    join_code: string;
    course: string | null;
    members: number;
    materials: number;
    live: boolean;
    in_call: number;
    last_session: string;
    call_url: string;
    class_url: string;
    attendance_url: string;
}

interface ClassroomsPageProps {
    filters: { q: string; course: number | null; status: 'all' | 'live' | 'idle' };
    stats: { classes: number; students: number; live: number; unassigned: number };
    courses: Array<{ id: number; title: string; classes: number }>;
    classrooms: TeachingClassCard[];
}

export default function InstructorClassrooms({ filters, stats, courses, classrooms }: ClassroomsPageProps) {
    const [creating, setCreating] = useState(false);
    const [q, setQ] = useState(filters.q);
    const [course, setCourse] = useState(filters.course === null ? '' : String(filters.course));
    const [status, setStatus] = useState(filters.status);

    function navigate(overrides: { q?: string; course?: string; status?: string } = {}): void {
        const nextQ = overrides.q ?? q;
        const nextCourse = overrides.course ?? course;
        const nextStatus = overrides.status ?? status;

        router.get(
            routes.instructor.classrooms,
            {
                q: nextQ.trim() === '' ? undefined : nextQ.trim(),
                course: nextCourse === '' ? undefined : nextCourse,
                status: nextStatus === 'all' ? undefined : nextStatus,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    function submit(event: FormEvent): void {
        event.preventDefault();
        navigate();
    }

    // Debounced live search, matching the student surface: the selects
    // navigate immediately, so text search should too.
    const firstSearch = useRef(true);

    useEffect(() => {
        if (firstSearch.current) {
            firstSearch.current = false;
            return;
        }

        const timer = setTimeout(() => navigate({ q }), 400);

        return () => clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [q]);

    function reset(): void {
        setQ('');
        setCourse('');
        setStatus('all');
        router.get(routes.instructor.classrooms, {}, { preserveState: true, preserveScroll: true, replace: true });
    }

    const filtering = filters.q !== '' || filters.course !== null || filters.status !== 'all';

    return (
        <>
            <Head title="Classes" />

            <header className="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 className="page-title">Classes</h1>
                    <p className="page-sub">
                        Every room you teach. Open one to see the roster, the key, the board and the register; start a
                        new one whenever you need another group.
                    </p>
                </div>
                <Button variant="primary" onClick={() => setCreating(true)}>
                    <Plus size={16} weight="bold" aria-hidden="true" />
                    New class
                </Button>
            </header>

            <form onSubmit={submit} className="flex flex-col gap-2.5 lg:flex-row lg:items-center" role="search">
                <SearchInput
                    className="flex-1"
                    value={q}
                    onChange={setQ}
                    placeholder="Class name, course or key"
                    ariaLabel="Search classes"
                />

                <div className="lg:w-[200px]">
                    <Select
                        value={course}
                        ariaLabel="Course"
                        onChange={(next) => {
                            setCourse(next);
                            navigate({ course: next });
                        }}
                        options={[
                            { value: '', label: 'All courses' },
                            ...courses.map((option) => ({ value: String(option.id), label: option.title })),
                        ]}
                    />
                </div>

                <div className="lg:w-[160px]">
                    <Select
                        value={status}
                        ariaLabel="Status"
                        onChange={(next) => {
                            setStatus(next as 'all' | 'live' | 'idle');
                            navigate({ status: next });
                        }}
                        options={[
                            { value: 'all', label: 'All classes' },
                            { value: 'live', label: 'Live now' },
                            { value: 'idle', label: 'Not live' },
                        ]}
                    />
                </div>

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

            <section aria-labelledby="class-list-heading" className="flex flex-col gap-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h2 id="class-list-heading" className="section-title">
                        {filtering ? pluralize(classrooms.length, 'match') : 'All classes'}
                    </h2>
                    <p className="meta">
                        {pluralize(stats.students, 'student')} · {pluralize(stats.classes, 'class')}
                    </p>
                </div>

                {classrooms.length === 0 ? (
                    <div className="card">
                        <EmptyState
                            title={filtering ? 'No classes match those filters' : 'No classes yet'}
                            body={
                                filtering
                                    ? 'Try another search, course or status.'
                                    : 'A class gets a key the moment you create it. Students type that key to join the room, and the board is already attached.'
                            }
                            action={
                                filtering ? (
                                    <Button variant="outline" onClick={reset}>
                                        Clear filters
                                    </Button>
                                ) : (
                                    <Button variant="primary" onClick={() => setCreating(true)}>
                                        <Plus size={16} weight="bold" aria-hidden="true" />
                                        Create your first class
                                    </Button>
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
                                    <th scope="col" className="px-4 py-2.5 text-right font-medium">Students</th>
                                    <th scope="col" className="px-4 py-2.5 text-right font-medium">In call</th>
                                    <th scope="col" className="px-4 py-2.5 text-right font-medium">Files</th>
                                    <th scope="col" className="px-4 py-2.5 font-medium">Last session</th>
                                    <th scope="col" className="px-4 py-2.5 font-medium">Key</th>
                                    <th scope="col" className="px-4 py-2.5 text-right font-medium"><span className="sr-only">Actions</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                {classrooms.map((classroom) => (
                                    <tr
                                        key={classroom.id}
                                        className={cn(
                                            'border-b border-line/70 align-middle transition last:border-0 hover:bg-surface-sunken/50',
                                            classroom.live && 'bg-live/5',
                                        )}
                                    >
                                        <td className="px-4 py-3">
                                            <div className="flex items-center gap-2">
                                                <Link href={classroom.class_url} className="text-[13.5px] font-semibold tracking-[-0.01em] hover:text-brand">
                                                    {classroom.name}
                                                </Link>
                                                {classroom.live ? <LiveChip label="Live" /> : null}
                                            </div>
                                            <p className="meta mt-0.5">{classroom.course ?? 'Standalone class'}</p>
                                        </td>
                                        <td className="px-4 py-3 text-right text-[13px] font-medium tabular-nums">{classroom.members}</td>
                                        <td className="px-4 py-3 text-right text-[13px] font-medium tabular-nums">
                                            {classroom.in_call > 0 ? classroom.in_call : '—'}
                                        </td>
                                        <td className="px-4 py-3 text-right text-[13px] font-medium tabular-nums">{classroom.materials}</td>
                                        <td className="px-4 py-3 whitespace-nowrap text-[13px] text-ink-muted">{classroom.last_session}</td>
                                        <td className="px-4 py-3">
                                            <KeyChip code={classroom.join_code} compact />
                                        </td>
                                        <td className="px-4 py-3">
                                            <div className="flex items-center justify-end gap-2 whitespace-nowrap">
                                                <Link href={classroom.call_url} className="btn btn-primary btn-sm">
                                                    <Microphone size={15} weight="duotone" aria-hidden="true" />
                                                    {classroom.live ? 'Join call' : 'Start call'}
                                                </Link>
                                                <Link href={classroom.attendance_url} className="btn btn-quiet btn-sm">
                                                    <CalendarCheck size={14} weight="duotone" aria-hidden="true" />
                                                    Register
                                                </Link>
                                                <Link href={classroom.class_url} className="btn btn-quiet btn-sm">
                                                    Details
                                                    <ArrowRight size={13} weight="bold" aria-hidden="true" />
                                                </Link>
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </section>

            <NewClassModal open={creating} courses={courses} onClose={() => setCreating(false)} />
        </>
    );
}
