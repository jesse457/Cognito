import { Info, Warning, WarningCircle } from '@phosphor-icons/react';
import { cn } from '@/lib/utils';

/**
 * One notice shown under the call stage.
 *
 * @property id - Unique identifier for the notice.
 * @property tone - The severity of the notice. It selects the color and icon.
 * @property title - The notice text shown to the user.
 * @property description - Optional additional text shown after the title.
 * @property action - Optional button shown with the notice.
 * @property action.label - The button label.
 * @property action.onClick - Called when the button is clicked.
 */
export interface Notice {
    id: string;
    tone: 'info' | 'warn' | 'error';
    title: string;
    description?: string;
    action?: { label: string; onClick: () => void };
}

const TONE = {
    info: {
        icon: Info,
        className: 'border-stage-ink/12 bg-stage-ink/5 text-stage-ink/75',
    },
    warn: {
        icon: Warning,
        className: 'border-stage-warn/35 bg-stage-warn/10 text-stage-warn',
    },
    error: {
        icon: WarningCircle,
        className: 'border-stage-danger/40 bg-stage-danger/10 text-stage-danger',
    },
} as const;

/**
 * Shows the call notices that apply at the moment.
 *
 * Notices describe conditions that are currently true, such as a blocked
 * microphone or a lost connection. Messages about a single past event are
 * shown as toasts instead.
 *
 * @param props - The notices to show.
 * @param props.notices - The current notices. An empty list shows nothing.
 * @returns The list of notices, or null when there are no notices.
 */
export default function CallNotices({ notices }: { notices: Notice[] }) {
    if (notices.length === 0) {
        return null;
    }

    return (
        <div className="flex flex-col gap-1.5" aria-live="polite">
            {notices.map((notice) => {
                const tone = TONE[notice.tone];
                const Icon = tone.icon;

                return (
                    <div
                        key={notice.id}
                        role={notice.tone === 'error' ? 'alert' : 'status'}
                        className={cn(
                            'notice-in flex items-center gap-2 rounded-xl border px-2.5 py-1.5 text-[11.5px] leading-snug sm:px-3 sm:py-2 sm:text-[12px] sm:leading-relaxed',
                            tone.className,
                        )}
                    >
                        <Icon size={15} className="shrink-0" aria-hidden="true" />
                        <p className="min-w-0 flex-1">
                            <span className="font-medium">{notice.title}</span>
                            {notice.description ? <span className="opacity-70"> {notice.description}</span> : null}
                        </p>
                        {notice.action ? (
                            <button
                                type="button"
                                onClick={notice.action.onClick}
                                className="inline-flex min-h-8 shrink-0 touch-manipulation items-center rounded-full bg-stage-ink/10 px-2.5 text-[11px] font-medium transition hover:bg-stage-ink/20"
                            >
                                {notice.action.label}
                            </button>
                        ) : null}
                    </div>
                );
            })}
        </div>
    );
}
