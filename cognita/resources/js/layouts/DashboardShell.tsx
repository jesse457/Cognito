import { Link, usePage } from '@inertiajs/react';
import { CaretLineLeft, CaretLineRight, ChatsCircle, List } from '@phosphor-icons/react';
import type { ReactNode } from 'react';
import AppSidebar, { isActive, navItems } from '@/components/AppSideBar';
import { SidebarProvider, useSidebar } from '@/context/SidebarContext';
import { AccountMenu, ShellFooter, SkipLink } from '@/layouts/chrome';
import { routes } from '@/lib/routes';
import ErrorBanner from '@/components/ui/ErrorBanner';
import Flash from '@/components/ui/Flash';
import type { SharedProps } from '@/types';

/**
 * Shows a dimmed backdrop behind the mobile sidebar when the sidebar is open.
 *
 * @returns The backdrop button, or null when the mobile sidebar is closed.
 */
function Backdrop(): ReactNode {
    const { isMobileOpen, toggleMobileSidebar } = useSidebar();

    if (!isMobileOpen) {
        return null;
    }

    return (
        <button
            type="button"
            className="fixed inset-0 z-40 cursor-default bg-ink/40 backdrop-blur-sm lg:hidden"
            onClick={toggleMobileSidebar}
            aria-label="Close menu"
        />
    );
}

/**
 * Renders the dashboard layout when a user is signed in.
 *
 * When no user is signed in, only the page content is shown.
 *
 * @param props.children - The page content shown inside this layout.
 * @returns The dashboard layout, or only the page content when no user is signed in.
 */
function DashboardFrame({ children }: { children: ReactNode }): ReactNode {
    const page = usePage<SharedProps>();
    const { appName, auth } = page.props;
    const user = auth?.user ?? null;
    const path = page.url.split('?')[0] ?? '/';
    const { isExpanded, isHovered, isMobileOpen, toggleSidebar, toggleMobileSidebar } = useSidebar();

    if (user === null) {
        return <>{children}</>;
    }

    const showRail = isExpanded || isHovered;
    const current = navItems.find((item) => isActive(path, item.path, item.exact));

    const toggleRail = (): void => {
        if (window.innerWidth >= 1024) {
            toggleSidebar();
        } else {
            toggleMobileSidebar();
        }
    };

    return (
        <div className="min-h-[100dvh] bg-canvas">
            <SkipLink />

            <AppSidebar />
            <Backdrop />

            <div
                className={`flex min-h-[100dvh] flex-col transition-[margin-left] duration-200 ease-out motion-reduce:transition-none ${
                    showRail ? 'lg:ml-[290px]' : 'lg:ml-[90px]'
                } ${isMobileOpen ? 'ml-0' : ''}`}
            >
                <header className="sticky top-0 z-30 flex h-16 items-center gap-3 border-b border-line bg-canvas/95 px-4 backdrop-blur-md sm:px-6">
                    <button
                        type="button"
                        onClick={toggleRail}
                        className="btn btn-quiet btn-icon btn-sm"
                        aria-label="Toggle sidebar"
                        aria-expanded={isExpanded || isMobileOpen}
                    >
                        <span className="lg:hidden">
                            <List size={20} aria-hidden="true" />
                        </span>
                        <span className="hidden lg:inline-flex">
                            {isExpanded ? (
                                <CaretLineLeft size={18} aria-hidden="true" />
                            ) : (
                                <CaretLineRight size={18} aria-hidden="true" />
                            )}
                        </span>
                    </button>

                    <p className="truncate text-[13.5px] font-semibold text-ink">
                        {current?.name ?? 'Dashboard'}
                    </p>

                    <div className="ml-auto flex items-center gap-1.5">
                        <AccountMenu user={user} />
                    </div>
                </header>

                <main id="main" className="flex-1">
                    <div className="mx-auto w-full max-w-[1440px] px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
                        <div className="flex flex-col gap-6">
                            <Flash />
                            <ErrorBanner />
                            {children}
                        </div>
                    </div>
                </main>

                <ShellFooter
                    appName={appName}
                    right={
                        user.role === 'instructor'
                            ? 'Each class has one live room and one shared board.'
                            : 'Students join each class with its key.'
                    }
                />
            </div>
        </div>
    );
}

/**
 * Layout for dashboard pages.
 *
 * This shell provides the sidebar context and renders the dashboard frame.
 *
 * @param props.children - The page content shown inside this layout.
 * @returns The dashboard layout.
 */
export default function DashboardShell({ children }: { children: ReactNode }): ReactNode {
    return (
        <SidebarProvider>
            <DashboardFrame>{children}</DashboardFrame>
        </SidebarProvider>
    );
}
