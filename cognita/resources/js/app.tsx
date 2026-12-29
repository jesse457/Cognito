import { createInertiaApp, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import { ThemeProvider } from '@/hooks/useTheme';
import { notify } from '@/lib/alerts';
import { errorCodeSuffix } from '@/lib/http';
import ModalHost from '@/components/ui/ModalHost';
import DashboardShell from '@/layouts/DashboardShell';
import EditorShell from '@/layouts/EditorShell';
import GuestShell from '@/layouts/GuestShell';

const appName = import.meta.env.VITE_APP_NAME || 'Cognita';

/** Pages rendered without a shell. */
const BARE_PAGES = ['LiveCall/Room'];

/** Pages rendered inside the guest shell. */
const GUEST_PAGES = ['Welcome', 'Auth/SignIn', 'Auth/Register', 'Auth/ForgotPassword', 'Auth/ResetPassword', 'Error'];

const withBare = (page: ReactNode) => page;

const withGuest = (page: ReactNode) => <GuestShell>{page}</GuestShell>;

const withDashboard = (page: ReactNode) => <DashboardShell>{page}</DashboardShell>;

const withEditor = (page: ReactNode) => <EditorShell>{page}</EditorShell>;

/**
 * Returns the layout wrapper for a page.
 *
 * The wrappers are defined once at module scope so that their identity does
 * not change. A new wrapper on every navigation would remount the layout.
 *
 * @param name - The Inertia page name.
 * @returns A function that renders the page inside the selected layout.
 */
function shellFor(name: string): (page: ReactNode) => ReactNode {
    if (BARE_PAGES.includes(name)) {
        return withBare;
    }

    if (name === 'Instructor/CourseEditor') {
        return withEditor;
    }

    if (GUEST_PAGES.includes(name)) {
        return withGuest;
    }

    return withDashboard;
}

createInertiaApp({
    title: (title) => (title ? `${title} · ${appName}` : appName),
    resolve: (name) => {
        const pages = import.meta.glob('./pages/**/*.tsx', { eager: true });
        const page = pages[`./pages/${name}.tsx`] as
            | {
                  default: React.ComponentType & {
                      layout?: (page: React.ReactNode) => React.ReactNode;
                  };
              }
            | undefined;

        if (!page) {
            throw new Error(`Page not found: ${name}`);
        }

        page.default.layout = shellFor(name);

        return page;
    },
    setup({ el, App, props }) {
        // Show a safe alert for failed page visits and include the HTTP
        // status as an error code. Server errors never expose the response
        // body, because it can contain internal details. The 419 page-expired
        // response is handled by Inertia's own retry dialog.
        router.on('httpException', (event) => {
            const response = event.detail.response as { status?: number; data?: { message?: string } };
            const status = response.status ?? 500;

            if (status === 419) {
                return;
            }

            const server = status < 500 ? response.data?.message?.trim() : undefined;
            const message = status >= 500
                ? 'Something went wrong on our side. Please try again in a moment, or go back and open the page again.'
                : status === 429
                  ? 'You are doing that too quickly. Wait a moment and try again.'
                  : server !== undefined && server !== ''
                    ? server
                    : 'That did not work. Please try again.';

            void notify({
                title: status >= 500 ? 'That page could not be loaded' : 'That did not work',
                text: `${message}${errorCodeSuffix(status)}`,
                tone: 'error',
                duration: 7_000,
            });
        });

        router.on('networkError', () => {
            void notify({
                title: 'No connection',
                text: 'We could not reach the server. Check your connection and try again.',
                tone: 'error',
                duration: 7_000,
            });
        });

        createRoot(el).render(
            <ThemeProvider>
                <App {...props} />
                <ModalHost />
            </ThemeProvider>,
        );
    },
    // Show navigation progress after a short delay, so fast visits do not
    // flash the progress bar.
    progress: {
        delay: 150,
        color: '#00a87c',
        showSpinner: true,
    },
});
