/**
 * A local transport for tabs on the same device.
 *
 * Board messages, presence frames, and comments are exchanged with a
 * BroadcastChannel. This transport has no audio or video and is used when no
 * call provider is configured.
 */
import {
    BOARD_TOPIC,
    CALL_TOPIC,
    PRESENCE_TOPIC,
    UNKNOWN_SENDER,
    decodeBoardMessage,
    decodeCallMessage,
    decodePresence,
    type BoardMessage,
    type CallMessage,
    type FrameSender,
    type PresenceFrame,
} from './protocol';
import type { RecordingResult } from '@/lib/recording';
import type {
    CallParticipant,
    CallTransport,
    JoinResult,
    RealtimeConfig,
    TransportEvent,
    TransportOptions,
} from './types';

const TOPICS = [BOARD_TOPIC, PRESENCE_TOPIC, CALL_TOPIC];

/**
 * A message sent on a BroadcastChannel.
 *
 * @property topic - The message topic.
 * @property payload - The message payload.
 * @property sender - Information about the sending participant.
 */
interface Envelope {
    topic: string;
    payload: unknown;
    sender: FrameSender;
}

/**
 * A transport that exchanges frames between tabs with a BroadcastChannel.
 */
export class LocalTransport implements CallTransport {
    readonly driver = 'local';

    private listeners = new Set<(event: TransportEvent) => void>();
    private channel: BroadcastChannel | null = null;
    private identity = 'user-0-local';
    private name = 'You';
    private micEnabled = false;
    private peers = new Map<string, PresenceFrame>();

    /**
     * Creates a LocalTransport.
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
     * Joins the local channel and reports the local participant.
     *
     * @returns A join result with no session, board, or attendance data.
     */
    async join(): Promise<JoinResult> {
        this.emit({ type: 'status', status: 'connecting' });
        this.emit({ type: 'phase', phase: 'signal' });

        this.identity = `user-0-${this.options.tabSession}`;
        this.name = this.options.fallbackName;

        if (typeof BroadcastChannel !== 'undefined') {
            this.channel = new BroadcastChannel(this.channelName());
            this.channel.onmessage = (event: MessageEvent<Envelope>) => this.receive(event.data);
        }

        this.emit({ type: 'phase', phase: null });
        this.emit({ type: 'status', status: 'connected' });
        this.emit({ type: 'audio', blocked: false });
        this.emitParticipants();

        return {
            identity: this.identity,
            name: this.name,
            role: this.options.role,
            session: null,
            board: null,
            attendance: null,
        };
    }

    /**
     * Closes the local channel and clears local participants.
     *
     * @returns A promise that resolves when leaving is complete.
     */
    async leave(): Promise<void> {
        this.channel?.close();
        this.channel = null;
        this.peers.clear();

        this.emit({ type: 'status', status: 'idle' });
        this.emit({ type: 'participants', participants: [] });
    }

    /**
     * Records the local microphone state. No microphone is published.
     *
     * @param enabled - Whether the microphone is reported as enabled.
     * @returns A promise that resolves when the state is reported.
     */
    async setMicrophone(enabled: boolean): Promise<void> {
        this.micEnabled = enabled;
        this.emit({ type: 'microphone', enabled });
        this.emitParticipants();
    }

    /**
     * Reports that screen sharing is unavailable in the local transport.
     *
     * @returns A promise that resolves after the notice is emitted.
     */
    async setScreenShare(): Promise<void> {
        this.emit({ type: 'screenShare', enabled: false });
        this.emit({
            type: 'notice',
            message: 'Screen sharing is not available without a configured call server.',
        });
    }

    /**
     * Does nothing because the local transport has no remote video.
     */
    requestScreenShareSize(): void {}

    /**
     * Reports that audio playback is not blocked.
     *
     * @returns A promise that resolves after the state is reported.
     */
    async enableAudio(): Promise<void> {
        this.emit({ type: 'audio', blocked: false });
    }

    /**
     * Sends a board message on the local channel.
     *
     * @param message - The board message to send.
     * @param kind - Unused by this transport.
     * @param destination - Unused by this transport.
     */
    sendBoard(message: BoardMessage, kind: 'reliable' | 'lossy' = 'reliable', destination?: string): void {
        void kind;
        void destination;
        this.post(BOARD_TOPIC, message);
    }

    /**
     * Sends a presence frame on the local channel.
     *
     * @param frame - The presence frame to send.
     */
    sendPresence(frame: PresenceFrame): void {
        this.post(PRESENCE_TOPIC, frame);
    }

    /**
     * Sends a call comment on the local channel.
     *
     * @param message - The comment message to send.
     */
    sendComment(message: CallMessage): void {
        this.post(CALL_TOPIC, message);
    }

    /**
     * Returns a label that identifies the local transport.
     *
     * @returns A label when the local channel is open. Otherwise null.
     */
    async mediaPath(): Promise<string | null> {
        return this.channel === null ? null : 'local (no media server)';
    }

    /**
     * Reports that recording is unavailable in the local transport.
     *
     * @returns A rejected promise with an error message.
     */
    async startRecording(): Promise<void> {
        throw new Error('Recording is not available without a configured call server.');
    }

    /**
     * Returns no recording because the local transport does not record.
     *
     * @returns A promise that resolves to null.
     */
    async stopRecording(): Promise<RecordingResult | null> {
        return null;
    }

    // Internal helpers.

    private receive(envelope: Envelope): void {
        if (!TOPICS.includes(envelope?.topic)) {
            return;
        }

        const sender: FrameSender = envelope.sender ?? UNKNOWN_SENDER;

        if (envelope.topic === BOARD_TOPIC) {
            const message = decodeBoardMessage(toBytes(envelope.payload));

            if (message !== null) {
                this.emit({ type: 'board', message, sender });
            }

            return;
        }

        if (envelope.topic === CALL_TOPIC) {
            const message = decodeCallMessage(toBytes(envelope.payload));

            if (message !== null) {
                this.emit({ type: 'comment', message, sender });
            }

            return;
        }

        const frame = decodePresence(toBytes(envelope.payload));

        if (frame === null || frame.identity === this.identity) {
            return;
        }

        this.peers.set(frame.identity, frame);
        this.emit({ type: 'presence', frame });
        this.emitParticipants();
    }

    private emitParticipants(): void {
        const self: CallParticipant = {
            identity: this.identity,
            name: `${this.name} (this tab)`,
            isLocal: true,
            isSpeaking: false,
            micEnabled: this.micEnabled,
            canPublish: true,
            screenShare: null,
            role: this.options.role,
        };

        const peers = Array.from(this.peers.values()).map((frame): CallParticipant => ({
            identity: frame.identity,
            name: frame.name,
            isLocal: false,
            isSpeaking: false,
            micEnabled: false,
            canPublish: true,
            screenShare: null,
            role: frame.role,
        }));

        this.emit({ type: 'participants', participants: [self, ...peers] });
    }

    private post(topic: string, payload: unknown): void {
        if (this.channel === null) {
            return;
        }

        // Include the sender in the message because a BroadcastChannel does
        // not identify the sender. The board uses it to record stroke owners.
        const sender: FrameSender = { identity: this.identity, name: this.name, role: this.options.role };

        this.channel.postMessage({ topic, payload, sender } satisfies Envelope);
    }

    private channelName(): string {
        return `cognita.local.${this.config.classroomId}`;
    }

    private emit(event: TransportEvent): void {
        for (const listener of this.listeners) {
            listener(event);
        }
    }
}

/**
 * Encodes a payload as JSON bytes for the protocol decoders.
 *
 * @param payload - The payload to encode.
 * @returns The encoded bytes.
 */
function toBytes(payload: unknown): Uint8Array {
    return new TextEncoder().encode(JSON.stringify(payload));
}
