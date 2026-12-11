import ParticipantTile from '@/components/call/ParticipantTile';
import ScreenShareView from '@/components/call/ScreenShareView';
import type { CallParticipant } from '@/realtime';

/**
 * Shows the participants in the call.
 *
 * When no participant is sharing a screen, participants are shown in a grid.
 * When a participant is sharing a screen in grid layout, the shared screen
 * is shown above a strip of participant tiles. In strip layout, participants
 * are shown in a strip beside the board.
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
    const sharing = participants.find((participant) => participant.screenShare !== null) ?? null;

    if (layout === 'grid' && sharing !== null) {
        return (
            <div className="flex min-h-0 flex-1 flex-col gap-2 px-3 py-3">
                <ScreenShareView participant={sharing} onSize={onScreenShareSize} />

                <div className="flex shrink-0 gap-2 overflow-x-auto pb-1">
                    {participants.map((participant) => (
                        <div key={participant.identity} className="w-[148px] shrink-0">
                            <ParticipantTile
                                participant={participant}
                                handRaised={hands.has(participant.identity)}
                                layout="strip"
                            />
                        </div>
                    ))}
                </div>
            </div>
        );
    }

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

    return (
        <div className="flex min-h-0 flex-1 items-center justify-center px-3 py-3">
            <div className="grid w-full max-w-[900px] grid-cols-2 gap-2 sm:grid-cols-3 lg:gap-3">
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
