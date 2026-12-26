/**
 * Message formats shared by all realtime transports.
 *
 * Board messages, presence frames, and call comments are JSON values sent on
 * separate topics. The encoding and decoding functions in this module do not
 * depend on a transport provider.
 */
import type { BoardState, BoardStroke, BoardSurface } from '@/types';

/** Topic used for board messages. */
export const BOARD_TOPIC = 'cognita.board';

/** Topic used for presence frames. */
export const PRESENCE_TOPIC = 'cognita.presence';

/** Topic used for call comments. */
export const CALL_TOPIC = 'cognita.call';

/** Milliseconds after which a presence frame is treated as stale. */
export const PRESENCE_STALE_MS = 30_000;

/** Role of a participant in a call. */
export type CallRole = 'host' | 'participant';

/**
 * A board message sent between participants.
 *
 * Variants carry board state, a stroke, a page number, a clear request for
 * one surface and page, an undo request for one stroke, a zoom value, or a
 * request for the current board state.
 */
export type BoardMessage =
    | { type: 'state'; board: BoardState }
    | { type: 'stroke'; stroke: BoardStroke }
    | { type: 'fill'; id: number; fill: string }
    | { type: 'page'; page: number }
    | { type: 'clear'; surface: BoardSurface; page: number }
    | { type: 'undo'; id: number }
    | { type: 'zoom'; zoom: number }
    /**
     * Requests the current board state.
     *
     * Strokes are not stored by the server. A participant that joins after
     * drawing started sends this message, and the host replies with a state
     * message.
     */
    | { type: 'ask' };

/**
 * A presence frame sent by a participant.
 *
 * @property type - The frame type. Always presence.
 * @property identity - The participant identity.
 * @property name - The participant display name.
 * @property role - The participant role.
 * @property surface - The board surface the participant is viewing.
 * @property page - The board page the participant is viewing.
 * @property tool - The board tool selected by the participant.
 * @property cursor - The cursor position, or null when no cursor is reported.
 * @property boardOpen - Whether the board is open for the participant.
 * @property hidden - Whether the participant tab is hidden.
 * @property handRaised - Whether the participant has raised their hand.
 * @property ts - The time the frame was created, in milliseconds.
 */
export interface PresenceFrame {
    type: 'presence';
    identity: string;
    name: string;
    role: CallRole;
    surface: BoardSurface;
    page: number;
    tool: string;
    cursor: [number, number] | null;
    boardOpen: boolean;
    hidden: boolean;
    handRaised: boolean;
    ts: number;
}

/**
 * A comment message sent during a call.
 *
 * @property type - The message type. Always comment.
 * @property id - The comment identifier.
 * @property body - The comment text.
 * @property at - The time the comment was created, in milliseconds.
 */
export interface CallMessage {
    type: 'comment';
    id: string;
    body: string;
    at: number;
}

/**
 * Information about the sender of a frame, as reported by the transport.
 *
 * @property identity - The sender identity, or null when unknown.
 * @property name - The sender display name, or null when unknown.
 * @property role - The sender role, or null when unknown.
 */
export interface FrameSender {
    identity: string | null;
    name: string | null;
    role: CallRole | null;
}

/** Frame sender value used when the sender is unknown. */
export const UNKNOWN_SENDER: FrameSender = { identity: null, name: null, role: null };

const BOARD_TYPES = ['state', 'stroke', 'fill', 'page', 'clear', 'undo', 'zoom', 'ask'];

const SESSION_IDENTITY = /^user-\d+-[a-z0-9]{6,16}$/;

/**
 * Encodes a frame payload as UTF-8 bytes.
 *
 * @param payload - The payload to encode.
 * @returns The encoded bytes.
 */
export function encodeFrame(payload: unknown): Uint8Array<ArrayBuffer> {
    return new TextEncoder().encode(JSON.stringify(payload)) as Uint8Array<ArrayBuffer>;
}

/**
 * Decodes bytes as a board message.
 *
 * @param raw - The bytes to decode.
 * @returns The board message, or null when the bytes are not a valid board message.
 */
export function decodeBoardMessage(raw: ArrayBuffer | Uint8Array): BoardMessage | null {
    const parsed = decodeJson<BoardMessage>(raw);

    if (parsed === null || !BOARD_TYPES.includes(parsed.type)) {
        return null;
    }

    return parsed;
}

/**
 * Decodes bytes as a presence frame.
 *
 * @param raw - The bytes to decode.
 * @returns The presence frame with normalized surface, cursor, and hand
 *   state. Returns null when the bytes are not a valid presence frame.
 */
export function decodePresence(raw: ArrayBuffer | Uint8Array): PresenceFrame | null {
    const parsed = decodeJson<PresenceFrame>(raw);

    if (parsed === null || parsed.type !== 'presence' || !SESSION_IDENTITY.test(parsed.identity ?? '')) {
        return null;
    }

    return {
        ...parsed,
        surface: parsed.surface === 'pdf' ? 'pdf' : 'canvas',
        cursor: Array.isArray(parsed.cursor) && parsed.cursor.length === 2 ? parsed.cursor : null,
        handRaised: parsed.handRaised === true,
    };
}

/**
 * Decodes bytes as a call comment message.
 *
 * @param raw - The bytes to decode.
 * @returns The comment message with its identifier and body limited in
 *   length. Returns null when the bytes are not a valid comment message.
 */
export function decodeCallMessage(raw: ArrayBuffer | Uint8Array): CallMessage | null {
    const parsed = decodeJson<CallMessage>(raw);

    if (parsed === null || parsed.type !== 'comment') {
        return null;
    }

    if (typeof parsed.id !== 'string' || parsed.id === '') {
        return null;
    }

    const body = (parsed.body ?? '').trim().slice(0, 500);

    if (body === '') {
        return null;
    }

    return {
        type: 'comment',
        id: parsed.id.slice(0, 64),
        body,
        at: Number.isFinite(parsed.at) ? parsed.at : Date.now(),
    };
}

/**
 * Returns the user identifier encoded in a participant identity.
 *
 * @param identity - The participant identity, or null.
 * @returns The user identifier, or null when the identity has no user identifier.
 */
export function userIdFromIdentity(identity: string | null): number | null {
    const match = /^user-(\d+)(?:-[a-z0-9]{6,16})?$/.exec(identity ?? '');

    return match === null ? null : Number(match[1]);
}

/**
 * Returns the role encoded in participant metadata.
 *
 * @param metadata - The participant metadata JSON string, or null.
 * @returns The role, or null when the metadata has no valid role.
 */
export function roleFromMetadata(metadata: string | undefined | null): CallRole | null {
    if (!metadata) {
        return null;
    }

    try {
        const parsed = JSON.parse(metadata) as { role?: string };

        return parsed.role === 'host' || parsed.role === 'participant' ? parsed.role : null;
    } catch {
        return null;
    }
}

function decodeJson<T>(raw: ArrayBuffer | Uint8Array): T | null {
    try {
        const text = new TextDecoder().decode(raw as Uint8Array);

        return JSON.parse(text) as T;
    } catch {
        return null;
    }
}
