import { Head } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import AssignmentsPanel from '@/components/call/AssignmentsPanel';
import BoardWorkspace from '@/components/call/BoardWorkspace';
import CallControls, { type Panel } from '@/components/call/CallControls';
import CallHeader from '@/components/call/CallHeader';
import CallLobby from '@/components/call/CallLobby';
import CallNotices, { type Notice } from '@/components/call/CallNotices';
import CallStage from '@/components/call/CallStage';
import CommentsPanel from '@/components/call/CommentsPanel';
import PeoplePanel from '@/components/call/PeoplePanel';
import PollsPanel from '@/components/call/PollsPanel';
import ConfirmDialog, { type ConfirmRequest } from '@/components/ui/ConfirmDialog';
import { friendlyErrorMessage, notify, notifyError, warnBeforeLeavingCall } from '@/lib/alerts';
import { useBoard, type BoardApi } from '@/hooks/useBoard';
import { useCall } from '@/hooks/useCall';
import { useNotifications } from '@/hooks/useNotifications';
import { usePolls } from '@/hooks/usePolls';
import { usePresence, type PresenceApi } from '@/hooks/usePresence';
import { patchJson, postJson } from '@/lib/http';
import type { RecordingResult } from '@/lib/recording';
import { routes } from '@/lib/routes';
import { muteSound, playCue, soundMuted } from '@/lib/sound';
import { tabSession } from '@/lib/tab-session';
import { copyText, formatBytes } from '@/lib/utils';
import {
    PRESENCE_STALE_MS,
    type BoardMessage,
    type CallMessage,
    type CallParticipant,
    type CallRole,
    type FrameSender,
    type PresenceFrame,
    type RealtimeConfig,
} from '@/realtime';
import type { BoardState, ClassAssignmentView, CommentEntry, PaymentState, RoomStudent, SessionState } from '@/types';

/**
 * Props for the live call room page.
 *
 * @property classroom - The class this room belongs to.
 * @property role - The viewer's role in the call, host or participant.
 * @property session - The session this room belongs to.
 * @property payment - Whether the live room is unlocked for this viewer.
 * @property viewerId - The viewer's user ID.
 * @property viewerName - The viewer's display name.
 * @property students - Students enrolled in the class.
 * @property assignments - Assignments already set for this class.
 * @property board - The initial board state.
 * @property canManageBoard - Whether the viewer can manage the board.
 * @property room - The realtime room identifier.
 * @property realtime - Realtime connection configuration.
 * @property canSeeAttendance - Whether the viewer can open the attendance register.
 */
interface RoomPageProps {
    classroom: {
        id: number;
        name: string;
        join_code: string;
        course: string | null;
        instructor: string | null;
        requires_school_id: boolean;
        school_id_label: string;
    };
    role: CallRole;
    /** The state of the session this room belongs to. */
    session: {
        state: SessionState;
        id: number | null;
        title: string | null;
        description: string | null;
        starts_at: string | null;
        ends_at: string | null;
        host: string | null;
    };
    /** Whether the live room is unlocked for this viewer. */
    payment: PaymentState;
    /** The school identifier this student supplied, when one is required. */
    schoolId: string | null;
    viewerId: number;
    viewerName: string;
    students: RoomStudent[];
    /** Assignments already set for this class. The instructor can add more during the call. */
    assignments: ClassAssignmentView[];
    board: BoardState;
    canManageBoard: boolean;
    room: string;
    realtime: RealtimeConfig;
    canSeeAttendance: boolean;
}

/** The maximum number of comments kept in the room. */
const MAX_COMMENTS = 200;
/** How long copied feedback stays visible, in milliseconds. */
const COPY_FEEDBACK_MS = 1_600;

/**
 * The live classroom room page.
 *
 * This page combines the call, board, presence, polls, comments, and
 * assignments for one class session. Connections are handled by useCall.
 * Board drawings are handled by useBoard. Participant cursors and hand
 * raises are handled by usePresence. Screen components are in
 * components/call. This page handles participant changes, notices, and
 * the actions available in the room.
 *
 * @param props.classroom - The class this room belongs to.
 * @param props.role - The viewer's role in the call.
 * @param props.session - The session this room belongs to.
 * @param props.payment - Whether the live room is unlocked for this viewer.
 * @param props.viewerId - The viewer's user ID.
 * @param props.viewerName - The viewer's display name.
 * @param props.students - Students enrolled in the class.
 * @param props.assignments - Assignments already set for this class.
 * @param props.board - The initial board state.
 * @param props.canManageBoard - Whether the viewer can manage the board.
 * @param props.room - The realtime room identifier.
 * @param props.realtime - Realtime connection configuration.
 * @param props.canSeeAttendance - Whether the viewer can open the attendance register.
 * @returns The live call room page.
 */
export default function LiveCallRoom({
    classroom,
    role,
    session,
    payment,
    schoolId,
    viewerId,
    viewerName,
    students: initialStudents,
    assignments: initialAssignments,
    board: initialBoard,
    canManageBoard,
    realtime,
    canSeeAttendance,
}: RoomPageProps) {
    const backUrl = role === 'host' ? routes.instructor.classroom(classroom.id) : routes.student.home;
    const attendanceUrl = canSeeAttendance ? routes.instructor.classroomAttendance(classroom.id) : null;

    useNotifications();

    const [soundOn, setSoundOn] = useState(() => !soundMuted());
    const [boardOpen, setBoardOpen] = useState(false);
    const [panel, setPanel] = useState<Panel>(null);
    const [comments, setComments] = useState<CommentEntry[]>([]);
    const [draft, setDraft] = useState('');
    const [students, setStudents] = useState<RoomStudent[]>(initialStudents);
    const [assignments, setAssignments] = useState<ClassAssignmentView[]>(initialAssignments);
    const [drawBusy, setDrawBusy] = useState<number | null>(null);
    const [kicking, setKicking] = useState<string | null>(null);
    const [permissionBusy, setPermissionBusy] = useState<string | null>(null);
    const [confirm, setConfirm] = useState<ConfirmRequest | null>(null);
    const [handRaised, setHandRaised] = useState(false);
    const [hidden, setHidden] = useState(() => (typeof document === 'undefined' ? false : document.hidden));
    const [copied, setCopied] = useState(false);
    const [fullscreenBoard, setFullscreenBoard] = useState(false);
    const [fullscreenControlsVisible, setFullscreenControlsVisible] = useState(true);

    // The call hook needs the board and presence hooks. The board and presence
    // hooks need the call hook. Refs hold the latest values and avoid recreating them.
    const boardRef = useRef<BoardApi | null>(null);
    const presenceRef = useRef<PresenceApi | null>(null);
    const askTimers = useRef<number[]>([]);
    const panelRef = useRef<Panel>(null);
    panelRef.current = panel;

    // Stores values from the previous render. Effects use it to announce each change only once.
    const seen = useRef({
        participants: new Map<string, string>(),
        hands: new Set<string>(),
        session: initialBoard.session,
        share: null as string | null,
        error: null as string | null,
    });

    const talkSeen = useRef<{ identity: string | null; canTalk: boolean }>({ identity: null, canTalk: false });

    const secureContext = typeof window === 'undefined' ? true : window.isSecureContext;

    const onBoardFrame = useCallback((message: BoardMessage, sender: FrameSender) => {
        if (message.type === 'state' && askTimers.current.length > 0) {
            askTimers.current.forEach((timer) => window.clearTimeout(timer));
            askTimers.current = [];
        }

        boardRef.current?.applyRemote(message, sender);
    }, []);

    const onPresenceFrame = useCallback((frame: PresenceFrame) => {
        presenceRef.current?.accept(frame);
    }, []);

    const onBoardState = useCallback((state: BoardState) => {
        boardRef.current?.adopt(state);
    }, []);

    const onComment = useCallback(
        (message: CallMessage, sender: FrameSender) => {
            setComments((current) =>
                current.some((comment) => comment.id === message.id)
                    ? current
                    : [
                          ...current,
                          {
                              id: message.id,
                              body: message.body,
                              at: message.at,
                              senderName: sender.name ?? 'Someone',
                              mine: false,
                          },
                      ].slice(-MAX_COMMENTS),
            );

            playCue('message');

            if (panelRef.current !== 'comments') {
                notify({
                    title: sender.name ?? 'Someone',
                    text: message.body,
                    tone: 'info',
                    duration: 5_000,
                });
            }
        },
        [],
    );

    const call = useCall({
        realtime,
        role,
        tabSession: tabSession(),
        secureContext,
        fallbackName: viewerName,
        initialSession: initialBoard.session,
        onBoardFrame,
        onPresenceFrame,
        onComment,
        onBoardState,
    });

    const board = useBoard({
        initial: initialBoard,
        canManage: canManageBoard,
        viewerId,
        saveUrl: routes.board(classroom.id),
        inkUrl: routes.callBoardStrokes(classroom.id),
        uploadUrl: routes.boardDocumentStore(classroom.id),
        identity: call.identity,
        send: call.send.board,
        onNotice: (message) => notify({ title: 'The board was not saved', text: message, tone: 'error' }),
        onUploaded: (name) => {
            notify({ title: `${name} is on the board`, tone: 'success' });
            playCue('copy');
        },
    });
    boardRef.current = board;

    const presence = usePresence({
        active: call.inCall,
        identity: call.identity,
        name: call.name,
        role,
        send: call.send.presence,
        canPublishCursor: board.canDraw,
    });
    presenceRef.current = presence;

    const polls = usePolls(classroom.id, call.inCall, panel === 'polls');

    // Stores whether this browser could draw on the previous render. The effect
    // below uses it to announce a change in drawing permission only once.
    const penSeen = useRef(board.canDraw);

    const state = board.board;
    const hands = useMemo(
        () =>
            new Set(
                presence.frames
                    .filter((frame) => frame.handRaised && presence.now - frame.ts < PRESENCE_STALE_MS)
                    .map((frame) => frame.identity),
            ),
        [presence.frames, presence.now],
    );

    const localParticipant = call.participants.find((participant) => participant.isLocal);
    const canTalk = role === 'host' || localParticipant?.canPublish === true;
    const canShareScreen = canTalk && !call.previewOnly;
    const canManageAudio = canManageBoard && !call.previewOnly;
    const sharing = call.participants.find((participant) => participant.screenShare !== null) ?? null;

    const announcedPoll = useRef<number | null>(null);

    useEffect(() => {
        const poll = polls.active;

        if (!call.inCall || poll === null) {
            announcedPoll.current = null;

            return;
        }

        if (announcedPoll.current === poll.id) {
            return;
        }

        announcedPoll.current = poll.id;

        if (panelRef.current === 'polls') {
            return;
        }

        playCue('message');
        notify({
            title: 'Live poll started',
            text: poll.question,
            tone: 'info',
            duration: 8_000,
            action: {
                label: role === 'host' ? 'Open' : 'Answer',
                onClick: () => setPanel('polls'),
            },
        });
    }, [call.inCall, polls.active, role]);

    // Presence.

    useEffect(() => {
        if (!call.inCall) {
            return;
        }

        presence.update({
            surface: state.surface,
            page: state.page,
            tool: board.tool,
            boardOpen,
            hidden,
            handRaised,
        });
    }, [call.inCall, presence.update, state.surface, state.page, board.tool, boardOpen, hidden, handRaised]);

    useEffect(() => {
        function onVisibility(): void {
            setHidden(document.hidden);
        }

        document.addEventListener('visibilitychange', onVisibility);

        return () => document.removeEventListener('visibilitychange', onVisibility);
    }, []);

    // The host's board holds the drawings for the room. When the session token
    // changes, the host sends the current board state at once. Other browsers
    // replace their board with it instead of waiting for a regular update.
    const announcedRoom = useRef<string | null>(initialBoard.session);

    useEffect(() => {
        const token = call.session;

        if (!call.inCall || !canManageBoard || token === null || announcedRoom.current === token) {
            return;
        }

        announcedRoom.current = token;
        call.send.board({ type: 'state', board: board.board });
    }, [call.inCall, canManageBoard, call.session, call.send, board.board]);

    // Drawings are not stored on the server. A participant who joins late asks
    // the host for the current board. The host replies with the current board.
    // Three attempts are made because a join can happen before the host connects.
    const asked = useRef<string | null>(null);

    useEffect(() => {
        if (!call.inCall || canManageBoard || call.session === null) {
            return;
        }

        const key = `${call.session}:${call.identity ?? 'pending'}`;

        if (asked.current === key) {
            return;
        }

        asked.current = key;

        askTimers.current = [0, 1_200, 3_500].map((delay) =>
            window.setTimeout(() => call.send.board({ type: 'ask' }), delay),
        );

        return () => {
            askTimers.current.forEach((timer) => window.clearTimeout(timer));
            askTimers.current = [];
        };
    }, [call.inCall, call.session, call.identity, call.send, canManageBoard]);

    // Announcements.

    // Detects when the session ends or is replaced by a new session.
    useEffect(() => {
        const before = seen.current.session;
        seen.current.session = call.session;

        if (before === call.session) {
            return;
        }

        if (call.session === null) {
            board.reset();

            // The user has already received a notice for leaving. This notice is
            // for a session that ends while the user is still in the call.
            if (!call.inCall) {
                return;
            }

            playCue('room');
            notify({
                title: 'The room ended',
                text: 'Drawings are kept in the room only, so they are no longer available. The class PDFs are still here.',
                tone: 'warning',
                duration: 8_000,
            });

            return;
        }

        if (before !== null) {
            playCue('room');
            notify({ title: 'A new room started', text: 'The board is blank again for this lesson.', tone: 'info' });
        }
    }, [call.session, call.inCall, board]);

    useEffect(() => {
        const before = seen.current.participants;
        const names = new Map(call.participants.map((participant) => [participant.identity, participant.name]));
        const joined = call.participants.filter((participant) => !participant.isLocal && !before.has(participant.identity));
        const left = [...before.entries()].filter(([identity]) => !names.has(identity));

        seen.current.participants = names;

        joined.forEach((participant) => {
            playCue('join');
            notify({ title: `${participant.name} joined`, tone: 'success' });
        });

        left.forEach(([, name]) => {
            playCue('leave');
            notify({ title: `${name} left`, tone: 'info' });
        });
    }, [call.participants]);

    useEffect(() => {
        const before = seen.current.hands;
        seen.current.hands = hands;

        [...hands]
            .filter((identity) => !before.has(identity) && identity !== call.identity)
            .forEach((identity) => {
                const frame = presence.frames.find((item) => item.identity === identity);

                if (frame === undefined) {
                    return;
                }

                playCue('hand');
                notify({ title: `${frame.name} raised a hand`, tone: 'warning', duration: 6_000 });
            });
    }, [hands, presence.frames, call.identity]);

    // The instructor opens or closes this student's microphone. The audio change
    // has already been applied by the transport. This effect shows a notice about the change.
    useEffect(() => {
        if (!call.inCall || role === 'host') {
            talkSeen.current = { identity: call.identity, canTalk };

            return;
        }

        const previous = talkSeen.current;
        talkSeen.current = { identity: call.identity, canTalk };

        if (previous.identity === null || previous.identity !== call.identity || previous.canTalk === canTalk) {
            return;
        }

        if (canTalk) {
            playCue('join');
            notify({
                title: 'The instructor let you talk',
                text: 'Your microphone is on. Mute it in the bar when you are done.',
                tone: 'success',
                duration: 6_000,
            });

            if (handRaised) {
                setHandRaised(false);
                presenceRef.current?.raiseHand(false);
            }

            return;
        }

        playCue('leave');
        notify({
            title: 'Your microphone was closed',
            text: 'Raise your hand when you want to speak again.',
            tone: 'info',
            duration: 6_000,
        });
    }, [call.inCall, call.identity, canTalk, handRaised, role]);

    useEffect(() => {
        const identity = sharing?.identity ?? null;
        const before = seen.current.share;

        seen.current.share = identity;

        if (identity === null || identity === before || identity === call.identity || sharing === null) {
            return;
        }

        playCue('join');
        notify({
            title: `${sharing.name} is sharing a screen`,
            text: boardOpen ? 'Hide the board to watch the shared screen.' : 'The shared screen is on the main stage.',
            tone: 'info',
            duration: 7_000,
            action: boardOpen ? { label: 'Show screen', onClick: () => setBoardOpen(false) } : undefined,
        });
    }, [sharing, boardOpen, call.identity]);

    // Only one student holds the pen at a time. This effect announces changes
    // for this browser only, when drawing permission starts or ends.
    useEffect(() => {
        const before = penSeen.current;
        penSeen.current = board.canDraw;

        if (before === board.canDraw || canManageBoard) {
            return;
        }

        if (board.canDraw) {
            playCue('pen');

            notify({
                title: 'You can draw now',
                text: 'Pick a pen from the board toolbar.',
                tone: 'success',
                duration: 6_000,
            });

            return;
        }

        notify({ title: 'The pen is back with the instructor', tone: 'info' });
    }, [board.canDraw, canManageBoard]);

    useEffect(() => {
        if (call.error === null || call.error === seen.current.error) {
            return;
        }

        seen.current.error = call.error;
        playCue('error');
        notify({ title: 'Call problem', text: call.error, tone: 'error', duration: 9_000 });
    }, [call.error]);

    useEffect(() => {
        if (call.audioBlocked) {
            playCue('error');
        }
    }, [call.audioBlocked]);

    // The recording hook saves the file when recording stops. This effect shows
    // a notice with the file name and size.
    const announcedRecording = useRef<RecordingResult | null>(null);

    useEffect(() => {
        const result = call.lastRecording;

        if (result === null || announcedRecording.current === result) {
            return;
        }

        announcedRecording.current = result;
        playCue('copy');
        notify({
            title: 'Recording saved to this device',
            text: `${result.fileName} · ${formatBytes(result.blob.size)}. Nothing was uploaded.`,
            tone: 'success',
            duration: 10_000,
        });
    }, [call.lastRecording]);

    // Warns the user before the tab closes during a call or a recording. The
    // browser shows its own confirmation because a custom dialog cannot run in this event.
    useEffect(() => {
        if (!call.recording && !call.inCall) {
            return;
        }

        const warn = (event: BeforeUnloadEvent): void => {
            event.preventDefault();
            event.returnValue = '';
        };

        window.addEventListener('beforeunload', warn);

        return () => window.removeEventListener('beforeunload', warn);
    }, [call.recording, call.inCall]);

    // Warns the user when the browser back button is pressed during a call. A
    // history entry is added while the call is open. Going back removes that
    // entry, so a new entry is added and the user is asked to confirm leaving the lesson.
    const leavingApproved = useRef(false);

    useEffect(() => {
        if (!call.inCall) {
            return;
        }

        window.history.pushState({ cognitaCallGuard: true }, '', window.location.href);

        const onPopState = (): void => {
            if (leavingApproved.current) {
                return;
            }

            window.history.pushState({ cognitaCallGuard: true }, '', window.location.href);

            void warnBeforeLeavingCall().then((confirmed) => {
                if (!confirmed) {
                    return;
                }

                leavingApproved.current = true;
                window.history.back();
            });
        };

        window.addEventListener('popstate', onPopState);

        return () => window.removeEventListener('popstate', onPopState);
    }, [call.inCall]);

    // Actions.

    // Sending a presence frame is a side effect. It must not be inside a state
    // updater because React can run an updater more than once. A duplicate
    // frame would raise the hand twice, and the next toggle would cancel it.
    const toggleHand = useCallback(() => {
        const next = !handRaised;

        setHandRaised(next);
        presenceRef.current?.raiseHand(next);
    }, [handRaised]);

    const toggleScreenShare = useCallback(() => {
        if (!call.screenShareEnabled) {
            setBoardOpen(false);
            setFullscreenBoard(false);
            setFullscreenControlsVisible(true);
        }

        void call.toggleScreenShare();
    }, [call.screenShareEnabled, call.toggleScreenShare]);

    const toggleSound = useCallback(() => {
        setSoundOn((current) => !current);
    }, []);

    const handleFullscreenChange = useCallback((active: boolean): void => {
        setFullscreenBoard(active);

        if (active) {
            setFullscreenControlsVisible(true);
        }
    }, []);

    const toggleBoard = useCallback(() => {
        const next = !boardOpen;

        setBoardOpen(next);

        if (!next) {
            setFullscreenBoard(false);
            setFullscreenControlsVisible(true);
        }
    }, [boardOpen]);

    // Only this effect writes the sound preference, so the choice is kept after a refresh.
    useEffect(() => {
        muteSound(!soundOn);
    }, [soundOn]);

    const toggleRecording = useCallback(async (): Promise<void> => {
        if (call.recording) {
            await call.stopRecording();

            return;
        }

        try {
            await call.startRecording(classroom.name);
            playCue('copy');
            notify({
                title: 'Recording to this device',
                text: 'Press Stop when the lesson is over. The file downloads; nothing is uploaded.',
                tone: 'info',
                duration: 7_000,
            });
        } catch (error) {
            notify({
                title: 'Recording could not start',
                text: friendlyErrorMessage(error),
                tone: 'error',
            });
        }
    }, [call.recording, call.startRecording, call.stopRecording, classroom.name]);

    const copyKey = useCallback(async (): Promise<void> => {
        if (!(await copyText(classroom.join_code))) {
            notify({ title: 'Could not copy the key', text: classroom.join_code, tone: 'warning' });

            return;
        }

        setCopied(true);
        playCue('copy');
        notify({ title: 'Class key copied', text: classroom.join_code, tone: 'success' });
        window.setTimeout(() => setCopied(false), COPY_FEEDBACK_MS);
    }, [classroom.join_code]);

    const assignmentCreated = useCallback(
        (assignment: ClassAssignmentView): void => {
            setAssignments((current) => [assignment, ...current.filter((item) => item.id !== assignment.id)]);
            playCue('copy');
            notify({
                title: 'Assignment created',
                text: `${assignment.title} is now visible to the class.`,
                tone: 'success',
            });
        },
        [],
    );

    const sendComment = useCallback(() => {
        const body = draft.trim();

        if (body === '' || !call.inCall) {
            return;
        }

        const message: CallMessage = {
            type: 'comment',
            id: `c-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`,
            at: Date.now(),
            body,
        };

        call.send.comment(message);
        setComments((current) =>
            [...current, { id: message.id, body, at: message.at, senderName: call.name, mine: true }].slice(-MAX_COMMENTS),
        );
        setDraft('');
    }, [draft, call.inCall, call.send, call.name]);

    const leave = useCallback(async (): Promise<void> => {
        await call.leave();
        setBoardOpen(false);
        setFullscreenBoard(false);
        setFullscreenControlsVisible(true);
        setPanel(null);
        setHandRaised(false);
        playCue('leave');
        notify({
            title: 'You left the call',
            text:
                role === 'host'
                    ? 'The class session stays open. Press End class when the lesson is over.'
                    : 'The class session stays open; rejoin with the same link when you are ready.',
            tone: 'info',
        });
    }, [call.leave, role]);

    const endClass = useCallback((): void => {
        setConfirm({
            title: 'End the class for everyone?',
            description:
                'Every participant is disconnected, open attendance closes, and the next join starts a new class session with a blank board.',
            confirmLabel: 'End class',
            tone: 'danger',
            onConfirm: () => {
                setConfirm(null);

                void (async () => {
                    try {
                        await call.endClass();
                        setBoardOpen(false);
                        setFullscreenBoard(false);
                        setFullscreenControlsVisible(true);
                        setPanel(null);
                        setHandRaised(false);
                        playCue('leave');
                        notify({
                            title: 'Class ended',
                            text: 'Everyone was disconnected and attendance is closed.',
                            tone: 'success',
                        });
                    } catch (error) {
                        notify({
                            title: 'The class could not be ended',
                            text: friendlyErrorMessage(error),
                            tone: 'error',
                        });
                    }
                })();
            },
        });
    }, [call.endClass]);

    const removeParticipant = useCallback(
        (participant: CallParticipant): void => {
            setConfirm({
                title: `Remove ${participant.name}?`,
                description: 'This participant leaves this call at once and can rejoin with the class key.',
                confirmLabel: 'Remove',
                tone: 'danger',
                onConfirm: () => {
                    setConfirm(null);
                    setKicking(participant.identity);

                    void (async () => {
                        try {
                            await postJson(routes.callParticipantRemove(classroom.id, participant.identity), {});
                            playCue('leave');
                            notify({ title: `${participant.name} was removed from the call`, tone: 'success' });
                        } catch (error) {
                            notifyError(error);
                        } finally {
                            setKicking(null);
                        }
                    })();
                },
            });
        },
        [classroom.id],
    );

    const setTalkPermission = useCallback(
        (participant: CallParticipant, allowed: boolean): void => {
            setPermissionBusy(participant.identity);

            void (async () => {
                try {
                    await postJson(routes.callParticipantPermission(classroom.id, participant.identity), {
                        can_talk: allowed,
                    });

                    playCue(allowed ? 'join' : 'leave');
                    notify({
                        title: allowed
                            ? `${participant.name} can talk now`
                            : `${participant.name} was muted`,
                        text: allowed
                            ? 'Their microphone is open for this call only.'
                            : 'They can raise a hand to ask again.',
                        tone: 'info',
                    });
                } catch (error) {
                    notifyError(error);
                } finally {
                    setPermissionBusy(null);
                }
            })();
        },
        [classroom.id],
    );

    const toggleStudentDrawing = useCallback(
        (student: RoomStudent): void => {
            setDrawBusy(student.id);

            void (async () => {
                try {
                    const result = await patchJson<{ can_draw: boolean }>(
                        routes.instructor.studentDrawing(classroom.id, student.id),
                        { can_draw: !student.can_draw },
                    );

                    const next = students.map((item) =>
                        item.id === student.id ? { ...item, can_draw: result.can_draw } : item,
                    );

                    setStudents(next);
                    board.shareDrawers(next.filter((item) => item.can_draw).map((item) => item.id));

                    if (result.can_draw) {
                        playCue('pen');
                    }

                    notify({
                        title: result.can_draw ? `${student.name} can draw now` : `${student.name} can no longer draw`,
                        tone: 'info',
                    });
                } catch (error) {
                    notifyError(error);
                } finally {
                    setDrawBusy(null);
                }
            })();
        },
        [classroom.id, students, board],
    );

    // Keyboard shortcuts.

    useEffect(() => {
        function onKey(event: KeyboardEvent): void {
            if (event.metaKey || event.ctrlKey || event.altKey) {
                return;
            }

            const target = event.target as HTMLElement | null;

            if (target !== null && ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName)) {
                return;
            }

            if (event.key === 'Escape') {
                setPanel(null);
                setConfirm(null);

                return;
            }

            if (!call.inCall) {
                return;
            }

            switch (event.key.toLowerCase()) {
                case 'm':
                    void call.toggleMicrophone();
                    break;
                case 'b':
                    setBoardOpen((current) => !current);
                    break;
                case 'h':
                    toggleHand();
                    break;
                case 'p':
                    setPanel((current) => (current === 'polls' ? null : 'polls'));
                    break;
                case 'r':
                    if (call.canRecord) {
                        void toggleRecording();
                    }
                    break;
                default:
                    break;
            }
        }

        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, [call.inCall, call.canRecord, call.toggleMicrophone, toggleHand, toggleRecording]);

    // Notices.

    const notices: Notice[] = [];

    if (call.inCall) {
        if (call.previewOnly) {
            notices.push({
                id: 'preview',
                tone: 'info',
                title: `${call.driver} preview`,
                description: 'No call server is configured, so the board is shared with tabs on this device only.',
            });
        }

        if (call.recording) {
            notices.push({
                id: 'recording',
                tone: 'info',
                title: 'Recording on this device',
                description: 'Lesson audio and any shared screen are saved locally when you stop. Nothing is uploaded.',
            });
        }

        if (call.reconnecting) {
            notices.push({
                id: 'reconnecting',
                tone: 'warn',
                title: 'Reconnecting…',
                description: 'Your microphone and the board resume when the connection is back.',
            });
        }

        if (call.audioBlocked) {
            notices.push({
                id: 'audio',
                tone: 'warn',
                title: 'Sound is blocked',
                description: 'Playback is paused until you interact with the page.',
                action: { label: 'Enable sound', onClick: () => void call.enableAudio() },
            });
        }

        if (role === 'participant' && !canTalk) {
            notices.push({
                id: 'listen-only',
                tone: 'info',
                title: 'You are listening only',
                description: handRaised
                    ? 'Your hand is raised. The instructor can open your microphone.'
                    : 'Raise your hand to ask the instructor to let you talk.',
            });
        }

        if (!secureContext && realtime.secureUrl !== null) {
            notices.push({
                id: 'secure',
                tone: 'warn',
                title: 'This page is not on https',
                description: 'The browser will not open a microphone here.',
            });
        }

        if (call.notice !== null) {
            notices.push({ id: 'notice', tone: 'info', title: call.notice });
        }

        if (sharing !== null && boardOpen) {
            notices.push({
                id: 'screen-share',
                tone: 'info',
                title: `${sharing.name} is sharing a screen`,
                description: 'Hide the board to watch the shared screen.',
                action: { label: 'Hide board', onClick: () => setBoardOpen(false) },
            });
        }

        if (role === 'participant' && state.session === null) {
            notices.push({
                id: 'waiting',
                tone: 'info',
                title: 'Waiting for the instructor',
                description: 'The board opens when they start the room.',
            });
        }
    }

    const callControls = (
        <CallControls
            micEnabled={call.micEnabled}
            canTalk={canTalk}
            screenShareEnabled={call.screenShareEnabled}
            canShareScreen={canShareScreen}
            handRaised={handRaised}
            boardOpen={boardOpen}
            panel={panel}
            audioBlocked={call.audioBlocked}
            participantCount={call.participants.length}
            commentCount={comments.length}
            pollCount={polls.active === null ? 0 : 1}
            assignmentCount={assignments.length}
            canAssign={role === 'host'}
            recording={call.recording}
            recordingSeconds={call.recordingSeconds}
            canRecord={call.canRecord}
            onToggleRecording={() => void toggleRecording()}
            onToggleMic={() => void call.toggleMicrophone()}
            onToggleScreenShare={toggleScreenShare}
            onToggleHand={toggleHand}
            onToggleBoard={toggleBoard}
            onHideControls={fullscreenBoard ? () => setFullscreenControlsVisible(false) : undefined}
            onPanel={setPanel}
            onEnableAudio={() => void call.enableAudio()}
            onLeave={() => void leave()}
            onEndClass={role === 'host' ? endClass : undefined}
        />
    );

    function renderSidePanel(): ReactNode {
        if (!call.inCall) {
            return null;
        }

        if (panel === 'people') {
            return (
                <PeoplePanel
                    open
                    participants={call.participants}
                    hands={hands}
                    students={students}
                    canManage={canManageBoard}
                    canManageAudio={canManageAudio}
                    selectedDrawers={state.allowedDrawerIds.length}
                    boardSurface={state.surface}
                    drawBusy={drawBusy}
                    kicking={kicking}
                    permissionBusy={permissionBusy}
                    mediaPath={call.mediaPath}
                    onClose={() => setPanel(null)}
                    onToggleStudentDrawing={toggleStudentDrawing}
                    onSetTalkPermission={setTalkPermission}
                    onRemove={removeParticipant}
                />
            );
        }

        if (panel === 'comments') {
            return (
                <CommentsPanel
                    open
                    comments={comments}
                    draft={draft}
                    myName={call.name}
                    onDraft={setDraft}
                    onSend={sendComment}
                    onClose={() => setPanel(null)}
                />
            );
        }

        if (panel === 'assignments' && role === 'host') {
            return (
                <AssignmentsPanel
                    open
                    classroomId={classroom.id}
                    assignments={assignments}
                    onClose={() => setPanel(null)}
                    onCreated={assignmentCreated}
                />
            );
        }

        if (panel === 'polls') {
            return (
                <PollsPanel
                    open
                    role={role}
                    polls={polls.polls}
                    active={polls.active}
                    onClose={() => setPanel(null)}
                    onCreate={async (input) => {
                        await polls.create(input);
                    }}
                    onRespond={async (pollId, response) => {
                        await polls.respond(pollId, response);
                    }}
                    onClosePoll={async (pollId) => {
                        await polls.close(pollId);
                    }}
                    onRefresh={polls.refresh}
                />
            );
        }

        return null;
    }

    const sidePanel = renderSidePanel();

    const handsUp = [...hands].filter((identity) => identity !== call.identity).length;

    return (
        <>
            <Head title={`${classroom.name} · Live call`} />

            <div className="call-shell">
                <CallHeader
                    name={classroom.name}
                    course={classroom.course}
                    instructor={classroom.instructor}
                    joinCode={classroom.join_code}
                    backUrl={backUrl}
                    attendanceUrl={attendanceUrl}
                    inCall={call.inCall}
                    reconnecting={call.reconnecting}
                    participantCount={call.participants.length}
                    raisedHands={handsUp}
                    soundMuted={!soundOn}
                    copied={copied}
                    recording={call.recording}
                    recordingSeconds={call.recordingSeconds}
                    onToggleSound={toggleSound}
                    onCopyKey={() => void copyKey()}
                    onShowHands={() => setPanel('people')}
                />

                {/*
                  App layout, one viewport tall. On phones the stage flexes
                  between a pinned header and a pinned thumb bar; panels
                  open as a bottom sheet over a backdrop instead of pushing
                  the call down the page. From lg up the same panel becomes
                  the familiar right-hand column beside the stage.
                */}
                <div className="relative flex min-h-0 flex-1">
                    <main className="call-main">
                        {call.inCall ? (
                            <>
                                {notices.length > 0 ? (
                                    <div className="shrink-0 px-2 pt-2 sm:px-3">
                                        <div className="max-h-[30dvh] overflow-y-auto overscroll-contain">
                                            <CallNotices notices={notices} />
                                        </div>
                                    </div>
                                ) : null}

                                <div className="relative flex min-h-0 flex-1 flex-col">
                                    {boardOpen ? (
                                        <BoardWorkspace
                                            board={board}
                                            presence={presence.frames}
                                            now={presence.now}
                                            canManage={canManageBoard}
                                            live={call.session !== null}
                                            participants={call.participants}
                                            hands={hands}
                                            onCursor={(point) => presence.update({ cursor: point })}
                                            onNewRoom={() => void call.startFreshRoom()}
                                            onFullscreenChange={handleFullscreenChange}
                                            fullscreenControls={callControls}
                                            fullscreenPanel={sidePanel ?? undefined}
                                        showFullscreenControls={fullscreenControlsVisible}
                                        onShowFullscreenControls={() => setFullscreenControlsVisible(true)}
                                        sidePanelOpen={panel !== null}
                                    />
                                    ) : (
                                        <CallStage
                                            participants={call.participants}
                                            hands={hands}
                                            layout="grid"
                                            onScreenShareSize={call.reportScreenShareSize}
                                        />
                                    )}
                                </div>

                                {fullscreenBoard ? null : callControls}
                            </>
                        ) : (
                            <div className="min-h-0 flex-1 overflow-y-auto overscroll-contain">
                                <CallLobby
                                classroom={classroom}
                                role={role}
                                sessionState={session.state}
                                sessionTitle={session.title}
                                sessionDescription={session.description}
                                sessionStartsAt={session.starts_at}
                                payment={payment}
                                schoolId={schoolId}
                                schoolIdRequired={classroom.requires_school_id}
                                schoolIdLabel={classroom.school_id_label}
                                touchUrl={routes.callSessionTouch(classroom.id)}
                                backUrl={backUrl}
                                driver={call.driver}
                                previewOnly={call.previewOnly}
                                secureContext={secureContext}
                                secureUrl={realtime.secureUrl}
                                joining={call.joining}
                                phase={call.phase}
                                error={call.error}
                                notice={call.notice}
                                onJoin={() => void call.join()}
                                />
                            </div>
                        )}
                    </main>

                    {fullscreenBoard || sidePanel === null ? null : (
                        <>
                            <button
                                type="button"
                                className="fade-in fixed inset-0 z-40 touch-manipulation bg-stage-ink/45 backdrop-blur-[2px] lg:hidden"
                                aria-label="Close panel"
                                onClick={() => setPanel(null)}
                            />
                            <div
                                className="sheet-in fixed inset-x-0 bottom-0 z-50 flex max-h-[86dvh] flex-col rounded-t-[22px] bg-stage-raised pb-[env(safe-area-inset-bottom)] shadow-[0_-16px_48px_rgba(0,0,0,0.35)] lg:static lg:z-auto lg:max-h-none lg:w-[340px] lg:shrink-0 lg:rounded-none lg:border-l lg:border-stage-line lg:bg-transparent lg:pb-0 lg:shadow-none lg:[animation:none]"
                                role="region"
                                aria-label={
                                    panel === 'people'
                                        ? 'Participants panel'
                                        : panel === 'comments'
                                          ? 'Comments panel'
                                          : panel === 'polls'
                                            ? 'Polls panel'
                                            : 'Assignments panel'
                                }
                            >
                                <div className="flex shrink-0 justify-center pt-2 pb-1 lg:hidden" aria-hidden="true">
                                    <span className="h-1.5 w-10 rounded-full bg-stage-ink/20" />
                                </div>
                                {sidePanel}
                            </div>
                        </>
                    )}
                </div>
            </div>

            <ConfirmDialog request={confirm} onClose={() => setConfirm(null)} />
        </>
    );
}
