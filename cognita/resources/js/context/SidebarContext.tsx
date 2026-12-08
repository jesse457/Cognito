import { usePage } from '@inertiajs/react';
import { createContext, useContext, useEffect, useMemo, useState } from 'react';
import type { SharedProps } from '@/types';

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
    /** Roles for the signed-in account, read once from the shared Inertia props. */
    roles: string[];
    /** The account's primary role, or null when nobody is signed in. */
    role: string | null;
};

const SidebarContext = createContext<SidebarContextType | undefined>(undefined);

/**
 * Normalize role names coming from the backend: a plain string, an array of
 * strings, or an array of `{ name }` objects (Laravel's serialized Role model).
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

export const useSidebar = () => {
    const context = useContext(SidebarContext);

    if (!context) {
        throw new Error('useSidebar must be used within a SidebarProvider');
    }

    return context;
};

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

    const [isExpanded, setIsExpanded] = useState(true);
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
        setIsExpanded((prev) => !prev);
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
