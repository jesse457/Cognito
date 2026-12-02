import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    Books,
    CalendarCheck,
    ChatCircleDots,
    ChatsCircle,
    ChalkboardTeacher,
    Images,
    ShieldCheck,
    Student,
    UserPlus,
    UsersThree,
} from '@phosphor-icons/react';
import type { Icon } from '@phosphor-icons/react';
import DashboardNotice from '@/components/dashboard/DashboardNotice';
import PerformanceCard from '@/components/dashboard/PerformanceCard';
import RingStat from '@/components/dashboard/RingStat';
import SectionCard from '@/components/dashboard/SectionCard';
import Avatar from '@/components/ui/Avatar';
import RoleChip from '@/components/ui/RoleChip';
import { routes } from '@/lib/routes';
import { cn, pluralize } from '@/lib/utils';
import type { SharedProps } from '@/types';

interface AdminDashboardProps {
    counts: {
        users: number;
        instructors: number;
        students: number;
        admins: number;
        courses: number;
        classrooms: number;
        posts: number;
        answers: number;
        groups: number;
        photos: number;
        sessions: number;
        new_users: number;
        hidden_posts: number;
    };
    moderation: { pending: number; hidden: number; reviews_today: number };
    recentFlags: Array<{
        id: number;
        kind: string;
        risk: number;
        decision: string;
        title: string;
        author: string;
        created_at: string;
    }>;
    recentUsers: Array<{
        id: number;
        name: string;
        email: string;
        role: string;
        created_at: string | null;
    }>;
}

interface Shortcut {
    label: string;
    detail: string;
    href: string;
    icon: Icon;
}

export default function AdminDashboard({ counts, moderation, recentFlags, recentUsers }: AdminDashboardProps) {
    const user = usePage<SharedProps>().props.auth.user;
    const firstName = user?.name.split(' ')[0] ?? 'there';

    const shortcuts: Shortcut[] = [
        { label: 'Moderation', detail: `${pluralize(moderation.pending, 'flag')} to review`, href: routes.admin.moderation.index, icon: ShieldCheck },
        { label: 'People', detail: 'Accounts and roles', href: routes.admin.users, icon: UsersThree },
        { label: 'Courses', detail: pluralize(counts.courses, 'course'), href: routes.admin.courses, icon: Books },
        { label: 'Classes', detail: pluralize(counts.classrooms, 'class'), href: routes.admin.classrooms, icon: ChalkboardTeacher },
        { label: 'Students', detail: pluralize(counts.students, 'student'), href: routes.admin.users, icon: Student },
    ];

    const community = [
        { label: 'Posts', value: counts.posts, icon: ChatsCircle, tone: 'brand' },
        { label: 'Answers', value: counts.answers, icon: ChatCircleDots, tone: 'info' },
        { label: 'Groups', value: counts.groups, icon: UsersThree, tone: 'violet' },
        { label: 'Photos', value: counts.photos, icon: Images, tone: 'pink' },
        { label: 'Classes held', value: counts.sessions, icon: CalendarCheck, tone: 'orange' },
        { label: 'New this week', value: counts.new_users, icon: UserPlus, tone: 'brand' },
    ] as const;

    const studentShare = counts.users > 0 ? (counts.students / counts.users) * 100 : 0;

    return (
        <>
            <Head title="Overview" />

            <DashboardNotice>
                {moderation.pending > 0
                    ? `${pluralize(moderation.pending, 'flag')} waiting for review, ${firstName} — keep the community healthy.`
                    : `All clear, ${firstName}. The moderation queue is empty and ${pluralize(counts.new_users, 'new account')} joined this week.`}
            </DashboardNotice>

            <section className="grid gap-4 md:grid-cols-2 lg:grid-cols-3" aria-label="Key metrics">
                <PerformanceCard
                    className="md:col-span-2 lg:col-span-1"
                    title="Student share"
                    subtitle="Students across all accounts"
                    percent={studentShare}
                    caption="Community"
                />

                <div className="card flex flex-col justify-between gap-5 p-5">
                    <RingStat
                        icon={UsersThree}
                        tone="brand"
                        label="Total accounts"
                        value={counts.users}
                        hint={`${pluralize(counts.admins, 'administrator')} · ${pluralize(counts.instructors, 'instructor')}`}
                        progress={studentShare}
                    />
                    <RingStat
                        icon={ChalkboardTeacher}
                        tone="info"
                        label="Instructors"
                        value={counts.instructors}
                        hint="Can teach courses"
                        progress={counts.users > 0 ? (counts.instructors / counts.users) * 100 : 0}
                    />
                    <RingStat
                        icon={Student}
                        tone="pink"
                        label="Students"
                        value={counts.students}
                        hint="Join with a class key"
                        progress={studentShare}
                    />
                </div>

                <div className="card flex flex-col justify-between gap-5 p-5">
                    <RingStat
                        icon={Books}
                        tone="orange"
                        label="Courses"
                        value={counts.courses}
                        hint={`${pluralize(counts.classrooms, 'class')} inside them`}
                    />
                    <RingStat
                        icon={CalendarCheck}
                        tone="violet"
                        label="Classes held"
                        value={counts.sessions}
                        hint="All-time call sessions"
                    />
                    <RingStat
                        icon={ChatsCircle}
                        tone="brand"
                        label="Posts"
                        value={counts.posts}
                        hint={`${pluralize(counts.answers, 'answer')} written`}
                    />
                </div>
            </section>

            <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_360px]">
                <div className="flex flex-col gap-6">
                    <SectionCard
                        title="Newest accounts"
                        subtitle="The latest people to join the platform."
                        action={
                            <Link
                                href={routes.admin.users}
                                className="inline-flex items-center gap-1 text-[12.5px] font-medium text-brand transition-colors hover:text-brand-strong"
                            >
                                All people
                                <ArrowRight size={13} weight="bold" aria-hidden="true" />
                            </Link>
                        }
                        headerClassName="pb-3"
                    >
                        {recentUsers.length === 0 ? (
                            <p className="border-t border-line px-5 py-4 text-[13px] text-ink-muted">
                                No accounts yet.
                            </p>
                        ) : (
                            <ul className="divide-y divide-line border-t border-line">
                                {recentUsers.map((person) => (
                                    <li key={person.id} className="flex items-center gap-3 px-5 py-3">
                                        <Avatar name={person.name} size="sm" />
                                        <div className="min-w-0 flex-1">
                                            <p className="truncate text-[13px] font-medium text-ink">{person.name}</p>
                                            <p className="truncate text-[11.5px] text-ink-soft">{person.email}</p>
                                        </div>
                                        <span className="hidden text-[11.5px] text-ink-soft tabular sm:block">
                                            {person.created_at}
                                        </span>
                                        <RoleChip role={person.role} />
                                    </li>
                                ))}
                            </ul>
                        )}
                    </SectionCard>

                    <SectionCard
                        title="Needs review"
                        subtitle={`${pluralize(moderation.pending, 'flag')} waiting · ${moderation.hidden} hidden · ${moderation.reviews_today} reviewed today`}
                        action={
                            <Link
                                href={routes.admin.moderation.index}
                                className="inline-flex items-center gap-1 text-[12.5px] font-medium text-brand transition-colors hover:text-brand-strong"
                            >
                                Open queue
                                <ArrowRight size={13} weight="bold" aria-hidden="true" />
                            </Link>
                        }
                        headerClassName="pb-3"
                    >
                        {recentFlags.length === 0 ? (
                            <p className="border-t border-line px-5 py-4 text-[13px] text-ink-muted">
                                Nothing to review. The community looks calm.
                            </p>
                        ) : (
                            <ul className="divide-y divide-line border-t border-line">
                                {recentFlags.map((flag) => (
                                    <li key={flag.id} className="flex flex-wrap items-center gap-3 px-5 py-3">
                                        <span
                                            className={cn(
                                                'chip shrink-0',
                                                flag.decision === 'hide' ? 'chip-danger' : 'chip-warn',
                                            )}
                                        >
                                            Risk {flag.risk}
                                        </span>
                                        <div className="min-w-0 flex-1">
                                            <p className="truncate text-[13px] font-medium text-ink">{flag.title}</p>
                                            <p className="truncate text-[11.5px] text-ink-soft">
                                                {flag.author} · {flag.created_at}
                                            </p>
                                        </div>
                                        <span className="chip chip-neutral shrink-0">{flag.kind}</span>
                                        <Link
                                            href={routes.admin.moderation.index}
                                            className="btn btn-outline-brand btn-sm shrink-0"
                                        >
                                            Review
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </SectionCard>
                </div>

                <aside className="flex flex-col gap-6" aria-label="Platform totals and shortcuts">
                    <SectionCard
                        title="Community totals"
                        subtitle="All time unless stated otherwise."
                        headerClassName="pb-3"
                    >
                        <ul className="grid grid-cols-2 gap-x-3 gap-y-4 border-t border-line px-5 py-4">
                            {community.map(({ label, value, icon: Icon, tone }) => (
                                <li key={label} className="flex items-center gap-2.5">
                                    <span
                                        className={cn(
                                            'flex h-8 w-8 shrink-0 items-center justify-center rounded-lg',
                                            tone === 'brand' && 'bg-brand-soft text-brand',
                                            tone === 'info' && 'bg-sky-50 text-sky-600 dark:bg-sky-500/10 dark:text-sky-400',
                                            tone === 'violet' && 'bg-violet-50 text-violet-500 dark:bg-violet-500/10 dark:text-violet-400',
                                            tone === 'pink' && 'bg-pink-50 text-pink-500 dark:bg-pink-500/10 dark:text-pink-400',
                                            tone === 'orange' && 'bg-orange-50 text-orange-500 dark:bg-orange-500/10 dark:text-orange-400',
                                        )}
                                    >
                                        <Icon size={15} weight="duotone" aria-hidden="true" />
                                    </span>
                                    <div className="min-w-0">
                                        <p className="truncate text-[11px] text-ink-soft">{label}</p>
                                        <p className="text-[15px] leading-tight font-semibold text-ink tabular">{value}</p>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </SectionCard>

                    <SectionCard title="Jump to" headerClassName="pb-3">
                        <ul className="divide-y divide-line border-t border-line">
                            {shortcuts.map(({ label, detail, href, icon: Glyph }) => (
                                <li key={label}>
                                    <Link
                                        href={href}
                                        className="group flex items-center gap-3 px-5 py-3 text-ink-muted transition-colors hover:bg-surface-sunken/40 hover:text-ink"
                                    >
                                        <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-surface-sunken text-ink-muted">
                                            <Glyph size={15} weight="duotone" aria-hidden="true" />
                                        </span>
                                        <span className="min-w-0 flex-1">
                                            <span className="block truncate text-[13px] font-medium">{label}</span>
                                            <span className="block truncate text-[11.5px] text-ink-soft">{detail}</span>
                                        </span>
                                        <ArrowRight
                                            size={13}
                                            weight="bold"
                                            className="shrink-0 text-ink-soft transition-transform group-hover:translate-x-0.5"
                                            aria-hidden="true"
                                        />
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </SectionCard>

                    <div className="rounded-2xl bg-brand-soft p-5">
                        <p className="text-[13.5px] font-semibold text-brand-strong dark:text-brand">How access works</p>
                        <p className="mt-1.5 text-[12px] leading-relaxed text-brand-strong/80 dark:text-brand/80">
                            Every page is gated by role. Students see only their own classes, instructors only their own
                            teaching, and administrators never edit teaching content.
                        </p>
                    </div>
                </aside>
            </div>
        </>
    );
}
