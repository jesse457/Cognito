import type { RecordingResult } from '@/lib/recording';
import type { BoardState } from '@/types';
import type { BoardMessage, CallMessage, CallRole, FrameSender, PresenceFrame } from './protocol';

/** Call server check types returned by every provider. */
export type { DoctorCheck, DoctorReport } from '@/lib/api';

/**
 * Interfaces between the call page and a realtime transport.
 *
 * A transport converts provider events into connection status changes,
 * participant updates, device state changes, and board, presence, and
 * comment frames. The call page uses only these interfaces.
 */

/** Connection state reported by a transport. */
export type ConnectionStatus = 'idle' | 'connecting' | 'connected' | 'reconnecting' | 'disconnected' | 'error';

/** Stage of a call join in progress. */
export type JoinPhase = 'permission' | 'signal' | 'media';

/**
 * A participant in a call, as reported by a transport.
 *
 * @property identity - The participant identity.
 * @property name - The participant display name.
 * @property isLocal - Whether this participant is the local user.
 * @property isSpeaking - Whether the participant is currently speaking.
 * @property micEnabled - Whether the participant microphone is enabled.
 * @property canPublish - Whether the call server currently allows this
 *   participant to publish tracks.
 * @property screenShare - The screen share track published by this
 *   participant, or null when the participant is not sharing a screen.
 * @property role - The participant role.
 */
export interface CallParticipant {
    identity: string;
    name: string;
    isLocal: boolean;
    isSpeaking: boolean;
    micEnabled: boolean;
    canPublish: boolean;
    screenShare: MediaStreamTrack | null;
    role: CallRole;
}

/**
 * An attendance session for a call participant.
 *
 * @property id - The attendance session identifier.
 * @property classroom_id - The classroom the attendance record belongs to, used to build the ping and leave paths.
 */
export interface AttendanceSession {
    id: number;
    classroom_id: number;
}

/**
 * Call server configuration provided to the call page.
 *
 * @property driver - The name of the realtime provider driver.
 * @property configured - Whether provider credentials are configured.
 * @property signalUrl - The call server signaling URL.
 * @property secureUrl - The secure call server URL, or null when unavailable.
 * @property classroomId - The classroom id, used to build every call path with the shared route helpers.
 */
export interface RealtimeConfig {
    driver: string;
    configured: boolean;
    signalUrl: string;
    secureUrl: string | null;
    classroomId: number;
}

/**
 * Options passed to a transport when it is created.
 *
 * @property role - The role of the local participant.
 * @property tabSession - A per-tab value appended to the participant identity.
 * @property boardSession - The board session token the page loaded with, sent with the grant request so the server can skip re-sending board data the page already holds.
 * @property secureContext - Whether the page is in a secure context.
 * @property fallbackName - Display name to use when the server provides none.
 */
export interface TransportOptions {
    role: CallRole;
    tabSession: string;
    boardSession?: string | null;
    secureContext: boolean;
    fallbackName: string;
}

/**
 * The result of joining a call.
 *
 * @property identity - The participant identity assigned for this connection.
 * @property name - The participant display name.
 * @property role - The participant role assigned by the server.
 * @property session - The live session identifier, or null when no session is live.
 * @property board - The board state when the participant joined, or null.
 * @property attendance - The attendance session, or null when unavailable.
 */
export interface JoinResult {
    identity: string;
    name: string;
    role: CallRole;
    session: string | null;
    board: BoardState | null;
    attendance: AttendanceSession | null;
}

/**
 * An event emitted by a transport.
 *
 * Variants report connection status, join phase, notices, errors, call end,
 * participants, microphone state, screen share state, audio playback state,
 * board messages, presence frames, comments, and recording state.
 */
export type TransportEvent =
    | { type: 'status'; status: ConnectionStatus }
    | { type: 'phase'; phase: JoinPhase | null }
    | { type: 'notice'; message: string | null }
    | { type: 'error'; message: string }
    | { type: 'ended'; reason: string | null }
    | { type: 'participants'; participants: CallParticipant[] }
    | { type: 'microphone'; enabled: boolean }
    | { type: 'screenShare'; enabled: boolean }
    | { type: 'audio'; blocked: boolean }
    | { type: 'board'; message: BoardMessage; sender: FrameSender }
    | { type: 'presence'; frame: PresenceFrame }
    | { type: 'comment'; message: CallMessage; sender: FrameSender }
    | { type: 'recording'; state: 'started' }
    | { type: 'recording'; state: 'stopped'; result: RecordingResult | null };

/**
 * A realtime call transport.
 *
 * @property driver - The name of the transport driver.
 */
export interface CallTransport {
    readonly driver: string;

    /**
     * Subscribes to transport events.
     *
     * @param listener - Called for each transport event.
     * @returns A function that removes the subscription.
     */
    subscribe(listener: (event: TransportEvent) => void): () => void;

    /**
     * Joins the call room.
     *
     * @returns The join result for the local participant.
     */
    join(): Promise<JoinResult>;

    /**
     * Leaves the call room.
     *
     * @returns A promise that resolves when leaving is complete.
     */
    leave(): Promise<void>;

    /**
     * Enables or disables the local microphone.
     *
     * @param enabled - Whether the microphone should be enabled.
     * @returns A promise that resolves when the change is complete.
     */
    setMicrophone(enabled: boolean): Promise<void>;

    /**
     * Starts or stops publishing this device screen.
     *
     * @param enabled - Whether screen sharing should start.
     * @returns A promise that resolves when the change is complete.
     */
    setScreenShare(enabled: boolean): Promise<void>;

    /**
     * Reports the display size available for a remote screen share.
     *
     * The viewer calls this when the element showing a remote share has a
     * size, so that the transport can request a share size that fits the
     * display.
     *
     * @param width - The available width, in CSS pixels.
     * @param height - The available height, in CSS pixels.
     */
    requestScreenShareSize(width: number, height: number): void;

    /**
     * Enables audio playback after a user gesture.
     *
     * @returns A promise that resolves when playback is enabled or when the
     *   transport reports that playback is blocked.
     */
    enableAudio(): Promise<void>;

    /**
     * Sends a board message to other participants.
     *
     * @param message - The board message to send.
     * @param kind - Delivery mode. Defaults to reliable in implementations.
     */
    sendBoard(message: BoardMessage, kind?: 'reliable' | 'lossy'): void;

    /**
     * Sends a presence frame to other participants.
     *
     * @param frame - The presence frame to send.
     */
    sendPresence(frame: PresenceFrame): void;

    /**
     * Sends a call comment to other participants.
     *
     * @param message - The comment message to send.
     */
    sendComment(message: CallMessage): void;

    /**
     * Returns a diagnostic label for the current media path.
     *
     * @returns The media path label when the transport can determine it.
     *   Otherwise null.
     */
    mediaPath(): Promise<string | null>;

    /**
     * Starts a local recording of the call on this device.
     *
     * Audio and any shared screen are recorded in the browser. Nothing is
     * uploaded.
     *
     * @param title - The class title used in the recording.
     * @returns A promise that resolves when recording starts.
     */
    startRecording(title: string): Promise<void>;

    /**
     * Stops a local recording.
     *
     * @returns The finished recording, or null when no recording is running
     *   or no data was recorded.
     */
    stopRecording(): Promise<RecordingResult | null>;
}

/**
 * Creates a transport.
 *
 * @param config - The realtime configuration from the server.
 * @param options - Options for the local participant.
 * @returns A new transport instance.
 */
export type TransportFactory = (config: RealtimeConfig, options: TransportOptions) => CallTransport;
