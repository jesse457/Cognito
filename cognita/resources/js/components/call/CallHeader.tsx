import {
    ArrowLeft,
    CalendarCheck,
    Check,
    Copy,
    HandPalm,
    SpeakerHigh,
    SpeakerSlash,
    Users,
} from '@phosphor-icons/react';
import BackLink from '@/components/ui/BackLink';
import { formatClock } from '@/lib/recording';
import { cn } from '@/lib/utils';

interface CallHeaderProps {
    name: string;
    course: string | null;
    instructor: string | null;
    joinCode: string;
    backUrl: string;
    attendanceUrl: string | null;
    inCall: boolean;
    reconnecting: boolean;
    participantCount: number;
    raisedHands: number;
    soundMuted: boolean;
    copied: boolean;
    recording: boolean;
    recordingSeconds: number;
    onToggleSound: () => void;
    onCopyKey: () => void;
    onShowHands: () => void;
}

/**
 * The header shown at the top of the call screen.
 *
 * The header shows the class name, course, and instructor. It also shows
 * the class key, live and recording status, raised hands, participant
 * count, and the notification sound toggle.
 *
 * @param props - Class details, call state, and callbacks.
 * @param props.name - The name of the class.
 * @param props.course - The course name, or null when the class has no course.
 * @param props.instructor - The instructor name, or null when not available.
 * @param props.joinCode - The class key shown and copied from the header.
 * @param props.backUrl - The URL that the back button links to.
 * @param props.attendanceUrl - The URL of the instructor attendance register. Null for participants who cannot see it.
 * @param props.inCall - Whether the local participant is in the call.
 * @param props.reconnecting - Whether the call connection is being re established.
 * @param props.participantCount - The number of participants in the call.
 * @param props.raisedHands - The number of raised hands.
 * @param props.soundMuted - Whether notification sounds are muted.
 * @param props.copied - Whether the class key was just copied.
 * @param props.recording - Whether the lesson is being recorded on this device.
 * @param props.recordingSeconds - The elapsed recording time in seconds.
 * @param props.onToggleSound - Called to turn notification sounds on or off.
 * @param props.onCopyKey - Called to copy the class key.
 * @param props.onShowHands - Called to open the participants panel at the raised hands list.
 * @returns The call header element.
 */
export default function CallHeader({
    name,
    course,
    instructor,
    joinCode,
    backUrl,
    attendanceUrl,
    inCall,
    reconnecting,
    participantCount,
    raisedHands,
    soundMuted,
    copied,
    recording,
    recordingSeconds,
    onToggleSound,
    onCopyKey,
    onShowHands,
}: CallHeaderProps) {
    return (
        <header className="safe-top flex min-h-14 shrink-0 items-center gap-1.5 border-b border-stage-line px-2 pb-1 sm:gap-3 sm:px-4 sm:pb-0">
            <BackLink
                fallback={backUrl}
                className="call-control h-11 min-w-11 shrink-0 px-2 sm:h-9 sm:min-w-9"
                aria-label="Back"
            >
                <ArrowLeft size={18} aria-hidden="true" />
            </BackLink>

            <div className="min-w-0 flex-1">
                <p className="truncate text-[13px] font-semibold text-stage-ink">{name}</p>
                <p className="hidden truncate text-[11px] text-stage-ink/50 min-[420px]:block">
                    {[course, instructor].filter(Boolean).join(' · ') || 'Live class'}
                </p>
            </div>

            {inCall ? (
                <span
                    className={cn(
                        'stage-chip shrink-0 sm:inline-flex',
                        reconnecting ? 'stage-chip-warn' : 'stage-chip-live',
                    )}
                    role="status"
                >
                    <span className="live-dot" aria-hidden="true" />
                    <span className="hidden sm:inline">{reconnecting ? 'Reconnecting' : 'Live'}</span>
                    <span className="sr-only sm:hidden">{reconnecting ? 'Reconnecting' : 'Live now'}</span>
                </span>
            ) : null}

            {inCall && recording ? (
                <span className="stage-chip stage-chip-rec shrink-0" title="Recording to this device" role="status">
                    <span className="live-dot" aria-hidden="true" />
                    <span className="hidden sm:inline">REC</span>
                    <span className="tabular">{formatClock(recordingSeconds)}</span>
                </span>
            ) : null}

            {raisedHands > 0 ? (
                <button
                    type="button"
                    onClick={onShowHands}
                    className="stage-chip stage-chip-warn min-h-8 shrink-0 touch-manipulation transition hover:brightness-110"
                    title={`${raisedHands} hand(s) raised. Open the participants panel.`}
                >
                    <HandPalm size={13} weight="fill" aria-hidden="true" />
                    <span className="tabular">{raisedHands}</span>
                    <span className="hidden sm:inline">Hand{raisedHands === 1 ? '' : 's'}</span>
                </button>
            ) : null}

            <button
                type="button"
                onClick={onCopyKey}
                className="call-control h-11 shrink-0 gap-1.5 px-2.5 text-[11px] sm:h-8 sm:px-2.5"
                title={`Copy the class key ${joinCode}`}
                aria-label={`Copy the class key ${joinCode}`}
            >
                <span className="hidden font-mono tracking-[0.18em] min-[480px]:inline">{joinCode}</span>
                {copied ? <Check size={15} aria-hidden="true" /> : <Copy size={15} aria-hidden="true" />}
            </button>

            {attendanceUrl !== null ? (
                <a
                    href={attendanceUrl}
                    target="_blank"
                    rel="noreferrer"
                    className="call-control h-11 min-w-11 shrink-0 px-2 sm:h-9 sm:min-w-9"
                    title="Attendance for this class. Opens in a new tab so the call stays open."
                    aria-label="Open attendance in a new tab"
                >
                    <CalendarCheck size={17} aria-hidden="true" />
                </a>
            ) : null}

            {inCall ? (
                <span className="stage-chip hidden shrink-0 lg:inline-flex" title="People in this call">
                    <Users size={12} aria-hidden="true" />
                    {participantCount}
                </span>
            ) : null}

            <button
                type="button"
                onClick={onToggleSound}
                className={cn('call-control h-11 min-w-11 shrink-0 px-2 sm:h-9 sm:min-w-9', soundMuted && 'text-stage-ink/50')}
                aria-pressed={!soundMuted}
                title={soundMuted ? 'Turn notification sounds on' : 'Turn notification sounds off'}
                aria-label={soundMuted ? 'Turn notification sounds on' : 'Turn notification sounds off'}
            >
                {soundMuted ? <SpeakerSlash size={17} aria-hidden="true" /> : <SpeakerHigh size={17} aria-hidden="true" />}
            </button>
        </header>
    );
}
