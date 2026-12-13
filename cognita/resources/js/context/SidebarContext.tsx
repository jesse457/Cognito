import { usePage } from '@inertiajs/react';
import { createContext, useContext, useEffect, useMemo, useState } from 'react';
import type { SharedProps } from '@/types';

/**
 * Sidebar state and actions provided by SidebarProvider.
 *
 * @property isExpanded - Whether the desktop sidebar is expanded.
 * @property isMobileOpen - Whether the mobile sidebar is open.
 * @property isHovered - Whether the pointer is over the sidebar.
 * @property activeItem - The identifier of the active sidebar item, or null.
 * @property openSubmenu - The identifier of the open submenu, or null.
 * @property toggleSidebar - Toggles the desktop sidebar.
 * @property toggleMobileSidebar - Toggles the mobile sidebar.
 * @property setIsHovered - Sets whether the pointer is over the sidebar.
 * @property setActiveItem - Sets the active sidebar item.
 * @property toggleSubmenu - Opens a submenu, or closes it when it is already open.
 * @property roles - Roles for the signed-in account, read from the shared Inertia props.
 * @property role - The account primary role, or null when nobody is signed in.
 */
type SidebarContextType = {
    isExpanded: boolean;
    isMobileOpen: boolean;
    isHovered: boolean;
    activeItem: string | null;
    openSubmenu: string | null;
    toggleSidebar: () => void;
    toggleMobileSidebar: () => void;
    setIsHovered: (isHovered: boolean) => void;
    setActiveItem: (item: string | null) => void;
    toggleSubmenu: (item: string) => void;
    roles: string[];
    role: string | null;
};

const SidebarContext = createContext<SidebarContextType | undefined>(undefined);

/**
 * Converts role values from the backend to role names.
 *
 * Accepts a string, an array of strings, or an array of objects with a name
 * property.
 *
 * @param raw - The role value to convert.
 * @returns The role names. Returns an empty array for unsupported values.
 */
const normalizeRoles = (raw: unknown): string[] => {
    if (!raw) {
        return [];
    }

    if (typeof raw === 'string') {
        return [raw];
    }

    if (!Array.isArray(raw)) {
        return [];
    }

    return raw
        .map((role) =>
            typeof role === 'string'
                ? role
                : typeof role === 'object' && role !== null && 'name' in role
                  ? String((role as { name: unknown }).name)
                  : '',
        )
        .filter(Boolean);
};

/**
 * Returns the sidebar context.
 *
 * @returns The sidebar state and actions.
 * @throws {Error} When used outside SidebarProvider.
 */
export const useSidebar = () => {
    const context = useContext(SidebarContext);

    if (!context) {
        throw new Error('useSidebar must be used within a SidebarProvider');
    }

    return context;
};

/**
 * Provides sidebar state to descendant components.
 *
 * @param props - Provider props.
 * @param props.children - The components that receive the sidebar context.
 * @returns The provider element.
 */
export const SidebarProvider: React.FC<{ children: React.ReactNode }> = ({
    children,
}) => {
    const { props } = usePage<SharedProps>();
    const authUser = props.auth?.user ?? null;
    const extraRoles = (props.auth as { roles?: unknown } | undefined)?.roles;

    const { roles, role } = useMemo(() => {
        const names = normalizeRoles(extraRoles ?? authUser?.roles ?? authUser?.role);
        const primary = authUser?.role ?? names[0] ?? null;

        return { roles: names.length > 0 ? names : primary === null ? [] : [primary], role: primary };
    }, [authUser, extraRoles]);

    // The collapsed preference survives reloads; expanded is the default.
    const [isExpanded, setIsExpanded] = useState(
        () => typeof window === 'undefined' || window.localStorage.getItem('cognita.sidebar') !== 'collapsed',
    );
    const [isMobileOpen, setIsMobileOpen] = useState(false);
    const [isMobile, setIsMobile] = useState(false);
    const [isHovered, setIsHovered] = useState(false);
    const [activeItem, setActiveItem] = useState<string | null>(null);
    const [openSubmenu, setOpenSubmenu] = useState<string | null>(null);

    useEffect(() => {
        const handleResize = () => {
            const mobile = window.innerWidth < 768;
            setIsMobile(mobile);

            if (!mobile) {
                setIsMobileOpen(false);
            }
        };

        handleResize();
        window.addEventListener('resize', handleResize);

        return () => {
            window.removeEventListener('resize', handleResize);
        };
    }, []);

    const toggleSidebar = () => {
        setIsExpanded((prev) => {
            const next = !prev;

            try {
                window.localStorage.setItem('cognita.sidebar', next ? 'expanded' : 'collapsed');
            } catch {
                // Storage can be unavailable (private mode); the toggle still works.
            }

            return next;
        });
    };

    const toggleMobileSidebar = () => {
        setIsMobileOpen((prev) => !prev);
    };

    const toggleSubmenu = (item: string) => {
        setOpenSubmenu((prev) => (prev === item ? null : item));
    };

    return (
        <SidebarContext.Provider
            value={{
                isExpanded: isMobile ? false : isExpanded,
                isMobileOpen,
                isHovered,
                activeItem,
                openSubmenu,
                toggleSidebar,
                toggleMobileSidebar,
                setIsHovered,
                setActiveItem,
                toggleSubmenu,
                roles,
                role,
            }}
        >
            {children}
        </SidebarContext.Provider>
    );
};
