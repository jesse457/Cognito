import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { endClass as endClassRequest, leaveRoom, requestDoctor, restartRoom, touchRoom, type DoctorReport } from '@/lib/api';
import { ApiError } from '@/lib/http';
import { downloadRecording, recordingSupported, type RecordingResult } from '@/lib/recording';
import { playCue } from '@/lib/sound';
import {
    createCallTransport,
    joinError,
    type BoardMessage,
    type CallMessage,
    type CallParticipant,
    type CallRole,
    type CallTransport,
    type ConnectionStatus,
    type FrameSender,
    type JoinPhase,
    type PresenceFrame,
    type RealtimeConfig,
} from '@/realtime';
import type { BoardState } from '@/types';
import { useAttendance } from './useAttendance';

/** Interval in milliseconds for room heartbeat requests. */
const HEARTBEAT_MS = 20_000;
const MEDIA_POLL_MS = 4_000;

/**
 * Options for useCall.
 *
 * @property realtime - The realtime configuration from the server.
 * @property role - The role of the local participant.
 * @property tabSession - A per-tab value appended to the participant identity.
 * @property secureContext - Whether the page is in a secure context.
 * @property fallbackName - Display name to use when the server provides none.
 * @property initialSession - The live session identifier provided when the
 *   page was rendered, or null when no session was live.
 * @property onBoardFrame - Called when a board message is received.
 * @property onPresenceFrame - Called when a presence frame is received.
 * @property onComment - Called when a call comment is received.
 * @property onBoardState - Called when a board state is received from the server.
 */
export interface UseCallOptions {
    realtime: RealtimeConfig;
    role: CallRole;
    tabSession: string;
    secureContext: boolean;
    fallbackName: string;
    initialSession: string | null;
    onBoardFrame: (message: BoardMessage, sender: FrameSender) => void;
    onPresenceFrame: (frame: PresenceFrame) => void;
    onComment: (message: CallMessage, sender: FrameSender) => void;
    onBoardState: (board: BoardState) => void;
}

/**
 * Functions for sending call messages.
 *
 * @property board - Sends a board message.
 * @property presence - Sends a presence frame.
 * @property comment - Sends a call comment.
 */
export interface CallSenders {
    board: (message: BoardMessage, kind?: 'reliable' | 'lossy') => void;
    presence: (frame: PresenceFrame) => void;
    comment: (message: CallMessage) => void;
}

/**
 * Call state and actions returned by useCall.
 *
 * @property status - The current connection status.
 * @property inCall - Whether the local participant is in the call.
 * @property joining - Whether a join is in progress.
 * @property reconnecting - Whether the transport is reconnecting.
 * @property phase - The current join phase, or null when not joining.
 * @property error - The latest error message, or null.
 * @property notice - The latest notice message, or null.
 * @property participants - Participants currently in the call.
 * @property micEnabled - Whether the local microphone is enabled.
 * @property screenShareEnabled - Whether the local user is sharing a screen.
 * @property audioBlocked - Whether audio playback is blocked by the browser.
 * @property recording - Whether a local recording is running.
 * @property recordingSeconds - Seconds elapsed in the current recording.
 * @property lastRecording - The last finished recording after it is downloaded,
 *   or null when no recording has finished.
 * @property canRecord - Whether the local user, transport, and browser can record.
 * @property startRecording - Starts a local recording with the given title.
 * @property stopRecording - Stops the local recording and downloads the file.
 * @property mediaPath - A diagnostic label for the current media path, or null.
 * @property identity - The local participant identity, or null before joining.
 * @property name - The local participant display name.
 * @property session - The current live session identifier, or null.
 * @property doctor - The latest call server check report, or null.
 * @property doctorBusy - Whether a call server check is in progress.
 * @property driver - The name of the transport currently in use.
 * @property previewOnly - Whether the transport in use differs from the
 *   configured driver.
 * @property send - Functions for sending board, presence, and comment messages.
 * @property join - Joins the call.
 * @property leave - Leaves the call.
 * @property toggleMicrophone - Enables or disables the local microphone.
 * @property toggleScreenShare - Starts or stops local screen sharing.
 * @property reportScreenShareSize - Reports the display size of a remote
 *   screen share to the transport.
 * @property enableAudio - Enables audio playback after a user gesture.
 * @property runDoctor - Requests a call server check report.
 * @property startFreshRoom - Starts a new room without ending the call.
 * @property endClass - Ends the class session for all participants. For the
 *   instructor only.
 */
export interface CallApi {
    status: ConnectionStatus;
    inCall: boolean;
    joining: boolean;
    reconnecting: boolean;
    phase: JoinPhase | null;
    error: string | null;
    notice: string | null;
    participants: CallParticipant[];
    micEnabled: boolean;
    screenShareEnabled: boolean;
    audioBlocked: boolean;
    recording: boolean;
    recordingSeconds: number;
    lastRecording: RecordingResult | null;
    canRecord: boolean;
    startRecording: (title: string) => Promise<void>;
    stopRecording: () => Promise<void>;
    mediaPath: string | null;
    identity: string | null;
    name: string;
    session: string | null;
    doctor: DoctorReport | null;
    doctorBusy: boolean;
    driver: string;
    previewOnly: boolean;
    send: CallSenders;
    join: () => Promise<void>;
    leave: () => Promise<void>;
    toggleMicrophone: () => Promise<void>;
    toggleScreenShare: () => Promise<void>;
    reportScreenShareSize: (width: number, height: number) => void;
    enableAudio: () => Promise<void>;
    runDoctor: () => Promise<void>;
    startFreshRoom: () => Promise<void>;
    endClass: () => Promise<void>;
}

/**
 * Manages the call connection and call state for the page.
 *
 * The hook delegates the connection to the transport named by the server. It
 * sends room heartbeat requests while connected and exposes the state needed
 * by the page. Board state is managed by useBoard and presence frames are
 * managed by usePresence.
 *
 * @param options - The call options.
 * @returns The call state and actions.
 */
export function useCall(options: UseCallOptions): CallApi {
    const callbacks = useRef(options);
    callbacks.current = options;

    const transport = useTransport(options);
    const attendance = useAttendance();

    const [status, setStatus] = useState<ConnectionStatus>('idle');
    const [phase, setPhase] = useState<JoinPhase | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [notice, setNotice] = useState<string | null>(null);
    const [participants, setParticipants] = useState<CallParticipant[]>([]);
    const [micEnabled, setMicEnabled] = useState(false);
    const [screenShareEnabled, setScreenShareEnabled] = useState(false);
    const [audioBlocked, setAudioBlocked] = useState(false);
    const [mediaPath, setMediaPath] = useState<string | null>(null);
    const [identity, setIdentity] = useState<string | null>(null);
    const [name, setName] = useState(options.fallbackName);
    const [session, setSession] = useState<string | null>(options.initialSession);
    const [doctor, setDoctor] = useState<DoctorReport | null>(null);
    const [doctorBusy, setDoctorBusy] = useState(false);
    const [recording, setRecording] = useState(false);
    const [recordingSeconds, setRecordingSeconds] = useState(0);
    const [lastRecording, setLastRecording] = useState<RecordingResult | null>(null);

    // Each finished recording is downloaded once, regardless of which action
    // stopped it.
    const savedRecording = useRef<RecordingResult | null>(null);
    const saveRecording = useCallback((result: RecordingResult | null): void => {
        if (result === null || savedRecording.current === result) {
            return;
        }

        savedRecording.current = result;
        downloadRecording(result);
        setLastRecording(result);
    }, []);

    const heartbeat = useRef<number | null>(null);
    // Prevents concurrent join attempts with the same identity.
    const joining = useRef(false);
    // Last known session identifier. The heartbeat uses it to detect a
    // session that ended after this page joined.
    const sessionRef = useRef<string | null>(options.initialSession);
    const inCall = status === 'connected' || status === 'reconnecting';

    const stopHeartbeat = useCallback(() => {
        if (heartbeat.current !== null) {
            window.clearInterval(heartbeat.current);
            heartbeat.current = null;
        }
    }, []);

    const runDoctor = useCallback(async (): Promise<void> => {
        setDoctorBusy(true);
        setDoctor(await requestDoctor(options.realtime.classroomId));
        setDoctorBusy(false);
    }, [options.realtime.classroomId]);

    /**
     * Sends a room heartbeat and applies the returned room state.
     *
     * Ends the local call when the server reports that a previously live
     * session has ended, or when the server returns a conflict because the
     * account joined from another browser.
     */
    const touchRoomNow = useCallback(async (): Promise<void> => {
        try {
            const room = await touchRoom(options.realtime.classroomId, sessionRef.current);
            const previous = sessionRef.current;

            sessionRef.current = room.session;
            setSession(room.session);

            if (room.attendance !== null) {
                attendance.start(room.attendance);
            }

            if (room.board !== null) {
                callbacks.current.onBoardState(room.board);
            }

            // The session ended. Leave the call because board and attendance
            // state for the session are no longer available.
            if (previous !== null && room.session === null) {
                stopHeartbeat();
                attendance.stop();
                setStatus('idle');
                setPhase(null);
                setParticipants([]);
                setMicEnabled(false);
                setScreenShareEnabled(false);
                setAudioBlocked(false);
                setMediaPath(null);
                setError(null);
                setNotice('The instructor ended the class. This call is closed.');
                await transport.leave();
            }
        } catch (caught) {
            if (caught instanceof ApiError && caught.status === 409) {
                stopHeartbeat();
                attendance.stop();
                setStatus('idle');
                setPhase(null);
                setParticipants([]);
                setMicEnabled(false);
                setScreenShareEnabled(false);
                setAudioBlocked(false);
                setMediaPath(null);
                setError(caught.message);
                setNotice('This account joined the call in another browser. This tab has been disconnected.');
                await transport.leave();
            }

            /* Ignore other heartbeat failures. The next heartbeat tries again. */
        }
    }, [attendance, options.realtime.classroomId, stopHeartbeat, transport]);

    const startHeartbeat = useCallback(() => {
        stopHeartbeat();
        heartbeat.current = window.setInterval(() => void touchRoomNow(), HEARTBEAT_MS);
    }, [stopHeartbeat, touchRoomNow]);

    // Handling of transport events.

    useEffect(() => {
        return transport.subscribe((event) => {
            switch (event.type) {                case 'status':
                    setStatus(event.status);
                    break;
                case 'phase':
                    setPhase(event.phase);
                    break;
                case 'notice':
                    setNotice(event.message);
                    break;
                case 'error':
                    setError(event.message);
                    break;
                case 'ended':
                    sessionRef.current = null;
                    setSession(null);
                    setStatus('disconnected');
                    setError(event.reason);
                    stopHeartbeat();
                    attendance.stop();
                    void transport.stopRecording().then(saveRecording).catch(() => {});
                    playCue('leave');
                    break;
                case 'participants':
                    setParticipants(event.participants);
                    break;
                case 'microphone':
                    setMicEnabled(event.enabled);
                    break;
                case 'screenShare':
                    setScreenShareEnabled(event.enabled);
                    break;
                case 'audio':
                    setAudioBlocked(event.blocked);
                    break;
                case 'recording':
                    setRecording(event.state === 'started');

                    if (event.state === 'stopped') {
                        setRecordingSeconds(0);
                    }

                    break;
                case 'board':
                    callbacks.current.onBoardFrame(event.message, event.sender);
                    break;
                case 'presence':
                    callbacks.current.onPresenceFrame(event.frame);
                    break;
                case 'comment':
                    callbacks.current.onComment(event.message, event.sender);
                    break;
            }
        });
    }, [transport, stopHeartbeat, attendance, saveRecording]);

    // Update recordingSeconds once per second while recording.
    useEffect(() => {
        if (!recording) {
            setRecordingSeconds(0);

            return;
        }

        const startedAt = Date.now();
        const timer = window.setInterval(() => {
            setRecordingSeconds(Math.floor((Date.now() - startedAt) / 1_000));
        }, 1_000);

        return () => window.clearInterval(timer);
    }, [recording]);

    // Poll the transport for the selected media path while connected.
    useEffect(() => {
        if (!inCall) {
            setMediaPath(null);

            return;
        }

        let cancelled = false;
        const sample = async (): Promise<void> => {
            const path = await transport.mediaPath();

            if (!cancelled) {
                setMediaPath(path);
            }
        };

        void sample();
        const timer = window.setInterval(() => void sample(), MEDIA_POLL_MS);

        return () => {
            cancelled = true;
            window.clearInterval(timer);
        };
    }, [inCall, transport]);

    // On unmount, stop any recording and leave the room so that the
    // participant does not remain in the call.
    useEffect(() => {
        return () => {
            stopHeartbeat();
            void transport.stopRecording().then(saveRecording).catch(() => {});
            void transport.leave();
        };
    }, [transport, stopHeartbeat, saveRecording]);

    // Call actions.

    const join = useCallback(async (): Promise<void> => {
        if (joining.current || status === 'connecting' || inCall) {
            return;
        }

        joining.current = true;
        setStatus('connecting');
        setError(null);
        setNotice(null);
        setPhase('permission');

        try {
            const result = await transport.join();

            setIdentity(result.identity);
            setName(result.name);
            sessionRef.current = result.session;
            setSession(result.session);

            if (result.board !== null) {
                callbacks.current.onBoardState(result.board);
            }

            if (result.attendance !== null) {
                attendance.start(result.attendance);
            }

            setStatus('connected');
            setPhase(null);

            // Send a heartbeat after joining. For the host, this opens the
            // room on the server.
            await touchRoomNow();
            startHeartbeat();
            playCue('join');
        } catch (caught) {
            attendance.stop();
            stopHeartbeat();
            setStatus('error');
            setPhase(null);
            setError(joinError(caught, options.realtime.signalUrl));
            await transport.leave();
            playCue('error');
            void runDoctor();
        } finally {
            joining.current = false;
        }
    }, [attendance, inCall, options.realtime.signalUrl, runDoctor, startHeartbeat, status, stopHeartbeat, touchRoomNow, transport]);

    const leave = useCallback(async (): Promise<void> => {
        stopHeartbeat();
        attendance.stop();
        saveRecording(await transport.stopRecording().catch(() => null));
        leaveRoom(options.realtime.classroomId);

        await transport.leave();

        setStatus('idle');
        setPhase(null);
        sessionRef.current = null;
        setSession(null);
        setParticipants([]);
        setMicEnabled(false);
        setScreenShareEnabled(false);
        setAudioBlocked(false);
        setMediaPath(null);
        playCue('leave');
    }, [attendance, options.realtime.classroomId, saveRecording, stopHeartbeat, transport]);

    const toggleMicrophone = useCallback(async (): Promise<void> => {
        await transport.setMicrophone(!micEnabled);
        playCue('copy');
    }, [micEnabled, transport]);

    const toggleScreenShare = useCallback(async (): Promise<void> => {
        await transport.setScreenShare(!screenShareEnabled);
        playCue('copy');
    }, [screenShareEnabled, transport]);

    /**
     * Reports the display size of a remote screen share to the transport.
     *
     * The callback identity does not change between renders and it does not
     * update state.
     *
     * @param width - The display width, in CSS pixels.
     * @param height - The display height, in CSS pixels.
     */
    const reportScreenShareSize = useCallback(
        (width: number, height: number): void => {
            transport.requestScreenShareSize(width, height);
        },
        [transport],
    );

    const enableAudio = useCallback(async (): Promise<void> => {
        await transport.enableAudio();
    }, [transport]);

    /**
     * Starts a recording on this device.
     *
     * No recording data is sent to the server.
     *
     * @param title - The class title used in the recording.
     */
    const startRecording = useCallback(
        async (title: string): Promise<void> => {
            await transport.startRecording(title);
        },
        [transport],
    );

    const stopRecording = useCallback(async (): Promise<void> => {
        saveRecording(await transport.stopRecording().catch(() => null));
    }, [saveRecording, transport]);

    /**
     * Starts a new room and applies its board state without ending the call.
     */
    const startFreshRoom = useCallback(async (): Promise<void> => {
        try {
            const room = await restartRoom(options.realtime.classroomId);

            sessionRef.current = room.session;
            setSession(room.session);

            if (room.board !== null) {
                callbacks.current.onBoardState(room.board);
            }

            playCue('room');
        } catch {
            setNotice('The new room could not be started. Please try again.');
        }
    }, [options.realtime.classroomId]);

    /**
     * Ends the class session on the server and leaves the call.
     */
    const endClass = useCallback(async (): Promise<void> => {
        saveRecording(await transport.stopRecording().catch(() => null));
        await endClassRequest(options.realtime.classroomId);

        stopHeartbeat();
        attendance.stop();
        sessionRef.current = null;
        setSession(null);
        setStatus('idle');
        setPhase(null);
        setParticipants([]);
        setMicEnabled(false);
        setScreenShareEnabled(false);
        setAudioBlocked(false);
        setMediaPath(null);
        setError(null);
        setNotice('The class ended for everyone.');

        await transport.leave();
    }, [attendance, options.realtime.classroomId, saveRecording, stopHeartbeat, transport]);

    const send = useMemo<CallSenders>(
        () => ({
            board: (message, kind) => transport.sendBoard(message, kind),
            presence: (frame) => transport.sendPresence(frame),
            comment: (message) => transport.sendComment(message),
        }),
        [transport],
    );

    const previewOnly = transport.driver !== options.realtime.driver;
    // Recording is available only to the host, only with the configured
    // transport, and only when the browser can record.
    const canRecord = options.role === 'host' && !previewOnly && recordingSupported();

    return {
        status,
        inCall,
        joining: status === 'connecting',
        reconnecting: status === 'reconnecting',
        phase,
        error,
        notice,
        participants,
        micEnabled,
        screenShareEnabled,
        audioBlocked,
        recording,
        recordingSeconds,
        lastRecording,
        canRecord,
        startRecording,
        stopRecording,
        mediaPath,
        identity,
        name,
        session,
        doctor,
        doctorBusy,
        driver: transport.driver,
        previewOnly,
        send,
        join,
        leave,
        toggleMicrophone,
        toggleScreenShare,
        reportScreenShareSize,
        enableAudio,
        runDoctor,
        startFreshRoom,
        endClass,
    };
}

/**
 * Returns one transport for the mounted call page.
 *
 * @param options - The call options used to build the transport.
 * @returns The transport instance for this hook instance.
 */
function useTransport(options: UseCallOptions): CallTransport {
    const ref = useRef<CallTransport | null>(null);

    if (ref.current === null) {
        ref.current = createCallTransport(options.realtime, {
            role: options.role,
            tabSession: options.tabSession,
            boardSession: options.initialSession,
            secureContext: options.secureContext,
            fallbackName: options.fallbackName,
        });
    }

    return ref.current;
}
