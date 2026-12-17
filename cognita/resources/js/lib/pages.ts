import {
    Books,
    Bell,
    CalendarCheck,
    ChalkboardTeacherIcon,
    ClipboardText,
    FilePdf,
    HouseLine,
    Robot,
    SquaresFour,
    StudentIcon,
    UserCircle,
    UsersThreeIcon,
    WalletIcon,
    type Icon,
} from '@phosphor-icons/react';
import { routes } from '@/lib/routes';

/**
 * One page the signed-in account can open.
 *
 * @property name - The short label shown in the command palette.
 * @property description - One line that explains what the page is for.
 * @property path - The URL that opens the page.
 * @property icon - The icon shown beside the label.
 * @property roles - Roles that can open the page.
 * @property group - The section heading shown above the page in the palette.
 */
export interface AppPage {
    name: string;
    description: string;
    path: string;
    icon: Icon;
    roles: string[];
    group: string;
}

/**
 * Every page available to each role, plus the shared account pages.
 *
 * The global search palette searches this list. It includes the sidebar
 * destinations and the pages that are only reached from the header, such as
 * the profile and notifications.
 */
export const appPages: AppPage[] = [
    {
        name: 'Overview',
        description: 'Platform totals, recent activity, and shortcuts.',
        path: routes.admin.dashboard,
        icon: SquaresFour,
        roles: ['admin'],
        group: 'Administration',
    },
    {
        name: 'People',
        description: 'Invite people, change roles, and manage accounts.',
        path: routes.admin.users,
        icon: UsersThreeIcon,
        roles: ['admin'],
        group: 'Administration',
    },
    {
        name: 'Courses',
        description: 'Every course on the platform, read-only.',
        path: routes.admin.courses,
        icon: Books,
        roles: ['admin'],
        group: 'Administration',
    },
    {
        name: 'Classes',
        description: 'Every class, its instructor, and its live room.',
        path: routes.admin.classrooms,
        icon: ChalkboardTeacherIcon,
        roles: ['admin'],
        group: 'Administration',
    },
    {
        name: 'Assistant',
        description: 'Ask questions about platform totals.',
        path: routes.admin.assistant,
        icon: Robot,
        roles: ['admin'],
        group: 'Administration',
    },

    {
        name: 'Overview',
        description: 'Your teaching day at a glance.',
        path: routes.instructor.dashboard,
        icon: SquaresFour,
        roles: ['instructor'],
        group: 'Teaching',
    },
    {
        name: 'Classes',
        description: 'Your classes, live rooms, and join keys.',
        path: routes.instructor.classrooms,
        icon: ChalkboardTeacherIcon,
        roles: ['instructor'],
        group: 'Teaching',
    },
    {
        name: 'Students',
        description: 'Everyone enrolled in your classes.',
        path: routes.instructor.students,
        icon: StudentIcon,
        roles: ['instructor'],
        group: 'Teaching',
    },
    {
        name: 'Attendance',
        description: 'Attendance totals and registers across your classes.',
        path: routes.instructor.attendance,
        icon: CalendarCheck,
        roles: ['instructor'],
        group: 'Teaching',
    },
    {
        name: 'My courses',
        description: 'Create courses and edit their curriculum.',
        path: routes.instructor.courses,
        icon: Books,
        roles: ['instructor'],
        group: 'Teaching',
    },
    {
        name: 'Assignments',
        description: 'Create assignments and grade submissions.',
        path: routes.instructor.assignments,
        icon: ClipboardText,
        roles: ['instructor'],
        group: 'Teaching',
    },
    {
        name: 'Payouts',
        description: 'Stripe payouts, fees, and your earnings.',
        path: routes.instructor.payouts,
        icon: WalletIcon,
        roles: ['instructor'],
        group: 'Teaching',
    },
    {
        name: 'Assistant',
        description: 'Plan lessons and ask about your courses.',
        path: routes.instructor.assistant,
        icon: Robot,
        roles: ['instructor'],
        group: 'Teaching',
    },

    {
        name: 'Overview',
        description: 'Your classes, courses, and next steps.',
        path: routes.student.home,
        icon: HouseLine,
        roles: ['student'],
        group: 'My classroom',
    },
    {
        name: 'My courses',
        description: 'Courses you are enrolled in and your progress.',
        path: routes.student.courses,
        icon: Books,
        roles: ['student'],
        group: 'My classroom',
    },
    {
        name: 'My classes',
        description: 'Your classes, live rooms, and join keys.',
        path: routes.student.classrooms,
        icon: ChalkboardTeacherIcon,
        roles: ['student'],
        group: 'My classroom',
    },
    {
        name: 'Assignments',
        description: 'Homework, due dates, and your submissions.',
        path: routes.student.assignments,
        icon: ClipboardText,
        roles: ['student'],
        group: 'My classroom',
    },
    {
        name: 'Attendance',
        description: 'Your attendance history and time in class.',
        path: routes.student.attendance,
        icon: CalendarCheck,
        roles: ['student'],
        group: 'My classroom',
    },
    {
        name: 'Materials',
        description: 'Files shared in your courses.',
        path: routes.student.materials,
        icon: FilePdf,
        roles: ['student'],
        group: 'My classroom',
    },
    {
        name: 'Assistant',
        description: 'Ask about lessons and get study help.',
        path: routes.student.assistant,
        icon: Robot,
        roles: ['student'],
        group: 'My classroom',
    },

    {
        name: 'Profile',
        description: 'Your name, email, password, and account details.',
        path: routes.profile,
        icon: UserCircle,
        roles: ['admin', 'instructor', 'student'],
        group: 'Account',
    },
    {
        name: 'Notifications',
        description: 'Alerts about joins, calls, assignments, and payments.',
        path: routes.notifications,
        icon: Bell,
        roles: ['admin', 'instructor', 'student'],
        group: 'Account',
    },
];
