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
import Modal from '@/components/ui/Modal';
import { useSidebar } from '@/context/SidebarContext';
import { BrandLink } from '@/layouts/chrome';
import { routes } from '@/lib/routes';
import type { SharedProps } from '@/types';

/**
 * One item in the sidebar navigation.
 *
 * @property name - The label shown for the item.
 * @property icon - The icon shown beside the label.
 * @property path - The URL that the item links to.
 * @property roles - Roles that can see the item. The item is visible when the user has at least one of these roles. When omitted, all roles can see the item.
 * @property exact - When true, the item is active only on its exact path. When false or omitted, the item is also active on subpaths of its path.
 */
type NavItem = {
    name: string;
    icon: Icon;
    path: string;
    roles?: string[];
    exact?: boolean;
};

/**
 * The sidebar navigation items for administrators, instructors, and students.
 *
 * The sidebar shows only the items for the signed in user's roles. Items with
 * the same label in different roles, such as Classes and Attendance, link to
 * the path for that role. The community pages are not listed here.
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
 * Returns whether a navigation item is active for the current path.
 *
 * The query string is ignored. Unless exact is true, an item is also active
 * on subpaths of its path. A sibling path such as `/admin/users-archive` does
 * not activate the item for `/admin/users`.
 *
 * @param path - The current URL path.
 * @param target - The path that the navigation item links to.
 * @param exact - When true, only an exact path match is active.
 * @returns True when the item is active for the current path.
 */
export const isActive = (path: string, target: string, exact = false): boolean => {
    const current = path.split('?')[0].replace(/\/+$/, '') || '/';
    const href = target.split('?')[0].replace(/\/+$/, '') || '/';

    if (current === href) {
        return true;
    }

    return !exact && href !== '/' && current.startsWith(`${href}/`);
};

/**
 * The application sidebar.
 *
 * The sidebar shows the navigation items for the signed in user's roles,
 * grouped by role. On small screens the sidebar is hidden until the user
 * opens it from the menu button.
 *
 * @returns The sidebar navigation element.
 */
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

    const content = (
        <>
            <div className={`flex h-14 shrink-0 items-center ${showLabel ? 'justify-between' : 'justify-center'}`}>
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
                                                    className={`group flex h-10 items-center gap-3 rounded-lg px-3 transition-colors ${
                                                        showLabel ? '' : 'justify-center px-0'
                                                    } ${
                                                        active
                                                            ? 'bg-surface font-medium text-ink shadow-card'
                                                            : 'text-ink-muted hover:bg-surface/70 hover:text-ink'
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
        </>
    );

    return (
        <>
            <aside
                className={`fixed top-0 left-0 z-40 hidden h-[100dvh] flex-col border-r border-line bg-chrome px-3 text-ink transition-[width] duration-200 ease-out motion-reduce:transition-none lg:flex ${
                    showLabel ? 'w-[256px]' : 'w-[72px]'
                }`}
                aria-label="Sidebar"
                onMouseEnter={() => !isExpanded && setIsHovered(true)}
                onMouseLeave={() => setIsHovered(false)}
            >
                {content}
            </aside>

            <Modal
                open={isMobileOpen}
                onClose={toggleMobileSidebar}
                hideHeader
                showCloseButton={false}
                size="sm"
                placement="left"
                ariaLabel="Sidebar"
                className="w-[min(84vw,280px)] max-w-[280px] border-line bg-chrome text-ink sm:max-w-[280px]"
                bodyClassName="flex min-h-0 flex-1 flex-col overflow-hidden p-0"
            >
                <div className="flex h-full min-h-0 flex-col px-3">{content}</div>
            </Modal>
        </>
    );
};

export default AppSidebar;
