import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import type { ReactNode } from 'react';

/** Theme mode selected by the user. */
export type ThemeMode = 'system' | 'light' | 'dark';

/** Theme applied after resolving the system mode. */
type ResolvedTheme = 'light' | 'dark';

/**
 * Theme state provided by ThemeProvider.
 *
 * @property mode - The selected theme mode.
 * @property resolved - The theme currently applied.
 * @property setMode - Sets the theme mode and saves it.
 * @property cycle - Selects the next theme mode in the order system, light, dark.
 */
interface ThemeContextValue {
    mode: ThemeMode;
    resolved: ResolvedTheme;
    setMode: (mode: ThemeMode) => void;
    cycle: () => void;
}

const STORAGE_KEY = 'cognita.theme';
const MODES: ThemeMode[] = ['system', 'light', 'dark'];

const ThemeContext = createContext<ThemeContextValue | null>(null);

function isMode(value: string | null): value is ThemeMode {
    return value === 'system' || value === 'light' || value === 'dark';
}

function preferredTheme(): ResolvedTheme {
    if (typeof window === 'undefined') {
        return 'light';
    }

    return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
}

function storedMode(): ThemeMode {
    if (typeof window === 'undefined') {
        return 'system';
    }

    const value = window.localStorage.getItem(STORAGE_KEY);

    return isMode(value) ? value : 'system';
}

function applyTheme(theme: ResolvedTheme): void {
    if (typeof document === 'undefined') {
        return;
    }

    const root = document.documentElement;

    root.classList.toggle('dark', theme === 'dark');
    root.dataset.theme = theme;
    root.style.colorScheme = theme;
    document.querySelector('meta[name="theme-color"]')?.setAttribute('content', theme === 'dark' ? '#0a0f14' : '#f5f8f9');
}

/**
 * Provides the theme mode and applies the resolved theme to the document.
 *
 * The theme follows the operating system until the user selects a mode.
 * The live call page reads the dark class on the html element, so both use
 * the same resolved theme.
 *
 * @param props - Provider props.
 * @param props.children - The components that receive the theme context.
 * @returns The provider element.
 */
export function ThemeProvider({ children }: { children: ReactNode }) {
    const [mode, setModeState] = useState<ThemeMode>(storedMode);
    const [systemTheme, setSystemTheme] = useState<ResolvedTheme>(preferredTheme);

    const resolved = mode === 'system' ? systemTheme : mode;

    useEffect(() => {
        const media = window.matchMedia('(prefers-color-scheme: dark)');

        function onChange(): void {
            setSystemTheme(media.matches ? 'dark' : 'light');
        }

        onChange();
        media.addEventListener('change', onChange);

        return () => media.removeEventListener('change', onChange);
    }, []);

    useEffect(() => {
        applyTheme(resolved);
    }, [resolved]);

    const setMode = useCallback((next: ThemeMode) => {
        setModeState(next);

        try {
            window.localStorage.setItem(STORAGE_KEY, next);
        } catch {
            // Storage can be unavailable in private browsing. The selected
            // mode still applies for this visit.
        }
    }, []);

    const cycle = useCallback(() => {
        const index = MODES.indexOf(mode);
        setMode(MODES[(index + 1) % MODES.length]);
    }, [mode, setMode]);

    const value = useMemo<ThemeContextValue>(() => ({ mode, resolved, setMode, cycle }), [mode, resolved, setMode, cycle]);

    return <ThemeContext.Provider value={value}>{children}</ThemeContext.Provider>;
}

/**
 * Returns the theme context.
 *
 * @returns The current theme mode, resolved theme, and theme actions.
 * @throws {Error} When used outside ThemeProvider.
 */
export function useTheme(): ThemeContextValue {
    const context = useContext(ThemeContext);

    if (context === null) {
        throw new Error('useTheme must be used inside ThemeProvider');
    }

    return context;
}
