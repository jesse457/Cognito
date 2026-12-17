/**
 * Requests to the application call endpoints.
 *
 * Joining a call uses these endpoints to request a provider grant, the
 * current room state, and the current board state.
 */
import { routes } from '@/lib/routes';
import { leaveBeacon, requestData, sendQuietly } from '@/lib/http';
import type { CallRole } from '@/realtime/protocol';
import type { AttendanceSession } from '@/realtime/types';
import type { BoardState } from '@/types';

/**
 * A call grant returned by the server.
 *
 * @property url - The call server URL to connect to.
 * @property token - The access token for the call server.
 * @property room - The name of the call room.
 * @property identity - The participant identity assigned by the server.
 * @property role - The participant role in the call.
 * @property expires_at - The time at which the grant expires.
 * @property session - The live session identifier, or null when no session is live.
 * @property board - The current board state, or null when no board is available.
 * @property attendance - The attendance session, or null when attendance is not active.
 */
export interface CallGrant {
    url: string;
    token: string;
    room: string;
    identity: string;
    role: CallRole;
    expires_at: string;
    session: string | null;
    board: BoardState | null;
    attendance: AttendanceSession | null;
}

/**
 * The current state of a call room.
 *
 * @property session - The live session identifier, or null when no session is live.
 * @property live - Whether a session is live.
 * @property board - The current board state, or null when no board is available.
 * @property attendance - The attendance session, or null when attendance is not active.
 */
export interface RoomState {
    session: string | null;
    live: boolean;
    board: BoardState | null;
    attendance: AttendanceSession | null;
}

/**
 * The result of one call server check.
 *
 * @property key - The check identifier.
 * @property label - The display label for the check.
 * @property ok - Whether the check passed.
 * @property detail - A short description of the result.
 */
export interface DoctorCheck {
    key: string;
    label: string;
    ok: boolean;
    detail: string;
}

/**
 * The results of all call server checks.
 *
 * @property url - The call server URL that was checked.
 * @property secure_url - The secure call server URL, or null when none is configured.
 * @property checks - The result of each check.
 */
export interface DoctorReport {
    url: string;
    secure_url: string | null;
    checks: DoctorCheck[];
}

/**
 * Requests a call grant from the server.
 *
 * @param classroomId - The classroom to join.
 * @param session - The per-tab session value sent with the request.
 * @returns The call grant returned by the server.
 */
export function requestGrant(classroomId: number, session: string, boardSession?: string | null): Promise<CallGrant> {
    return requestData<CallGrant>(routes.callToken(classroomId), {
        method: 'POST',
        json: boardSession ? { session, board_session: boardSession } : { session },
    });
}

/**
 * Joins a room or sends a room heartbeat.
 *
 * @param classroomId - The classroom whose room to join or touch.
 * @param knownSession - The board session token this client already holds. When it still matches, the server answers with light board settings instead of re-sending documents and strokes.
 * @returns The current room state.
 */
export function touchRoom(classroomId: number, knownSession?: string | null): Promise<RoomState> {
    return postRoom(routes.callSessionTouch(classroomId), knownSession ? { session: knownSession } : {});
}

/**
 * Sends a leave request for this browser.
 *
 * Leaving does not end the class session.
 *
 * @param classroomId - The classroom to leave.
 */
export function leaveRoom(classroomId: number): void {
    leaveBeacon(routes.callSessionLeave(classroomId));
}

/**
 * Starts a new room.
 *
 * @param classroomId - The classroom whose room to restart.
 * @returns The current room state.
 */
export function restartRoom(classroomId: number): Promise<RoomState> {
    return postRoom(routes.callSessionRestart(classroomId));
}

/**
 * Sends an empty POST request to a room control URL.
 *
 * @param url - The room control URL.
 * @returns The current room state.
 */
function postRoom(url: string, json: Record<string, unknown> = {}): Promise<RoomState> {
    return requestData<RoomState>(url, { method: 'POST', json });
}

/**
 * Ends the class session for all participants.
 *
 * @param classroomId - The classroom whose session to end.
 * @returns An object that reports the session as ended, with its end time.
 */
export function endClass(classroomId: number): Promise<{ live: false; ended_at: string }> {
    return requestData<{ live: false; ended_at: string }>(routes.callSessionEnd(classroomId), {
        method: 'POST',
        json: {},
    });
}

/**
 * Requests a call server check report.
 *
 * @param classroomId - The classroom for the check report.
 * @returns The check report, or null when the request fails.
 */
export async function requestDoctor(classroomId: number): Promise<DoctorReport | null> {
    try {
        return await requestData<DoctorReport>(routes.callDoctor(classroomId));
    } catch {
        return null;
    }
}

/**
 * Sends an attendance heartbeat. Failures are ignored.
 *
 * @param session - The attendance session to report.
 */
export function pingAttendance(session: AttendanceSession): void {
    void sendQuietly(routes.callAttendancePing(session.classroom_id, session.id), { method: 'POST', json: {} });
}

/**
 * Sends an attendance leave request for this browser.
 *
 * @param session - The attendance session to leave.
 */
export function leaveAttendance(session: AttendanceSession): void {
    leaveBeacon(routes.callAttendanceLeave(session.classroom_id, session.id));
}
