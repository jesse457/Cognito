import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    Books,
    CalendarCheck,
    ChalkboardTeacher,
    Microphone,
    Student,
    UserPlus,
} from '@phosphor-icons/react';
import DashboardNotice from '@/components/dashboard/DashboardNotice';
import SectionCard from '@/components/dashboard/SectionCard';
import Avatar from '@/components/ui/Avatar';
import RoleChip from '@/components/ui/RoleChip';
import Stat from '@/components/ui/Stat';
import { routes } from '@/lib/routes';
import { pluralize } from '@/lib/utils';
import type { SharedProps } from '@/types';

/**
 * Props for the admin dashboard page.
 *
 * @property counts - Platform totals for accounts, courses, classes, enrollments, and sessions.
 * @property recentUsers - The most recently created accounts.
 */
interface AdminDashboardProps {
    counts: {
        users: number;
        instructors: number;
        students: number;
        admins: number;
        courses: number;
        published_courses: number;
        classrooms: number;
        lessons: number;
        enrollments: number;
        sessions: number;
        sessions_this_week: number;
        live_now: number;
        new_users: number;
    };
    recentUsers: Array<{
        id: number;
        name: string;
        email: string;
        role: string;
        created_at: string | null;
    }>;
}

/**
 * The admin dashboard page.
 *
 * This page shows platform totals, the most recently created accounts,
 * and links to the admin pages for people, courses, and classes.
 *
 * @param props.counts - Platform totals shown on the page.
 * @param props.recentUsers - The most recently created accounts.
 * @returns The admin dashboard.
 */
export default function AdminDashboard({ counts, recentUsers }: AdminDashboardProps) {
    const user = usePage<SharedProps>().props.auth.user;
    const firstName = user?.name.split(' ')[0] ?? 'there';

    const totals = [
        { label: 'Courses', value: counts.courses, icon: Books },
        { label: 'Classes', value: counts.classrooms, icon: ChalkboardTeacher },
        { label: 'Classes held', value: counts.sessions, icon: CalendarCheck },
        { label: 'Live now', value: counts.live_now, icon: Microphone },
        { label: 'New this week', value: counts.new_users, icon: UserPlus },
        { label: 'Enrollments', value: counts.enrollments, icon: Student },
    ] as const;

    const studentShare = counts.users > 0 ? (counts.students / counts.users) * 100 : 0;

    return (
        <>
            <Head title="Overview" />

            <DashboardNotice>
                {`Hello, ${firstName}. ${pluralize(counts.new_users, 'new account')} joined this week.`}
            </DashboardNotice>

            <section aria-label="Key metrics">
                <div className="kpi-row grid-cols-2 xl:grid-cols-4">
                    <Stat
                        label="Total accounts"
                        value={counts.users}
                        hint={`${pluralize(counts.admins, 'administrator')} · ${pluralize(counts.instructors, 'instructor')} · ${pluralize(counts.students, 'student')}`}
                        href={routes.admin.users}
                    />
                    <Stat
                        label="Students"
                        value={counts.students}
                        progress={studentShare}
                        hint={`${Math.round(studentShare)}% of all accounts`}
                        href={routes.admin.users}
                    />
                    <Stat
                        label="Live now"
                        value={counts.live_now}
                        tone={counts.live_now > 0 ? 'live' : 'neutral'}
                        hint={`${counts.sessions_this_week} sessions this week`}
                        href={routes.admin.classrooms}
                    />
                    <Stat
                        label="New this week"
                        value={counts.new_users}
                        hint="Accounts created in the last 7 days"
                        href={routes.admin.users}
                    />
                </div>
            </section>

            <div className="grid min-w-0 grid-cols-1 items-start gap-6 xl:grid-cols-[minmax(0,1fr)_360px]">
                <div className="flex min-w-0 flex-col gap-6">
                    <SectionCard
                        title="Newest accounts"
                        subtitle="These are the most recently created accounts."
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

                </div>

                <aside className="flex min-w-0 flex-col gap-6" aria-label="Platform totals and shortcuts">
                    <SectionCard
                        title="Platform totals"
                        subtitle="Counts cover all time unless a shorter period is stated."
                        headerClassName="pb-3"
                    >
                        <ul className="grid grid-cols-2 gap-x-3 gap-y-4 border-t border-line px-5 py-4">
                            {totals.map(({ label, value, icon: Icon }) => (
                                <li key={label} className="flex items-center gap-2.5">
                                    <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-surface-sunken text-ink-muted">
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

                    <div className="rounded-2xl bg-surface-sunken p-5">
                        <p className="text-[13.5px] font-semibold text-ink">How access is controlled</p>
                        <p className="mt-1.5 text-[12px] leading-relaxed text-ink-muted">
                            Access depends on the user's role. Students see only their own classes. Instructors see only
                            their own teaching. Administrators do not edit teaching content.
                        </p>
                    </div>
                </aside>
            </div>
        </>
    );
}
