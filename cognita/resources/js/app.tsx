import { createInertiaApp } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import { ToastProvider } from '@/components/ui/Toast';
import { ThemeProvider } from '@/hooks/useTheme';
import CommunityShell from '@/layouts/CommunityShell';
import DashboardShell from '@/layouts/DashboardShell';
import GuestShell from '@/layouts/GuestShell';

const appName = import.meta.env.VITE_APP_NAME || 'Cognita';

/** Pages that bring their own chrome. */
const BARE_PAGES = ['LiveCall/Room'];

/** Guest pages share the split brand/auth layout. */
const GUEST_PAGES = ['Welcome', 'Auth/SignIn', 'Auth/Register'];

/** The community has its own shell; everything else signed-in is a dashboard. */
const COMMUNITY_PREFIXES = ['Community/', 'Questions/'];

const withBare = (page: ReactNode) => page;

const withGuest = (page: ReactNode) => <GuestShell>{page}</GuestShell>;

const withCommunity = (page: ReactNode) => <CommunityShell>{page}</CommunityShell>;

const withDashboard = (page: ReactNode) => <DashboardShell>{page}</DashboardShell>;

/**
 * Which shell a page wears.
 *
 * These wrappers are defined once at module scope so the layout identity is
 * stable — a fresh arrow function per visit would remount the shell on every
 * navigation.
 */
function shellFor(name: string): (page: ReactNode) => ReactNode {
    if (BARE_PAGES.includes(name)) {
        return withBare;
    }

    if (GUEST_PAGES.includes(name)) {
        return withGuest;
    }

    if (COMMUNITY_PREFIXES.some((prefix) => name.startsWith(prefix))) {
        return withCommunity;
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
        // Theme and toasts sit above the page shell so any page can use them.
        createRoot(el).render(
            <ThemeProvider>
                <ToastProvider>
                    <App {...props} />
                </ToastProvider>
            </ThemeProvider>,
        );
    },
    progress: {
        color: '#00b87c',
    },
});
