import {
    ChartBar,
    ChatCircleDots,
    ClipboardText,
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

/**
 * The control bar shown at the bottom of the call screen.
 *
 * The bar contains the microphone, screen share, hand, board, recording,
 * panel, and leave controls for the current participant.
 *
 * @param props - Call state, counts, permissions, and callbacks.
 * @param props.micEnabled - Whether the local microphone is on.
 * @param props.canTalk - Whether the participant is allowed to publish audio.
 * @param props.screenShareEnabled - Whether the local screen is being shared.
 * @param props.canShareScreen - Whether the participant is allowed to share their screen.
 * @param props.handRaised - Whether the local participant has a raised hand.
 * @param props.boardOpen - Whether the shared board is open.
 * @param props.panel - The side panel that is currently open, or null.
 * @param props.audioBlocked - Whether the browser is holding audio playback until the user allows it.
 * @param props.participantCount - The number of participants in the call.
 * @param props.commentCount - The number of comments posted in the call.
 * @param props.pollCount - The number of polls in the call.
 * @param props.assignmentCount - The number of assignments set during the call.
 * @param props.canAssign - Instructor only. Whether the current user can set assignments from the call.
 * @param props.recording - Whether the lesson is being recorded on this device.
 * @param props.recordingSeconds - The elapsed recording time in seconds.
 * @param props.canRecord - Instructor only. Whether this browser can record the lesson on this device.
 * @param props.onToggleRecording - Called to start or stop recording.
 * @param props.onToggleMic - Called to mute or unmute the microphone, or to raise or lower the hand when talking is not allowed.
 * @param props.onToggleScreenShare - Called to start or stop sharing the screen.
 * @param props.onToggleHand - Called to raise or lower the hand.
 * @param props.onToggleBoard - Called to show or hide the shared board.
 * @param props.onPanel - Called with the panel to open, or null to close the open panel.
 * @param props.onEnableAudio - Called when the user allows audio playback.
 * @param props.onLeave - Called when the participant leaves the call.
 * @param props.onEndClass - Instructor only. Called to end the class session for everyone.
 * @param props.onHideControls - Called in fullscreen view to hide the call controls. Shown only in fullscreen view.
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
    return (
        <div className="safe-bottom flex justify-center px-3 pb-3">
            <div className="callbar">
                <button
                    type="button"
                    onClick={canTalk ? onToggleMic : onToggleHand}
                    className={cn(
                        'call-control',
                        !canTalk ? 'text-stage-ink/50' : micEnabled ? 'call-control-live' : 'call-control-danger',
                    )}
                    aria-pressed={canTalk && micEnabled}
                    aria-disabled={!canTalk}
                    title={
                        !canTalk
                            ? handRaised
                                  ? 'Your hand is raised. Your instructor can open your microphone.'
                                  : 'Raise your hand to ask your instructor to let you talk'
                            : micEnabled
                              ? 'Mute your microphone'
                              : 'Unmute your microphone'
                    }
                >
                    {!canTalk ? (
                        handRaised ? (
                            <HandPalm size={17} weight="fill" aria-hidden="true" />
                        ) : (
                            <LockSimple size={17} aria-hidden="true" />
                        )
                    ) : micEnabled ? (
                        <Microphone size={17} aria-hidden="true" />
                    ) : (
                        <MicrophoneSlash size={17} aria-hidden="true" />
                    )}
                    <span className="hidden sm:inline">
                        {!canTalk ? (handRaised ? 'Hand raised' : 'Ask to talk') : micEnabled ? 'Mute' : 'Unmute'}
                    </span>
                </button>

                <button
                    type="button"
                    onClick={canShareScreen ? onToggleScreenShare : undefined}
                    className={cn(
                        'call-control',
                        !canShareScreen && 'opacity-40',
                        screenShareEnabled && 'call-control-on',
                    )}
                    aria-pressed={screenShareEnabled}
                    aria-disabled={!canShareScreen}
                    title={
                        !canShareScreen
                            ? 'Raise your hand and wait for the instructor to open your microphone before sharing'
                            : screenShareEnabled
                              ? 'Stop sharing your screen'
                              : 'Share your screen with the class'
                    }
                >
                    <MonitorArrowUp size={17} weight={screenShareEnabled ? 'fill' : 'regular'} aria-hidden="true" />
                    <span className="hidden sm:inline">{screenShareEnabled ? 'Stop share' : 'Share'}</span>
                </button>

                <button
                    type="button"
                    onClick={onToggleHand}
                    className={cn('call-control', handRaised && 'bg-stage-warn/20 text-stage-warn hover:bg-stage-warn/30 hover:text-stage-warn')}
                    aria-pressed={handRaised}
                    title={handRaised ? 'Lower your hand' : 'Raise your hand'}
                >
                    <HandPalm size={17} weight={handRaised ? 'fill' : 'regular'} aria-hidden="true" />
                    <span className="hidden sm:inline">{handRaised ? 'Hand up' : 'Hand'}</span>
                </button>

                <button
                    type="button"
                    onClick={onToggleBoard}
                    className={cn('call-control', boardOpen && 'call-control-on')}
                    aria-pressed={boardOpen}
                    title="Show or hide the shared board"
                >
                    <SquaresFour size={17} weight={boardOpen ? 'fill' : 'regular'} aria-hidden="true" />
                    <span className="hidden sm:inline">{boardOpen ? 'Hide board' : 'Board'}</span>
                </button>

                {canRecord ? (
                    <button
                        type="button"
                        onClick={onToggleRecording}
                        className={cn('call-control', recording && 'call-control-danger')}
                        aria-pressed={recording}
                        aria-label={recording ? 'Stop recording and save the file' : 'Record this lesson to this device'}
                        title={
                            recording
                                ? 'Stop recording and download the file to this device'
                                : 'Record this lesson on this device. The recording is not uploaded.'
                        }
                    >
                        {recording ? (
                            <Stop size={17} weight="fill" aria-hidden="true" />
                        ) : (
                            <Record size={17} weight="fill" aria-hidden="true" />
                        )}
                        <span className="hidden sm:inline">
                            {recording ? `Stop ${formatClock(recordingSeconds)}` : 'Record'}
                        </span>
                        {recording ? <span className="tabular sm:hidden">{formatClock(recordingSeconds)}</span> : null}
                    </button>
                ) : null}

                <button
                    type="button"
                    onClick={() => onPanel(panel === 'polls' ? null : 'polls')}
                    className={cn('call-control', panel === 'polls' && 'call-control-on')}
                    aria-pressed={panel === 'polls'}
                    title="Live polls"
                >
                    <ChartBar size={17} aria-hidden="true" />
                    <span className="hidden sm:inline">Polls</span>
                    {pollCount > 0 ? <span className="tabular">{pollCount}</span> : null}
                </button>

                {canAssign ? (
                    <button
                        type="button"
                        onClick={() => onPanel(panel === 'assignments' ? null : 'assignments')}
                        className={cn('call-control', panel === 'assignments' && 'call-control-on')}
                        aria-pressed={panel === 'assignments'}
                        title="Set work for the class"
                    >
                        <ClipboardText size={17} aria-hidden="true" />
                        <span className="hidden sm:inline">Assign</span>
                        {assignmentCount > 0 ? <span className="tabular">{assignmentCount}</span> : null}
                    </button>
                ) : null}

                <button
                    type="button"
                    onClick={() => onPanel(panel === 'comments' ? null : 'comments')}
                    className={cn('call-control', panel === 'comments' && 'call-control-on')}
                    aria-pressed={panel === 'comments'}
                    title="Class comments"
                >
                    <ChatCircleDots size={17} aria-hidden="true" />
                    <span className="hidden sm:inline">Comments</span>
                    {commentCount > 0 ? <span className="tabular">{commentCount}</span> : null}
                </button>

                <button
                    type="button"
                    onClick={() => onPanel(panel === 'people' ? null : 'people')}
                    className={cn('call-control', panel === 'people' && 'call-control-on')}
                    aria-pressed={panel === 'people'}
                    title="Participants"
                >
                    <Users size={17} aria-hidden="true" />
                    <span className="tabular">{participantCount}</span>
                </button>

                {onHideControls !== undefined ? (
                    <button
                        type="button"
                        onClick={onHideControls}
                        className="call-control"
                        title="Hide the controls and keep the board"
                    >
                        <EyeSlash size={17} aria-hidden="true" />
                        <span className="hidden sm:inline">Hide</span>
                    </button>
                ) : null}

                {audioBlocked ? (
                    <button
                        type="button"
                        onClick={onEnableAudio}
                        className="call-control call-control-live"
                        title="The browser is holding playback until you allow it"
                    >
                        <SpeakerHigh size={17} aria-hidden="true" />
                        <span className="hidden sm:inline">Enable sound</span>
                    </button>
                ) : null}

                {onEndClass !== undefined ? (
                    <button
                        type="button"
                        onClick={onEndClass}
                        className="call-control call-control-danger px-4"
                        title="End the class for everyone"
                    >
                        <FlagCheckered size={17} weight="fill" aria-hidden="true" />
                        <span className="hidden sm:inline">End class</span>
                    </button>
                ) : null}

                <button
                    type="button"
                    onClick={onLeave}
                    className={cn('call-control px-4', onEndClass === undefined && 'call-control-danger')}
                    title={onEndClass === undefined ? 'Leave the call' : 'Leave the call without ending the class'}
                >
                    <PhoneDisconnect size={17} weight="fill" aria-hidden="true" />
                    <span className="hidden sm:inline">Leave</span>
                </button>
            </div>
        </div>
    );
}
