/**
 * LiveKit implementation of the call transport interface.
 *
 * This module converts LiveKit room events to transport events. It publishes
 * board, presence, and comment frames. It also owns playback of remote
 * microphone tracks so that the React layer does not handle audio elements.
 */
import {
    ConnectionState,
    DisconnectReason,
    Room,
    RoomEvent,
    Track,
    VideoPreset,
    type Participant,
    type RemoteTrack,
    type RemoteTrackPublication,
    type TrackPublication,
} from 'livekit-client';
import { requestGrant, type CallGrant } from '@/lib/api';
import { describeMediaPath, describeMediaPathText, watchPeerConnections } from '@/lib/media';
import { LocalRecording, type RecordingResult } from '@/lib/recording';
import { disconnectReasonMessage, joinError, microphoneError, screenShareError } from './messages';
import {
    BOARD_TOPIC,
    CALL_TOPIC,
    PRESENCE_TOPIC,
    decodeBoardMessage,
    decodeCallMessage,
    decodePresence,
    encodeFrame,
    roleFromMetadata,
    type BoardMessage,
    type CallMessage,
    type FrameSender,
    type PresenceFrame,
} from './protocol';
import type {
    CallParticipant,
    CallTransport,
    JoinResult,
    RealtimeConfig,
    TransportEvent,
    TransportOptions,
} from './types';

const CONNECT_TIMEOUT_MS = 25_000;
const RETRY_DELAY_MS = 1_200;

/**
 * Resolution and frame rate used for published screen shares.
 *
 * The LiveKit SDK default is 1080p at 2.5 Mbit/s. This lower resolution uses
 * less bandwidth for each viewer while keeping shared text readable. The
 * contentHint detail setting tells the encoder to preserve sharp edges over
 * smooth motion.
 */
const SCREEN_SHARE_RESOLUTION = { width: 1280, height: 720, frameRate: 15 };

/** Maximum bitrate and frame rate for the top screen share layer. */
const SCREEN_SHARE_ENCODING = { maxBitrate: 800_000, maxFramerate: 15 };

/**
 * Additional screen share layers published by the instructor.
 *
 * The SDK requires layers in ascending order. The lower layer is 640x360 at
 * about 150 kbit/s for viewers that cannot use the top layer bandwidth.
 */
const SCREEN_SHARE_LAYERS = [new VideoPreset(640, 360, 150_000, 15, 'low')];

/** Widths that can be requested for a received screen share. */
const SCREEN_SHARE_STEPS = [360, 640, 1280];

/**
 * Returns the smallest offered width that is at least the requested width.
 *
 * Only published layer widths are requested. An arbitrary width does not
 * match a published layer and can cause the SDK to select the top layer.
 *
 * @param width - The requested width.
 * @returns A published layer width.
 */
function snapToStep(width: number): number {
    for (const step of SCREEN_SHARE_STEPS) {
        if (width <= step) {
            return step;
        }
    }

    return SCREEN_SHARE_STEPS[SCREEN_SHARE_STEPS.length - 1];
}

/**
 * A call transport backed by a LiveKit room.
 */
export class LiveKitTransport implements CallTransport {
    readonly driver = 'livekit';

    private room: Room | null = null;
    private listeners = new Set<(event: TransportEvent) => void>();
    private audioHost: HTMLDivElement | null = null;
    private stopWatchingConnections: (() => void) | null = null;
    /**
     * Incremented when publishing permission is withdrawn. A publish started
     * before the increment is undone when it finishes after the increment.
     */
    private publishEpoch = 0;
    /** Pending timer for requesting a new screen share size. */
    private qualityTimer: number | null = null;
    private stopWatchingResize: (() => void) | null = null;
    /** The local recorder, while a recording is running. */
    private recorder: LocalRecording | null = null;
    private startingRecording = false;
    private stopping: Promise<RecordingResult | null> | null = null;

    /**
     * Creates a LiveKitTransport.
     *
     * @param config - The realtime configuration from the server.
     * @param options - Options for the local participant.
     */
    constructor(
        private readonly config: RealtimeConfig,
        private readonly options: TransportOptions,
    ) {}

    /**
     * Subscribes to transport events.
     *
     * @param listener - Called for each transport event.
     * @returns A function that removes the subscription.
     */
    subscribe(listener: (event: TransportEvent) => void): () => void {
        this.listeners.add(listener);

        return () => {
            this.listeners.delete(listener);
        };
    }

    /**
     * Joins the LiveKit room named in the call grant.
     *
     * @returns The local participant identity and the session, board, and
     *   attendance data from the grant.
     * @throws {Error} When the call grant request or the room connection fails.
     */
    async join(): Promise<JoinResult> {
        const isHost = this.options.role === 'host';

        this.emit({ type: 'status', status: 'connecting' });

        if (isHost) {
            this.emit({ type: 'phase', phase: 'permission' });

            const permissionNotice = await this.askForMicrophone();

            if (permissionNotice !== null) {
                this.emit({ type: 'notice', message: permissionNotice });
            }
        }

        this.emit({ type: 'phase', phase: 'signal' });

        let grant: CallGrant;

        try {
            grant = await requestGrant(this.config.classroomId, this.options.tabSession, this.options.boardSession);
        } catch (error) {
            this.emit({ type: 'phase', phase: null });
            throw error;
        }

        const room = new Room({
            // adaptiveStream is disabled because this app does not use the
            // elements created by the SDK attach method. The screen share
            // view uses the raw media track, so the SDK would keep a visible
            // size of zero and override the size reported by
            // requestScreenShareSize.
            adaptiveStream: false,
            dynacast: true,
            audioCaptureDefaults: { echoCancellation: true, noiseSuppression: true, autoGainControl: true },
        });

        this.room = room;
        this.stopWatchingConnections = watchPeerConnections();
        this.stopWatchingResize = this.watchResize();
        this.wire(room);

        try {
            await this.connectWithRetry(room, grant);
        } catch (error) {
            await this.abort();
            throw new Error(joinError(error, this.config.signalUrl));
        }

        this.emit({ type: 'phase', phase: null });
        this.emit({ type: 'status', status: 'connected' });
        this.emitParticipants();
        this.emit({ type: 'audio', blocked: !room.canPlaybackAudio });

        void room.startAudio().then(
            () => this.emit({ type: 'audio', blocked: !room.canPlaybackAudio }),
            () => this.emit({ type: 'audio', blocked: true }),
        );

        if (isHost) {
            try {
                await room.localParticipant.setMicrophoneEnabled(true);
                this.emit({ type: 'microphone', enabled: true });
            } catch (error) {
                this.emit({ type: 'notice', message: `You joined muted. ${microphoneError(error)}` });
            }
        } else {
            this.emit({ type: 'microphone', enabled: false });
        }

        return {
            identity: grant.identity,
            name: room.localParticipant.name || grant.identity,
            role: grant.role,
            session: grant.session,
            board: grant.board,
            attendance: grant.attendance,
        };
    }

    /**
     * Leaves the LiveKit room and reports empty participant state.
     *
     * @returns A promise that resolves when leaving is complete.
     */
    async leave(): Promise<void> {
        await this.abort();
        this.emit({ type: 'status', status: 'idle' });
        this.emit({ type: 'participants', participants: [] });
        this.emit({ type: 'microphone', enabled: false });
        this.emit({ type: 'screenShare', enabled: false });
    }

    /**
     * Enables or disables the local microphone.
     *
     * Emits a notice instead of publishing when the server does not allow
     * this participant to publish.
     *
     * @param enabled - Whether the microphone should be enabled.
     * @returns A promise that resolves when the change is complete.
     */
    async setMicrophone(enabled: boolean): Promise<void> {
        const room = this.room;

        if (room === null) {
            return;
        }

        if (enabled && !this.canPublish(room.localParticipant)) {
            this.emit({
                type: 'notice',
                message: 'Your instructor has not opened your microphone. Raise your hand to ask to talk.',
            });
            this.emit({ type: 'microphone', enabled: false });

            return;
        }

        const epoch = this.publishEpoch;

        try {
            await room.localParticipant.setMicrophoneEnabled(enabled);

            // Publishing permission was withdrawn while the microphone was
            // being enabled. Undo the publish that just completed.
            if (enabled && (epoch !== this.publishEpoch || !this.canPublish(room.localParticipant))) {
                await this.leaveTrack(room, Track.Source.Microphone);

                if (epoch !== this.publishEpoch) {
                    return;
                }

                this.emit({
                    type: 'notice',
                    message: 'Your instructor closed your microphone. Raise your hand to ask again.',
                });
            }

            this.emit({ type: 'microphone', enabled: room.localParticipant.isMicrophoneEnabled });
            this.emitParticipants();
        } catch (error) {
            this.emit({ type: 'notice', message: microphoneError(error) });
            this.emit({ type: 'microphone', enabled: room.localParticipant.isMicrophoneEnabled });
        }
    }

    /**
     * Removes one published track source and stops the underlying media track.
     *
     * Muting keeps the track published. Removing the publication stops the
     * track from being forwarded.
     *
     * @param room - The LiveKit room.
     * @param source - The track source to remove.
     * @returns A promise that resolves when the track is removed.
     */
    private async leaveTrack(room: Room, source: Track.Source): Promise<void> {
        const publication = room.localParticipant.getTrackPublication(source);
        const track = publication?.track;

        if (track === undefined) {
            return;
        }

        try {
            await room.localParticipant.unpublishTrack(track, true);
        } catch {
            /* Stop the media track directly. */
        }

        track.stop();
    }

    /**
     * Requests a remote screen share size that fits the display area.
     *
     * The publisher offers 640x360 and 1280x720 layers. This method selects
     * the smallest offered layer that can fill the display area, capped by
     * device pixel ratio.
     *
     * @param width - The display width, in CSS pixels.
     * @param height - The display height, in CSS pixels.
     */
    requestScreenShareSize(width: number, height: number): void {
        const room = this.room;

        if (room === null || width <= 0 || height <= 0) {
            return;
        }

        const dpr = typeof window === 'undefined' ? 1 : Math.min(window.devicePixelRatio || 1, 2);

        // Cap the requested width by the display box, using the 16 by 9
        // shape of a shared screen. The display element uses object-contain,
        // so the visible picture can be smaller than the box.
        const wanted = snapToStep(Math.round(Math.min(width, height * (16 / 9)) * dpr));

        for (const participant of room.remoteParticipants.values()) {
            const publication = participant.getTrackPublication(Track.Source.ScreenShare);

            if (publication === undefined) {
                continue;
            }

            (publication as RemoteTrackPublication).setVideoDimensions({
                width: wanted,
                height: Math.round((wanted * 9) / 16),
            });
        }
    }

    /**
     * Requests a screen share size based on the stage element size.
     */
    private applyScreenShareQuality(): void {
        if (typeof document === 'undefined') {
            return;
        }

        const stage = document.querySelector('[data-screen-stage]');

        if (stage === null) {
            return;
        }

        const rect = stage.getBoundingClientRect();

        this.requestScreenShareSize(rect.width, rect.height);
    }

    /**
     * Schedules a screen share size request after resize events stop.
     *
     * Resizing a window can fire many resize events. Waiting 350 ms after
     * the last event sends one request instead.
     */
    private scheduleScreenShareQuality(): void {
        if (this.qualityTimer !== null) {
            window.clearTimeout(this.qualityTimer);
        }

        this.qualityTimer = window.setTimeout(() => {
            this.qualityTimer = null;
            this.applyScreenShareQuality();
        }, 350);
    }

    /**
     * Requests a new screen share size when the window is resized.
     *
     * @returns A function that removes the resize listener.
     */
    private watchResize(): () => void {
        if (typeof window === 'undefined') {
            return () => {};
        }

        const onChange = (): void => this.scheduleScreenShareQuality();

        window.addEventListener('resize', onChange);

        return () => window.removeEventListener('resize', onChange);
    }

    /**
     * Starts or stops publishing the local screen.
     *
     * @param enabled - Whether screen sharing should start.
     * @returns A promise that resolves when the change is complete.
     */
    async setScreenShare(enabled: boolean): Promise<void> {
        const room = this.room;

        if (room === null) {
            return;
        }

        if (enabled && !this.canPublish(room.localParticipant)) {
            this.emit({
                type: 'notice',
                message: 'Your instructor has not opened your microphone. Raise your hand to ask to talk before sharing your screen.',
            });
            this.emit({ type: 'screenShare', enabled: false });

            return;
        }

        const epoch = this.publishEpoch;

        try {
            // Publish two layers so that the server can send a smaller layer
            // to a small display or a slow connection.
            await room.localParticipant.setScreenShareEnabled(
                enabled,
                {
                    audio: true,
                    resolution: SCREEN_SHARE_RESOLUTION,
                    contentHint: 'detail',
                },
                {
                    // The SDK uses screenShareEncoding for screen shares and
                    // defaults it to 1080p at 2.5 Mbit/s.
                    screenShareEncoding: SCREEN_SHARE_ENCODING,
                    simulcast: true,
                    // The SDK requires layers in ascending order.
                    screenShareSimulcastLayers: SCREEN_SHARE_LAYERS,
                    dtx: true,
                    degradationPreference: 'maintain-resolution',
                },
            );

            // Undo the publish when permission was withdrawn while sharing
            // was starting.
            if (enabled && epoch !== this.publishEpoch) {
                await this.leaveTrack(room, Track.Source.ScreenShare);
                await this.leaveTrack(room, Track.Source.ScreenShareAudio);

                return;
            }

            this.emit({ type: 'screenShare', enabled: room.localParticipant.isScreenShareEnabled });
            this.emitParticipants();
        } catch (error) {
            this.emit({ type: 'notice', message: screenShareError(error) });
            this.emit({ type: 'screenShare', enabled: room.localParticipant.isScreenShareEnabled });
        }
    }

    /**
     * Starts audio playback for the room.
     *
     * Emits a notice when playback cannot be started.
     *
     * @returns A promise that resolves when playback is started or reported blocked.
     */
    async enableAudio(): Promise<void> {
        const room = this.room;

        if (room === null) {
            return;
        }

        try {
            await room.startAudio();
        } catch {
            this.emit({ type: 'notice', message: 'Audio playback could not be started.' });
        }

        this.emit({ type: 'audio', blocked: !room.canPlaybackAudio });
    }

    /**
     * Starts a local recording of room audio and the shared screen.
     *
     * The recording is made in the browser and is not uploaded.
     *
     * @param title - The class title used in the recording.
     * @returns A promise that resolves when recording starts.
     * @throws {Error} When the participant has not joined the call.
     */
    async startRecording(title: string): Promise<void> {
        if (this.recorder !== null || this.startingRecording) {
            return;
        }

        const room = this.room;

        if (room === null) {
            throw new Error('You must join the call before recording.');
        }

        this.startingRecording = true;

        try {
            const recorder = new LocalRecording({
                title,
                audio: () => this.recordingAudio(room),
                share: () => this.recordingShare(room),
            });

            await recorder.start();
            this.recorder = recorder;
            this.emit({ type: 'recording', state: 'started' });
        } finally {
            this.startingRecording = false;
        }
    }

    /**
     * Stops the local recording.
     *
     * @returns The finished recording, or null when no recording is running
     *   or no data was recorded.
     */
    async stopRecording(): Promise<RecordingResult | null> {
        if (this.stopping !== null) {
            return this.stopping;
        }

        const recorder = this.recorder;

        if (recorder === null) {
            return null;
        }

        this.recorder = null;
        this.stopping = recorder
            .stop()
            .then((result) => {
                this.emit({ type: 'recording', state: 'stopped', result });

                return result;
            })
            .finally(() => {
                this.stopping = null;
            });

        return this.stopping;
    }

    /**
     * Returns every live audio track in the room, including the local microphone.
     *
     * @param room - The LiveKit room.
     * @returns The live audio tracks.
     */
    private recordingAudio(room: Room): MediaStreamTrack[] {
        const tracks: MediaStreamTrack[] = [];
        const push = (publication: TrackPublication | undefined): void => {
            const media = publication?.track?.mediaStreamTrack;

            if (media !== undefined && media.readyState === 'live') {
                tracks.push(media);
            }
        };

        push(room.localParticipant.getTrackPublication(Track.Source.Microphone));
        push(room.localParticipant.getTrackPublication(Track.Source.ScreenShareAudio));

        for (const participant of room.remoteParticipants.values()) {
            for (const publication of participant.audioTrackPublications.values()) {
                push(publication);
            }
        }

        return tracks;
    }

    /**
     * Returns the first live screen share track in the room.
     *
     * @param room - The LiveKit room.
     * @returns The screen share track, or null when no participant is sharing.
     */
    private recordingShare(room: Room): MediaStreamTrack | null {
        const local = this.screenShareOf(room.localParticipant);

        if (local !== null) {
            return local;
        }

        for (const participant of room.remoteParticipants.values()) {
            const share = this.screenShareOf(participant);

            if (share !== null) {
                return share;
            }
        }

        return null;
    }

    /**
     * Sends a board message to other participants.
     *
     * @param message - The board message to send.
     * @param kind - Delivery mode. lossy sends the message as unreliable data.
     * @param destination - Optional participant identity to target.
     */
    sendBoard(message: BoardMessage, kind: 'reliable' | 'lossy' = 'reliable', destination?: string): void {
        this.publish(BOARD_TOPIC, message, kind === 'reliable', destination);
    }

    /**
     * Sends a presence frame as unreliable data.
     *
     * @param frame - The presence frame to send.
     */
    sendPresence(frame: PresenceFrame): void {
        this.publish(PRESENCE_TOPIC, frame, false);
    }

    /**
     * Sends a call comment to other participants.
     *
     * @param message - The comment message to send.
     */
    sendComment(message: CallMessage): void {
        this.publish(CALL_TOPIC, message, true);
    }

    /**
     * Returns a diagnostic label for the selected media path.
     *
     * @returns The media path label, or null when it cannot be determined.
     */
    async mediaPath(): Promise<string | null> {
        return describeMediaPathText(await describeMediaPath());
    }

    // Room event handling.

    private wire(room: Room): void {
        const refresh = (): void => this.emitParticipants();

        room.on(RoomEvent.ParticipantConnected, refresh)
            .on(RoomEvent.ParticipantDisconnected, refresh)
            .on(RoomEvent.ActiveSpeakersChanged, refresh)
            .on(RoomEvent.ParticipantMetadataChanged, refresh)
            .on(RoomEvent.ParticipantPermissionsChanged, (_previous, participant: Participant) =>
                this.applyPermissionChange(participant),
            )
            .on(RoomEvent.TrackMuted, refresh)
            .on(RoomEvent.TrackUnmuted, refresh)
            .on(RoomEvent.LocalTrackPublished, () => {
                this.emitScreenShareState();
                refresh();
            })
            .on(RoomEvent.LocalTrackUnpublished, () => {
                this.emitScreenShareState();
                refresh();
            })
            .on(RoomEvent.TrackSubscribed, (track: RemoteTrack) => {
                this.attachAudio(track);
                refresh();

                // Request a screen share size that fits this display when a
                // remote share arrives.
                if (track.source === Track.Source.ScreenShare) {
                    this.scheduleScreenShareQuality();
                }
            })
            .on(RoomEvent.TrackUnsubscribed, (track: RemoteTrack) => {
                this.detachAudio(track);
                refresh();
            })
            .on(RoomEvent.AudioPlaybackStatusChanged, () => {
                refresh();
                this.emit({ type: 'audio', blocked: !room.canPlaybackAudio });
            })
            .on(RoomEvent.SignalConnected, () => this.emit({ type: 'phase', phase: 'media' }))
            .on(RoomEvent.DataReceived, (raw, participant, _kind, topic) =>
                this.receive(raw as Uint8Array, participant, topic ?? ''),
            )
            .on(RoomEvent.ConnectionStateChanged, (state) => {
                if (state === ConnectionState.Connected) {
                    this.emit({ type: 'status', status: 'connected' });
                }

                if (state === ConnectionState.Reconnecting) {
                    this.emit({ type: 'status', status: 'reconnecting' });
                }
            })
            .on(RoomEvent.Reconnecting, () => {
                this.emit({ type: 'status', status: 'reconnecting' });
                this.emit({
                    type: 'notice',
                    message: 'The connection was lost. The call is reconnecting.',
                });
            })
            .on(RoomEvent.Reconnected, () => {
                this.emit({ type: 'status', status: 'connected' });
                this.emit({ type: 'notice', message: null });
                this.emitParticipants();
            })
            .on(RoomEvent.MediaDevicesError, (error: Error) =>
                this.emit({ type: 'notice', message: microphoneError(error) }),
            )
            .on(RoomEvent.Disconnected, (reason?: DisconnectReason) => this.onDisconnected(reason));
    }

    /**
     * Applies a change to participant publishing permission.
     *
     * Emits the updated participant list. When permission is withdrawn from
     * the local participant, stops local publishing. When permission is
     * granted to a participant whose microphone is off, enables the microphone.
     *
     * @param participant - The participant whose permission changed.
     */
    private applyPermissionChange(participant: Participant): void {
        const room = this.room;

        if (room === null) {
            return;
        }

        const isLocal = participant.identity === room.localParticipant.identity;
        const canPublish = participant.permissions?.canPublish === true;

        this.emitParticipants();

        if (!isLocal) {
            return;
        }

        if (!canPublish) {
            // Muting is not sufficient because LiveKit checks permission when
            // a track is first published. A track that is already published
            // continues to send audio after permission is withdrawn. Remove
            // the published tracks instead.
            void this.silenceAll();

            return;
        }

        if (this.options.role === 'participant' && !room.localParticipant.isMicrophoneEnabled) {
            void this.setMicrophone(true);
        }
    }

    /**
     * Stops publishing all local tracks and releases the capture devices.
     *
     * The publish epoch is incremented before any await. A publish operation
     * that started before permission was withdrawn checks the epoch when it
     * finishes and removes the track that it published.
     *
     * @returns A promise that resolves when local publishing has stopped.
     */
    private async silenceAll(): Promise<void> {
        const room = this.room;

        this.publishEpoch += 1;
        this.emit({ type: 'microphone', enabled: false });
        this.emit({ type: 'screenShare', enabled: false });

        if (room === null) {
            return;
        }

        await this.leaveTrack(room, Track.Source.Microphone);
        await this.leaveTrack(room, Track.Source.ScreenShare);
        await this.leaveTrack(room, Track.Source.ScreenShareAudio);

        this.emitParticipants();
    }

    private onDisconnected(reason?: DisconnectReason): void {
        // Stop the recording before clearing room state. MediaRecorder owns
        // its streams and can finish after the room disconnects.
        void this.stopRecording();

        this.emit({ type: 'status', status: 'disconnected' });
        this.emit({ type: 'participants', participants: [] });
        this.emit({ type: 'microphone', enabled: false });
        this.emit({ type: 'screenShare', enabled: false });
        this.emit({ type: 'audio', blocked: false });

        const message = disconnectReasonMessage(reason === undefined ? undefined : DisconnectReason[reason]);

        if (message !== null) {
            this.emit({ type: 'ended', reason: message });
        }
    }

    private receive(raw: Uint8Array, participant: Participant | undefined, topic: string): void {
        if (topic === BOARD_TOPIC) {
            const message = decodeBoardMessage(raw);

            if (message !== null) {
                this.emit({ type: 'board', message, sender: this.senderOf(participant) });
            }

            return;
        }

        if (topic === PRESENCE_TOPIC) {
            const frame = decodePresence(raw);

            if (frame !== null) {
                this.emit({ type: 'presence', frame });
            }

            return;
        }

        if (topic === CALL_TOPIC) {
            const message = decodeCallMessage(raw);

            if (message !== null) {
                this.emit({ type: 'comment', message, sender: this.senderOf(participant) });
            }
        }
    }

    private senderOf(participant: Participant | undefined): FrameSender {
        return {
            identity: participant?.identity ?? null,
            name: participant?.name ?? null,
            role: roleFromMetadata(participant?.metadata),
        };
    }

    private canPublish(participant: Participant): boolean {
        return participant.permissions?.canPublish === true || this.options.role === 'host';
    }

    private screenShareOf(participant: Participant): MediaStreamTrack | null {
        const track = participant.getTrackPublication(Track.Source.ScreenShare)?.track?.mediaStreamTrack ?? null;

        return track !== null && track.readyState === 'live' ? track : null;
    }

    private emitScreenShareState(): void {
        this.emit({ type: 'screenShare', enabled: this.room?.localParticipant.isScreenShareEnabled ?? false });
    }

    private emitParticipants(): void {
        const room = this.room;

        if (room === null) {
            this.emit({ type: 'participants', participants: [] });

            return;
        }

        const view = (participant: Participant, fallback: 'host' | 'participant'): CallParticipant => {
            const role = roleFromMetadata(participant.metadata) ?? fallback;

            return {
                identity: participant.identity,
                name: participant.name || participant.identity,
                isLocal: participant.identity === room.localParticipant.identity,
                isSpeaking: participant.isSpeaking,
                micEnabled: participant.isMicrophoneEnabled,
                canPublish: participant.permissions?.canPublish ?? role === 'host',
                screenShare: this.screenShareOf(participant),
                role,
            };
        };

        this.emit({
            type: 'participants',
            participants: [
                view(room.localParticipant, this.options.role),
                ...Array.from(room.remoteParticipants.values()).map((participant) =>
                    view(participant, 'participant'),
                ),
            ],
        });
    }

    // Microphone access request made before connecting.

    /**
     * Checks microphone access before the room connection starts.
     *
     * @returns Null when microphone access is granted. Otherwise a message
     *   that explains why the participant will join muted.
     */
    private async askForMicrophone(): Promise<string | null> {
        if (!this.options.secureContext) {
            return 'You are joining without a microphone because this address is not a secure origin and the browser blocks microphone access.';
        }

        try {
            const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
            stream.getTracks().forEach((track) => track.stop());

            return null;
        } catch (error) {
            return `Joining muted. ${microphoneError(error)}`;
        }
    }

    // Room connection handling.

    /**
     * Connects to the room, with one retry after a failed first attempt.
     *
     * @param room - The LiveKit room to connect.
     * @param grant - The call grant for the room.
     * @returns A promise that resolves when the room is connected.
     * @throws The error from the second failed attempt.
     */
    private async connectWithRetry(room: Room, grant: CallGrant): Promise<void> {
        for (let attempt = 1; ; attempt += 1) {
            try {
                await this.connectOnce(room, grant);

                return;
            } catch (error) {
                if (attempt >= 2) {
                    throw error;
                }

                this.emit({
                    type: 'notice',
                    message: 'The call server did not answer. The connection will be retried once.',
                });
                await new Promise((resolve) => window.setTimeout(resolve, RETRY_DELAY_MS));
            }
        }
    }

    private async connectOnce(room: Room, grant: CallGrant): Promise<void> {
        let watchdog: number | undefined;

        try {
            await Promise.race([
                room.connect(grant.url, grant.token, { autoSubscribe: true }),
                new Promise<never>((_, reject) => {
                    watchdog = window.setTimeout(
                        () =>
                            reject(
                                new Error(
                                    `The call server did not answer within 25 seconds. Check that ${grant.url} is reachable from this device.`,
                                ),
                            ),
                        CONNECT_TIMEOUT_MS,
                    );
                }),
            ]);
        } finally {
            if (watchdog !== undefined) {
                window.clearTimeout(watchdog);
            }
        }
    }

    private async abort(): Promise<void> {
        await this.stopRecording().catch(() => null);

        const room = this.room;

        this.room = null;
        this.releaseAudioHost();
        this.stopWatchingConnections?.();
        this.stopWatchingConnections = null;
        this.stopWatchingResize?.();
        this.stopWatchingResize = null;

        if (this.qualityTimer !== null) {
            window.clearTimeout(this.qualityTimer);
            this.qualityTimer = null;
        }

        try {
            await room?.disconnect();
        } catch {
            /* Ignore disconnect failures. The room is discarded after this call. */
        }
    }

    // Remote audio playback.

    /**
     * Attaches a remote audio track to a hidden element owned by this transport.
     *
     * @param track - The remote track to attach.
     */
    private attachAudio(track: RemoteTrack): void {
        if (track.kind !== Track.Kind.Audio) {
            return;
        }

        const element = track.attach();
        element.dataset.cognitaAudio = track.sid ?? 'audio';
        this.audioHostElement().appendChild(element);
    }

    private detachAudio(track: RemoteTrack): void {
        for (const element of track.detach()) {
            element.remove();
        }
    }

    private audioHostElement(): HTMLDivElement {
        if (this.audioHost === null) {
            const host = document.createElement('div');
            host.setAttribute('data-cognita-audio', '');
            host.style.cssText = 'position:absolute;width:1px;height:1px;overflow:hidden;opacity:0;pointer-events:none';
            document.body.appendChild(host);
            this.audioHost = host;
        }

        return this.audioHost;
    }

    private releaseAudioHost(): void {
        this.audioHost?.remove();
        this.audioHost = null;
    }

    // Data publishing and event emission.

    private publish(topic: string, payload: unknown, reliable: boolean, destination?: string): void {
        const room = this.room;

        if (room === null) {
            return;
        }

        const options = destination
            ? { reliable, topic, destinationIdentities: [destination] }
            : { reliable, topic };

        void room.localParticipant
            .publishData(encodeFrame(payload), options)
            .catch(() => {
                /* Ignore a failed data publish so that it does not break the call. */
            });
    }

    private emit(event: TransportEvent): void {
        for (const listener of this.listeners) {
            listener(event);
        }
    }
}
