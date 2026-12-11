import { X } from '@phosphor-icons/react';
import { useState } from 'react';
import type { ReactNode } from 'react';

/**
 * A dismissible notice shown at the top of a dashboard.
 *
 * The notice stays hidden for the rest of the current page visit after the
 * user dismisses it.
 *
 * @param props - The notice content.
 * @param props.children - The notice text to show.
 * @returns The notice element, or null when it has been dismissed.
 */
export default function DashboardNotice({ children }: { children: ReactNode }) {
    const [visible, setVisible] = useState(true);

    if (!visible) {
        return null;
    }

    return (
        <div className="flex items-start gap-3 rounded-xl bg-brand-soft px-4 py-3 text-[13px] leading-relaxed font-medium text-brand-strong dark:text-brand">
            <p className="min-w-0 flex-1">{children}</p>
            <button
                type="button"
                onClick={() => setVisible(false)}
                className="-mt-0.5 -mr-1 rounded-md p-1 text-brand-strong/70 transition hover:bg-brand/10 hover:text-brand-strong dark:text-brand/80"
                aria-label="Dismiss message"
            >
                <X size={14} weight="bold" aria-hidden="true" />
            </button>
        </div>
    );
}
