/**
 * Components shared by all layouts.
 *
 * This file contains the skip link, the brand link, the account badge,
 * the account menu, the sign-out button, the layout footer, and the
 * sign-in link. Layouts import these components instead of repeating them.
 */
import { Link } from '@inertiajs/react';
import { Books, CaretDown, ChatsCircle, HouseLine, SignOut, UserCircle } from '@phosphor-icons/react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import Avatar from '@/components/ui/Avatar';
import ThemeToggle from '@/components/ui/ThemeToggle';
import { signOut } from '@/lib/alerts';
import { routes } from '@/lib/routes';
import { cn } from '@/lib/utils';
import type { AuthUser } from '@/types';

/**
 * A navigation entry.
 *
 * The tuple contains a label, an href, and a function that returns true
 * when the current path matches this entry. Use `exact` for a landing
 * page. Use `section` for a page and all pages under it.
 */
export type NavEntry = [label: string, href: string, matches: (path: string) => boolean];

/**
 * Returns a matcher that only matches the given href.
 *
 * @param href - The path to match exactly.
 * @returns A function that returns true when the path equals href.
 */
export const exact = (href: string): NavEntry[2] => (path: string) => path === href;

/**
 * Returns a matcher that matches the given href and all paths under it.
 *
 * @param href - The base path to match.
 * @returns A function that returns true when the path equals href or starts with href followed by a slash.
 */
export const section = (href: string): NavEntry[2] => (path: string) =>
    path === href || path.startsWith(`${href}/`);

/**
 * Shows a link that lets keyboard users skip to the main content.
 *
 * The link is hidden until it receives focus.
 *
 * @returns The skip link.
 */
export function SkipLink(): ReactNode {
    return (
        <a
            href="#main"
            className="sr-only focus:not-sr-only focus:absolute focus:top-3 focus:left-3 focus:z-50 focus:rounded-lg focus:bg-brand focus:px-4 focus:py-2 focus:text-sm focus:text-brand-ink"
        >
            Skip to content
        </a>
    );
}

/**
 * Shows the brand mark and name as a link to the home page.
 *
 * When `compact` is true, the name is hidden on narrow screens. Pass
 * `compact={false}` to always show the name.
 *
 * @param props.appName - The application name shown next to the mark.
 * @param props.href - The destination of the link.
 * @param props.subtitle - Optional text shown below the application name.
 * @param props.showName - Whether to show the application name.
 * @param props.compact - Whether to hide the name on narrow screens.
 * @returns The brand link.
 */
export function BrandLink({
    appName,
    href = routes.dashboard,
    subtitle,
    showName = true,
    compact = true,
}: {
    appName: string;
    href?: string;
    subtitle?: string;
    showName?: boolean;
    compact?: boolean;
}): ReactNode {
    return (
        <Link href={href} className="flex items-center gap-2.5" aria-label={`${appName} home`}>
            <span className="brand-mark shrink-0" aria-hidden="true">
                C
            </span>
            {showName ? (
                <span className={cn('leading-tight', compact && 'hidden sm:block')}>
                    <span className="block text-[14px] font-semibold tracking-[-0.01em]">{appName}</span>
                    {subtitle ? (
                        <span className="block text-[11px] font-medium text-ink-soft">{subtitle}</span>
                    ) : null}
                </span>
            ) : null}
        </Link>
    );
}

/**
 * Shows the signed-in user's avatar, name, and role.
 *
 * @param props.user - The signed-in user.
 * @returns The account badge.
 */
export function AccountBadge({ user }: { user: AuthUser }): ReactNode {
    return (
        <div className="flex min-w-0 items-center gap-2.5">
            <Avatar name={user.name} src={user.avatar_url} size="sm" />
            <div className="min-w-0 leading-tight">
                <p className="max-w-[18ch] truncate text-[12.5px] font-medium text-ink">{user.name}</p>
                <p className="truncate text-[11px] text-ink-soft">{user.role_label}</p>
            </div>
        </div>
    );
}

/**
 * Shows the account menu button and dropdown.
 *
 * The menu shows the user's name and email, links to the profile page,
 * a theme toggle, and a sign-out button.
 *
 * @param props.user - The signed-in user.
 * @returns The account menu.
 */
export function AccountMenu({ user }: { user: AuthUser }): ReactNode {
    const [open, setOpen] = useState(false);
    const wrapper = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (! open) {
            return;
        }

        const onPointerDown = (event: MouseEvent): void => {
            if (wrapper.current !== null && ! wrapper.current.contains(event.target as Node)) {
                setOpen(false);
            }
        };

        const onKeyDown = (event: KeyboardEvent): void => {
            if (event.key === 'Escape') {
                setOpen(false);
            }
        };

        document.addEventListener('mousedown', onPointerDown);
        document.addEventListener('keydown', onKeyDown);

        return () => {
            document.removeEventListener('mousedown', onPointerDown);
            document.removeEventListener('keydown', onKeyDown);
        };
    }, [open]);

    const dashboardHref = user.role === 'admin'
        ? routes.admin.dashboard
        : user.role === 'instructor'
            ? routes.instructor.dashboard
            : routes.student.home;

    const links = [
        { label: 'Your profile', href: routes.profile, icon: UserCircle },
       
    ];

    return (
        <div className="relative" ref={wrapper}>
            <button
                type="button"
                onClick={() => setOpen((value) => ! value)}
                aria-haspopup="menu"
                aria-expanded={open}
                aria-label={`Account menu for ${user.name}`}
                className={cn(
                    'flex items-center gap-2 rounded-lg px-1.5 py-1 transition-colors hover:bg-surface-sunken',
                    open && 'bg-surface-sunken',
                )}
            >
                <Avatar name={user.name} src={user.avatar_url} size="sm" />
                <span className="hidden max-w-[16ch] truncate text-[12.5px] font-medium text-ink md:block">
                    {user.name}
                </span>
                <CaretDown
                    size={12}
                    className={cn(
                        'hidden text-ink-soft transition-transform duration-200 md:block',
                        open && 'rotate-180',
                    )}
                    aria-hidden="true"
                />
            </button>

            <div
                role="menu"
                aria-label="Account"
                aria-hidden={!open}
                inert={!open}
                data-open={open}
                className="menu-panel absolute top-[calc(100%+8px)] right-0 z-50 w-[250px] overflow-hidden rounded-xl border border-line bg-surface shadow-float"
            >
                    <div className="border-b border-line px-3.5 py-3">
                        <div className="flex items-center gap-2.5">
                            <Avatar name={user.name} src={user.avatar_url} size="md" />
                            <div className="min-w-0">
                                <p className="truncate text-[13px] font-semibold text-ink">{user.name}</p>
                                <p className="truncate text-[11.5px] text-ink-soft">{user.email}</p>
                            </div>
                        </div>
                        <span className="chip chip-neutral mt-2.5">{user.role_label}</span>
                    </div>

                    <nav className="flex flex-col gap-0.5 p-1.5" aria-label="Account links">
                        {links.map(({ label, href, icon: Icon }) => (
                            <Link
                                key={label}
                                href={href}
                                role="menuitem"
                                onClick={() => setOpen(false)}
                                className="flex h-8 items-center gap-2.5 rounded-lg px-2.5 text-[12.5px] text-ink-muted transition-colors hover:bg-surface-sunken hover:text-ink"
                            >
                                <Icon size={15} className="shrink-0 text-ink-soft" aria-hidden="true" />
                                {label}
                            </Link>
                        ))}
                    </nav>

                    <div className="border-t border-line p-1.5">
                        <ThemeToggle showLabel className="border-0 bg-transparent hover:bg-surface-sunken" />
                        <button
                            type="button"
                            role="menuitem"
                            onClick={() => {
                                setOpen(false);
                                void signOut();
                            }}
                            className="flex h-8 w-full items-center gap-2.5 rounded-lg px-2.5 text-[12.5px] text-danger transition-colors hover:bg-danger-soft"
                        >
                            <SignOut size={15} className="shrink-0" aria-hidden="true" />
                            Sign out
                        </button>
                    </div>
            </div>
        </div>
    );
}

/**
 * Shows a button that signs the current user out.
 *
 * @returns The sign-out button.
 */
export function SignOutButton(): ReactNode {
    return (
        <button
            type="button"
            className="btn btn-quiet btn-icon btn-sm"
            onClick={() => void signOut()}
            title="Sign out"
            aria-label="Sign out"
        >
            <SignOut size={16} aria-hidden="true" />
        </button>
    );
}

/**
 * Shows the footer at the bottom of a layout.
 *
 * @param props.appName - The application name shown on the left.
 * @param props.right - The text shown on the right side of the footer.
 * @returns The layout footer.
 */
export function ShellFooter({ appName, right }: { appName: string; right: string }): ReactNode {
    return (
        <footer className="border-t border-line px-4 py-4 text-[11px] text-ink-soft sm:px-6">
            <div className="mx-auto flex w-full max-w-[1240px] flex-wrap items-center justify-between gap-2">
                <span>{appName} provides courses, classes and live group calls.</span>
                <span>{right}</span>
            </div>
        </footer>
    );
}

/**
 * Shows a sign-in link for visitors who are not signed in.
 *
 * @returns The sign-in link.
 */
export function SignInLink(): ReactNode {
    return (
        <Link href={routes.login} className="btn btn-primary btn-sm">
            Sign in
        </Link>
    );
}
