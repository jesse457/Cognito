import { ArrowsIn, ArrowsOut } from '@phosphor-icons/react';
import { useRef } from 'react';
import ParticipantTile from '@/components/call/ParticipantTile';
import ScreenShareView from '@/components/call/ScreenShareView';
import { useFullscreen } from '@/hooks/useFullscreen';
import type { CallParticipant } from '@/realtime';

/**
 * Shows the participants in the call.
 *
 * When no participant is sharing a screen, participants are shown in a grid.
 * When a participant is sharing a screen in grid layout, the shared screen
 * is shown above a strip of participant tiles. In strip layout, participants
 * are shown in a strip beside the board.
 *
 * The grid layout can be shown fullscreen on any device: the native
 * Fullscreen API where the browser offers it, and a fixed edge-to-edge
 * overlay where it does not (iPhone Safari). Tapping the expand button —
 * or double-tapping / double-clicking the stage — toggles it.
 *
 * @param props - Participants, raised hands, and layout.
 * @param props.participants - The participants in the call.
 * @param props.hands - The identities of participants who have a raised hand.
 * @param props.layout - Whether to show participants in a grid or in a strip.
 * @param props.onScreenShareSize - Called with the size in CSS pixels at which the shared screen is drawn, so the transport can request a suitable video size.
 * @returns The participant area for the current layout.
 */
export default function CallStage({
    participants,
    hands,
    layout,
    onScreenShareSize,
}: {
    participants: CallParticipant[];
    hands: Set<string>;
    layout: 'grid' | 'strip';
    onScreenShareSize?: (width: number, height: number) => void;
}) {
    const shell = useRef<HTMLDivElement | null>(null);
    const fullscreen = useFullscreen(shell);

    const sharing = participants.find((participant) => participant.screenShare !== null) ?? null;

    if (layout === 'strip') {
        return (
            <div className="participant-strip">
                {participants.map((participant) => (
                    <ParticipantTile
                        key={participant.identity}
                        participant={participant}
                        handRaised={hands.has(participant.identity)}
                        layout="strip"
                    />
                ))}
            </div>
        );
    }

    const content =
        sharing !== null ? (
            <div className="flex min-h-0 flex-1 flex-col gap-2 px-2 py-2 sm:px-3 sm:py-3">
                <ScreenShareView participant={sharing} onSize={onScreenShareSize} />

                <div className="no-scrollbar flex shrink-0 snap-x gap-2 overflow-x-auto overscroll-x-contain pb-1">
                    {participants.map((participant) => (
                        <div key={participant.identity} className="w-[132px] shrink-0 snap-start sm:w-[148px]">
                            <ParticipantTile
                                participant={participant}
                                handRaised={hands.has(participant.identity)}
                                layout="strip"
                            />
                        </div>
                    ))}
                </div>
            </div>
        ) : (
            // One column on phones: each face stays large enough to read, and the
            // grid scrolls inside the stage instead of shrinking tiles to thumbnails.
            <Grid participants={participants} hands={hands} />
        );

    return (
        <div
            ref={shell}
            onDoubleClick={fullscreen.toggle}
            className={
                fullscreen.active
                    ? 'stage-shell-immersive touch-manipulation'
                    : 'relative flex min-h-0 flex-1 touch-manipulation flex-col'
            }
        >
            {content}

            <button
                type="button"
                onClick={fullscreen.toggle}
                className="absolute top-3 right-3 z-30 inline-flex h-11 w-11 touch-manipulation items-center justify-center rounded-full bg-stage-ink/75 text-stage shadow-stage backdrop-blur transition hover:bg-stage-ink hover:text-stage active:scale-95 sm:top-4 sm:right-4"
                aria-label={fullscreen.active ? 'Exit fullscreen' : 'View fullscreen'}
                aria-pressed={fullscreen.active}
                title={fullscreen.active ? 'Exit fullscreen (Esc)' : 'View fullscreen'}
            >
                {fullscreen.active ? (
                    <ArrowsIn size={18} aria-hidden="true" />
                ) : (
                    <ArrowsOut size={18} aria-hidden="true" />
                )}
            </button>
        </div>
    );
}

/**
 * The participant video grid.
 *
 * @param props - Participants and raised hands.
 * @param props.participants - The participants in the call.
 * @param props.hands - The identities of participants who have a raised hand.
 * @returns The scrollable participant grid.
 */
function Grid({ participants, hands }: { participants: CallParticipant[]; hands: Set<string> }) {
    const columns =
        participants.length <= 1
            ? 'max-w-[560px] grid-cols-1'
            : 'grid-cols-1 min-[480px]:grid-cols-2 sm:grid-cols-3';

    return (
        <div className="flex min-h-0 flex-1 items-start justify-center overflow-y-auto overscroll-contain px-2 py-2 sm:px-3 sm:py-3 lg:items-center">
            <div className={`grid w-full gap-2 lg:gap-3 ${columns}`}>
                {participants.map((participant) => (
                    <ParticipantTile
                        key={participant.identity}
                        participant={participant}
                        handRaised={hands.has(participant.identity)}
                    />
                ))}
            </div>
        </div>
    );
}
