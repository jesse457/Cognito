import { usePage } from '@inertiajs/react';
import { ArrowLeft } from '@phosphor-icons/react';
import type { ReactNode } from 'react';
import { AccountMenu, BrandLink, SkipLink } from '@/layouts/chrome';
import BackLink from '@/components/ui/BackLink';
import { routes } from '@/lib/routes';
import Flash from '@/components/ui/Flash';
import ErrorBanner from '@/components/ui/ErrorBanner';
import type { SharedProps } from '@/types';

/**
 * Layout for the course editor page.
 *
 * This shell has no sidebar. It shows a top bar with a link back to the
 * course list, the title of the course being edited, and the account menu.
 * The page content is shown below the top bar at full width. Only the
 * course editor uses this layout. All other pages use the dashboard layout.
 *
 * @param props.children - The page content shown inside this layout.
 * @returns The course editor layout.
 */
export default function EditorShell({ children }: { children: ReactNode }): ReactNode {
    const page = usePage<SharedProps & { course?: { title?: string } }>();
    const { appName, auth } = page.props;
    const user = auth?.user ?? null;
    const courseTitle = page.props.course?.title;

    return (
        <div className="flex min-h-[100dvh] flex-col bg-canvas">
            <SkipLink />

            <header className="sticky top-0 z-30 flex h-12 items-center gap-3 border-b border-line bg-canvas/95 px-4 backdrop-blur-md sm:px-6">
                <BackLink
                    fallback={routes.instructor.courses}
                    className="flex items-center gap-1.5 text-[13px] font-medium text-ink-muted transition hover:text-ink"
                >
                    <ArrowLeft size={15} aria-hidden="true" />
                    <span className="hidden sm:inline">Courses</span>
                </BackLink>

                <BrandLink appName={appName} showName={false} compact />

                {courseTitle ? (
                    <p className="min-w-0 flex-1 truncate text-center text-[13px] font-medium text-ink-muted">
                        <span className="hidden md:inline">Editing · </span>
                        {courseTitle}
                    </p>
                ) : (
                    <span className="flex-1" />
                )}

                {user !== null ? <AccountMenu user={user} /> : null}
            </header>

            <main id="main" className="flex-1">
                <div className="mx-auto flex w-full max-w-[1600px] flex-col gap-5 px-4 py-5 sm:px-6 lg:px-8">
                    <Flash />
                    <ErrorBanner />
                    {children}
                </div>
            </main>
        </div>
    );
}
