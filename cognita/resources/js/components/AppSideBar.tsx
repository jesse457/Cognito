import { Link, usePage } from '@inertiajs/react';
import {
    Books,
    CalendarCheck,
    ChalkboardTeacherIcon,
    ClipboardText,
    DotsThreeIcon,
    FilePdf,
    HouseLine,
    Robot,
    type Icon,
    SquaresFour,
    StudentIcon,
    UsersThreeIcon,
    WalletIcon,
    X,
} from '@phosphor-icons/react';
import { useMemo } from 'react';
import { useSidebar } from '@/context/SidebarContext';
import { BrandLink } from '@/layouts/chrome';
import { routes } from '@/lib/routes';
import type { SharedProps } from '@/types';

type NavItem = {
    name: string;
    icon: Icon;
    path: string;
    /** Any-of roles: visible when the user holds at least one. Omit = any role. */
    roles?: string[];
    /** A landing page matches only itself; everything else also matches below it. */
    exact?: boolean;
};

/**
 * One flat menu, filtered by the account's role.
 *
 * Each role has its own overview, but shared labels (Classes, Attendance)
 * point at role-specific paths, so the same list serves all three dashboards.
 * The community is a different surface with its own shell and is not listed
 * here; the footer card links out to it.
 */
export const navItems: NavItem[] = [
    { name: 'Overview', icon: SquaresFour, path: routes.admin.dashboard, roles: ['admin'], exact: true },
    { name: 'People', icon: UsersThreeIcon, path: routes.admin.users, roles: ['admin'] },
    { name: 'Courses', icon: Books, path: routes.admin.courses, roles: ['admin'] },
    { name: 'Classes', icon: ChalkboardTeacherIcon, path: routes.admin.classrooms, roles: ['admin'] },
    { name: 'Assistant', icon: Robot, path: routes.admin.assistant, roles: ['admin'] },

    { name: 'Overview', icon: SquaresFour, path: routes.instructor.dashboard, roles: ['instructor'], exact: true },
    { name: 'Classes', icon: ChalkboardTeacherIcon, path: routes.instructor.classrooms, roles: ['instructor'] },
    { name: 'Students', icon: StudentIcon, path: routes.instructor.students, roles: ['instructor'] },
    { name: 'Attendance', icon: CalendarCheck, path: routes.instructor.attendance, roles: ['instructor'] },
    { name: 'My courses', icon: Books, path: routes.instructor.courses, roles: ['instructor'] },
    { name: 'Assignments', icon: ClipboardText, path: routes.instructor.assignments, roles: ['instructor'] },
    { name: 'Payouts', icon: WalletIcon, path: routes.instructor.payouts, roles: ['instructor'] },
    { name: 'Assistant', icon: Robot, path: routes.instructor.assistant, roles: ['instructor'] },

    { name: 'Overview', icon: HouseLine, path: routes.student.home, roles: ['student'], exact: true },
    { name: 'My courses', icon: Books, path: routes.student.courses, roles: ['student'] },
    { name: 'My classes', icon: ChalkboardTeacherIcon, path: routes.student.classrooms, roles: ['student'] },
    { name: 'Assignments', icon: ClipboardText, path: routes.student.assignments, roles: ['student'] },
    { name: 'Attendance', icon: CalendarCheck, path: routes.student.attendance, roles: ['student'] },
    { name: 'Materials', icon: FilePdf, path: routes.student.materials, roles: ['student'] },
    { name: 'Assistant', icon: Robot, path: routes.student.assistant, roles: ['student'] },
];

/**
 * Whether a nav item owns the current URL.
 *
 * Query strings are ignored (list pages push `?search=…`) and a section keeps
 * its link lit on detail routes, without letting `/admin/users` light up a
 * sibling such as `/admin/users-archive`.
 */
export const isActive = (path: string, target: string, exact = false): boolean => {
    const current = path.split('?')[0].replace(/\/+$/, '') || '/';
    const href = target.split('?')[0].replace(/\/+$/, '') || '/';

    if (current === href) {
        return true;
    }

    return !exact && href !== '/' && current.startsWith(`${href}/`);
};

const AppSidebar: React.FC = () => {
    const { isExpanded, isMobileOpen, isHovered, setIsHovered, roles, toggleMobileSidebar } = useSidebar();
    const { props, url } = usePage<SharedProps>();
    const appName = props.appName;
    const path = url.split('?')[0] ?? '/';

    const visibleItems = useMemo(() => {
        if (roles.length === 0) {
            return navItems;
        }

        return navItems.filter((item) => item.roles === undefined || item.roles.some((role) => roles.includes(role)));
    }, [roles]);

    const showLabel = isExpanded || isHovered || isMobileOpen;
    const sections = useMemo(() => {
        const groups: Array<{ heading: string; items: NavItem[] }> = [];
        let current: { heading: string; items: NavItem[] } | null = null;

        for (const item of visibleItems) {
            const heading = item.roles?.includes('admin')
                ? 'Administration'
                : item.roles?.includes('instructor')
                  ? 'Teaching'
                  : 'My classroom';

            if (current === null || current.heading !== heading) {
                current = { heading, items: [] };
                groups.push(current);
            }

            current.items.push(item);
        }

        return groups;
    }, [visibleItems]);

    return (
        <aside
            className={`fixed top-0 left-0 z-50 flex h-[100dvh] flex-col border-r border-line bg-surface px-4 text-ink transition-[width,transform] duration-200 ease-out motion-reduce:transition-none ${
                showLabel ? 'w-[290px]' : 'w-[90px]'
            } ${isMobileOpen ? 'translate-x-0' : '-translate-x-full'} lg:translate-x-0`}
            aria-label="Sidebar"
            onMouseEnter={() => !isExpanded && setIsHovered(true)}
            onMouseLeave={() => setIsHovered(false)}
        >
            <div className={`flex h-16 shrink-0 items-center ${showLabel ? 'justify-between' : 'justify-center'}`}>
                <BrandLink
                    appName={appName}
                    showName={showLabel}
                    compact={false}
                />
                {isMobileOpen ? (
                    <button
                        type="button"
                        onClick={toggleMobileSidebar}
                        className="btn btn-quiet btn-icon btn-sm lg:hidden"
                        aria-label="Close menu"
                    >
                        <X size={18} weight="bold" aria-hidden="true" />
                    </button>
                ) : null}
            </div>

            <div className="no-scrollbar flex flex-1 flex-col overflow-y-auto duration-300 ease-linear">
                <nav className="mb-6">
                    <div className="flex flex-col gap-4">
                        {sections.map((group) => (
                            <div key={group.heading}>
                                <h2
                                    className={`mb-3 flex text-[10.5px] leading-[20px] font-semibold tracking-[0.08em] text-ink-soft uppercase ${
                                        showLabel ? 'justify-start px-2.5' : 'lg:justify-center'
                                    }`}
                                >
                                    {showLabel ? group.heading : <DotsThreeIcon className="size-6" aria-hidden="true" />}
                                </h2>

                                <ul className="flex flex-col gap-1">
                                    {group.items.map((item) => {
                                        const Glyph = item.icon;
                                        const active = isActive(path, item.path, item.exact);

                                        return (
                                            <li key={`${item.name}-${item.path}`}>
                                                <Link
                                                    href={item.path}
                                                    aria-current={active ? 'page' : undefined}
                                                    title={showLabel ? undefined : item.name}
                                                    onClick={() => {
                                                        if (isMobileOpen) {
                                                            toggleMobileSidebar();
                                                        }
                                                    }}
                                                    className={`group flex h-11 items-center gap-3 rounded-lg px-3 transition-colors ${
                                                        showLabel ? '' : 'justify-center px-0'
                                                    } ${
                                                        active
                                                            ? 'bg-brand-soft text-brand'
                                                            : 'text-ink-muted hover:bg-surface-sunken hover:text-ink'
                                                    }`}
                                                >
                                                    <span
                                                        className={`flex size-6 shrink-0 items-center justify-center ${
                                                            active ? 'text-brand' : 'text-ink-soft group-hover:text-ink'
                                                        }`}
                                                    >
                                                        <Glyph size={22} weight={active ? 'fill' : 'regular'} aria-hidden="true" />
                                                    </span>

                                                    {showLabel ? (
                                                        <span className="truncate text-[13px] leading-none font-medium">
                                                            {item.name}
                                                        </span>
                                                    ) : null}
                                                </Link>
                                            </li>
                                        );
                                    })}
                                </ul>
                            </div>
                        ))}
                    </div>
                </nav>

            </div>
        </aside>
    );
};

export default AppSidebar;
