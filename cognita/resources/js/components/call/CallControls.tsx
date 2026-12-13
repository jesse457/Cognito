import {
    ChartBar,
    ChatCircleDots,
    ClipboardText,
    DotsThree,
    EyeSlash,
    FlagCheckered,
    HandPalm,
    LockSimple,
    Microphone,
    MicrophoneSlash,
    MonitorArrowUp,
    PhoneDisconnect,
    Record,
    SpeakerHigh,
    SquaresFour,
    Stop,
    Users,
} from '@phosphor-icons/react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { formatClock } from '@/lib/recording';
import { cn } from '@/lib/utils';

/**
 * The side panel that is open in the call, or null when no panel is open.
 */
export type Panel = 'people' | 'comments' | 'polls' | 'assignments' | null;

interface CallControlsProps {
    micEnabled: boolean;
    canTalk: boolean;
    screenShareEnabled: boolean;
    canShareScreen: boolean;
    handRaised: boolean;
    boardOpen: boolean;
    panel: Panel;
    audioBlocked: boolean;
    participantCount: number;
    commentCount: number;
    pollCount: number;
    assignmentCount: number;
    canAssign: boolean;
    recording: boolean;
    recordingSeconds: number;
    canRecord: boolean;
    onToggleRecording: () => void;
    onToggleMic: () => void;
    onToggleScreenShare: () => void;
    onToggleHand: () => void;
    onToggleBoard: () => void;
    onPanel: (panel: Panel) => void;
    onEnableAudio: () => void;
    onLeave: () => void;
    onEndClass?: () => void;
    onHideControls?: () => void;
}

interface ControlButtonProps {
    icon: ReactNode;
    label: string;
    onClick?: () => void;
    active?: boolean;
    live?: boolean;
    danger?: boolean;
    pressed?: boolean;
    disabled?: boolean;
    badge?: ReactNode;
    badgeLive?: boolean;
    count?: number;
    title: string;
    ariaLabel?: string;
    className?: string;
}

/**
 * One button in the call control bar.
 *
 * On phones the bar is a thumb bar: icon over a 10px label, at least 48px
 * tall, counts shown as a small badge so buttons never widen. From md up
 * the same button lays out in a row with its label and count inline.
 *
 * @param props - Icon, label, state, and callbacks for the button.
 * @returns The control button element.
 */
function ControlButton({
    icon,
    label,
    onClick,
    active = false,
    live = false,
    danger = false,
    pressed,
    disabled = false,
    badge,
    badgeLive = false,
    count,
    title,
    ariaLabel,
    className,
}: ControlButtonProps) {
    return (
        <button
            type="button"
            onClick={onClick}
            disabled={disabled}
            className={cn(
                'callbar-btn',
                active && 'callbar-btn-on',
                live && 'callbar-btn-live',
                danger && 'callbar-btn-danger',
                className,
            )}
            aria-pressed={pressed}
            aria-disabled={disabled || onClick === undefined}
            aria-label={ariaLabel ?? label}
            title={title}
        >
            {icon}
            <span className="callbar-btn-label">{label}</span>
            {count !== undefined && count > 0 ? <span className="hidden tabular md:inline">{count}</span> : null}
            {badge !== undefined ? (
                <span className={cn('callbar-badge md:hidden', badgeLive && 'callbar-badge-live')} aria-hidden="true">
                    {badge}
                </span>
            ) : null}
        </button>
    );
}

interface SecondaryAction {
    key: string;
    icon: ReactNode;
    label: string;
    title: string;
    onClick: () => void;
    active?: boolean;
    live?: boolean;
    danger?: boolean;
    pressed?: boolean;
    badge?: ReactNode;
    badgeLive?: boolean;
    count?: number;
}

/**
 * The control bar pinned to the bottom of the call screen.
 *
 * The frequent actions (microphone, hand, board, people, leave) are always
 * visible as a thumb bar on phones. Everything else sits behind "More" in
 * a grid sheet there, and joins the same row inline from md up, where the
 * bar is a centred pill.
 *
 * @param props - Call state, counts, permissions, and callbacks.
 * @returns The call control bar element.
 */
export default function CallControls({
    micEnabled,
    canTalk,
    screenShareEnabled,
    canShareScreen,
    handRaised,
    boardOpen,
    panel,
    audioBlocked,
    participantCount,
    commentCount,
    pollCount,
    assignmentCount,
    canAssign,
    recording,
    recordingSeconds,
    canRecord,
    onToggleRecording,
    onToggleMic,
    onToggleScreenShare,
    onToggleHand,
    onToggleBoard,
    onPanel,
    onEnableAudio,
    onLeave,
    onEndClass,
    onHideControls,
}: CallControlsProps) {
    const [moreOpen, setMoreOpen] = useState(false);

    useEffect(() => {
        if (!moreOpen) {
            return;
        }

        function onKey(event: KeyboardEvent): void {
            if (event.key === 'Escape') {
                setMoreOpen(false);
            }
        }

        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, [moreOpen]);

    function togglePanel(next: Panel): void {
        setMoreOpen(false);
        onPanel(panel === next ? null : next);
    }

    const secondary: SecondaryAction[] = [
        {
            key: 'share',
            icon: (
                <MonitorArrowUp size={20} weight={screenShareEnabled ? 'fill' : 'regular'} aria-hidden="true" />
            ),
            label: screenShareEnabled ? 'Stop' : 'Share',
            title: !canShareScreen
                ? 'Raise your hand and wait for the instructor to open your microphone before sharing'
                : screenShareEnabled
                  ? 'Stop sharing your screen'
                  : 'Share your screen with the class',
            active: screenShareEnabled,
            pressed: screenShareEnabled,
            onClick: () => {
                setMoreOpen(false);

                if (canShareScreen) {
                    onToggleScreenShare();
                }
            },
        },
        {
            key: 'comments',
            icon: <ChatCircleDots size={20} aria-hidden="true" />,
            label: 'Comments',
            title: 'Class comments',
            active: panel === 'comments',
            pressed: panel === 'comments',
            badge: commentCount > 0 ? commentCount : undefined,
            count: commentCount,
            onClick: () => togglePanel('comments'),
        },
        {
            key: 'polls',
            icon: <ChartBar size={20} aria-hidden="true" />,
            label: 'Polls',
            title: 'Live polls',
            active: panel === 'polls',
            pressed: panel === 'polls',
            badge: pollCount > 0 ? pollCount : undefined,
            badgeLive: pollCount > 0,
            count: pollCount,
            onClick: () => togglePanel('polls'),
        },
        ...(canAssign
            ? [
                  {
                      key: 'assign',
                      icon: <ClipboardText size={20} aria-hidden="true" />,
                      label: 'Assign',
                      title: 'Set work for the class',
                      active: panel === 'assignments',
                      pressed: panel === 'assignments',
                      badge: assignmentCount > 0 ? assignmentCount : undefined,
                      count: assignmentCount,
                      onClick: () => togglePanel('assignments'),
                  } satisfies SecondaryAction,
              ]
            : []),
        ...(canRecord
            ? [
                  {
                      key: 'record',
                      icon: recording ? (
                          <Stop size={20} weight="fill" aria-hidden="true" />
                      ) : (
                          <Record size={20} weight="fill" aria-hidden="true" />
                      ),
                      label: recording ? `Stop ${formatClock(recordingSeconds)}` : 'Record',
                      title: recording
                          ? 'Stop recording and download the file to this device'
                          : 'Record this lesson on this device. The recording is not uploaded.',
                      danger: recording,
                      pressed: recording,
                      onClick: () => {
                          setMoreOpen(false);
                          onToggleRecording();
                      },
                  } satisfies SecondaryAction,
              ]
            : []),
        ...(audioBlocked
            ? [
                  {
                      key: 'audio',
                      icon: <SpeakerHigh size={20} aria-hidden="true" />,
                      label: 'Sound',
                      title: 'The browser is holding playback until you allow it',
                      live: true,
                      onClick: () => {
                          setMoreOpen(false);
                          onEnableAudio();
                      },
                  } satisfies SecondaryAction,
              ]
            : []),
        ...(onHideControls !== undefined
            ? [
                  {
                      key: 'hide',
                      icon: <EyeSlash size={20} aria-hidden="true" />,
                      label: 'Hide',
                      title: 'Hide the controls and keep the board',
                      onClick: () => {
                          setMoreOpen(false);
                          onHideControls();
                      },
                  } satisfies SecondaryAction,
              ]
            : []),
        ...(onEndClass !== undefined
            ? [
                  {
                      key: 'end',
                      icon: <FlagCheckered size={20} weight="fill" aria-hidden="true" />,
                      label: 'End',
                      title: 'End the class for everyone',
                      danger: true,
                      onClick: () => {
                          setMoreOpen(false);
                          onEndClass();
                      },
                  } satisfies SecondaryAction,
              ]
            : []),
    ];

    const moreBadge = recording
        ? 'REC'
        : pollCount > 0
          ? pollCount
          : commentCount > 0
            ? commentCount
            : screenShareEnabled
              ? '•'
              : undefined;

    return (
        <div className="safe-bottom relative w-full shrink-0 px-2 pb-2 sm:px-3 md:flex md:justify-center">
            {moreOpen ? (
                <>
                    <button
                        type="button"
                        className="fixed inset-0 z-30 touch-manipulation md:hidden"
                        aria-label="Close more controls"
                        onClick={() => setMoreOpen(false)}
                    />
                    <div
                        className="sheet-in absolute inset-x-2 bottom-full z-40 mb-2 rounded-[22px] border border-stage-line bg-stage-raised/95 p-3 shadow-stage backdrop-blur md:hidden"
                        role="menu"
                        aria-label="More call controls"
                    >
                        <div className="grid grid-cols-4 gap-1.5">
                            {secondary.map((action) => (
                                <button
                                    key={action.key}
                                    type="button"
                                    onClick={action.onClick}
                                    className="relative flex min-h-16 touch-manipulation flex-col items-center justify-center gap-1.5 rounded-2xl px-1 py-2 text-[11px] font-medium text-stage-ink/80 transition hover:bg-stage-ink/10 active:scale-[0.96]"
                                    aria-pressed={action.pressed}
                                    title={action.title}
                                >
                                    <span
                                        className={cn(
                                            'relative flex h-11 w-11 items-center justify-center rounded-full bg-stage-ink/10',
                                            (action.active || action.pressed) && 'bg-stage-ink text-stage',
                                            action.live && 'bg-stage-live/20 text-stage-live',
                                            action.danger && 'bg-stage-danger text-stage',
                                        )}
                                    >
                                        {action.icon}
                                        {action.badge !== undefined ? (
                                            <span
                                                className={cn(
                                                    'callbar-badge',
                                                    action.badgeLive && 'callbar-badge-live',
                                                )}
                                                aria-hidden="true"
                                            >
                                                {action.badge}
                                            </span>
                                        ) : null}
                                    </span>
                                    <span className="tabular max-w-full truncate">{action.label}</span>
                                </button>
                            ))}
                        </div>
                    </div>
                </>
            ) : null}

            <div className="callbar" role="toolbar" aria-label="Call controls">
                <ControlButton
                    className="flex-1 md:flex-none"
                    onClick={() => (canTalk ? onToggleMic() : onToggleHand())}
                    icon={
                        !canTalk ? (
                            handRaised ? (
                                <HandPalm size={20} weight="fill" aria-hidden="true" />
                            ) : (
                                <LockSimple size={20} aria-hidden="true" />
                            )
                        ) : micEnabled ? (
                            <Microphone size={20} aria-hidden="true" />
                        ) : (
                            <MicrophoneSlash size={20} aria-hidden="true" />
                        )
                    }
                    label={!canTalk ? (handRaised ? 'Hand up' : 'Ask') : micEnabled ? 'Mute' : 'Unmute'}
                    live={canTalk && micEnabled}
                    danger={canTalk && !micEnabled}
                    pressed={canTalk ? micEnabled : handRaised}
                    title={
                        !canTalk
                            ? handRaised
                                ? 'Your hand is raised. Your instructor can open your microphone.'
                                : 'Raise your hand to ask your instructor to let you talk'
                            : micEnabled
                              ? 'Mute your microphone'
                              : 'Unmute your microphone'
                    }
                />

                <ControlButton
                    className="flex-1 md:flex-none"
                    onClick={onToggleHand}
                    icon={<HandPalm size={20} weight={handRaised ? 'fill' : 'regular'} aria-hidden="true" />}
                    label={handRaised ? 'Hand up' : 'Hand'}
                    active={handRaised}
                    pressed={handRaised}
                    title={handRaised ? 'Lower your hand' : 'Raise your hand'}
                />

                <ControlButton
                    className="flex-1 md:flex-none"
                    onClick={onToggleBoard}
                    icon={<SquaresFour size={20} weight={boardOpen ? 'fill' : 'regular'} aria-hidden="true" />}
                    label={boardOpen ? 'Hide' : 'Board'}
                    active={boardOpen}
                    pressed={boardOpen}
                    title="Show or hide the shared board"
                />

                <ControlButton
                    className="flex-1 md:flex-none"
                    onClick={() => togglePanel('people')}
                    icon={<Users size={20} aria-hidden="true" />}
                    label="People"
                    active={panel === 'people'}
                    pressed={panel === 'people'}
                    badge={participantCount}
                    count={participantCount}
                    title="Participants"
                />

                {/* Secondary actions: inline in the pill from md up. */}
                <span className="hidden items-center gap-1.5 md:flex">
                    {secondary.map((action) => (
                        <ControlButton
                            key={action.key}
                            icon={action.icon}
                            label={action.label}
                            active={action.active}
                            live={action.live}
                            danger={action.danger}
                            pressed={action.pressed}
                            badge={action.badge}
                            badgeLive={action.badgeLive}
                            count={action.count}
                            title={action.title}
                            onClick={action.onClick}
                        />
                    ))}
                </span>

                <ControlButton
                    className="flex-1 md:hidden"
                    onClick={() => setMoreOpen((open) => !open)}
                    icon={<DotsThree size={20} weight="bold" aria-hidden="true" />}
                    label="More"
                    active={moreOpen}
                    pressed={moreOpen}
                    badge={moreBadge}
                    badgeLive={recording || pollCount > 0}
                    title="More call controls"
                    ariaLabel="More call controls"
                />

                <ControlButton
                    className="flex-1 md:flex-none md:px-4"
                    onClick={onLeave}
                    danger
                    icon={<PhoneDisconnect size={20} weight="fill" aria-hidden="true" />}
                    label="Leave"
                    title={onEndClass === undefined ? 'Leave the call' : 'Leave the call without ending the class'}
                />
            </div>
        </div>
    );
}
