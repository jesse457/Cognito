import { useCallback, useEffect, useRef, useState } from 'react';
import {
    CLOSED_SHAPE_TOOLS,
    ERASER_WIDTHS,
    INK_COLORS,
    INK_WIDTHS,
    LASER_TTL_MS,
    SURFACE_LABEL,
    ZOOM,
    nextStrokeId,
    pagesForSurface,
    sortStrokes,
} from '@/lib/board';
import { ApiError, postForm, postJson } from '@/lib/http';
import { routes } from '@/lib/routes';
import { StrokeLedger } from '@/lib/stroke-ledger';
import { userIdFromIdentity, type BoardMessage, type FrameSender } from '@/realtime';
import type { BoardDocumentSummary, BoardState, BoardStroke, BoardSurface, BoardTool } from '@/types';
import { useBoardSync } from './useBoardSync';

/**
 * Options for useBoard.
 *
 * @property initial - The initial board state.
 * @property canManage - Whether the local user is the instructor. The
 *   instructor controls the surface, page, and drawing permission.
 * @property viewerId - The local user identifier, used for drawing permission.
 * @property saveUrl - The URL for saving board settings.
 * @property inkUrl - The URL that stores drawing changes for the live session.
 * @property uploadUrl - The URL for uploading a PDF document.
 * @property identity - The local participant identity, or null before joining.
 * @property send - Sends a board message to other participants.
 * @property onNotice - Called with a user-facing message for a failed action.
 * @property onUploaded - Called with the file name after a document is uploaded
 *   or selected.
 */
export interface UseBoardOptions {
    initial: BoardState;
    canManage: boolean;
    viewerId: number;
    saveUrl: string;
    inkUrl: string;
    uploadUrl: string;
    identity: string | null;
    send: (message: BoardMessage, kind?: 'reliable' | 'lossy', destination?: string) => void;
    onNotice: (message: string) => void;
    onUploaded?: (name: string) => void;
}

/**
 * Board state and actions returned by useBoard.
 *
 * @property board - The current board state.
 * @property canDraw - Whether the local user may draw.
 * @property canUndo - Whether the local user has a stroke that can be undone.
 * @property canRedo - Whether an undone stroke can be restored.
 * @property uploading - Whether a document upload or selection is in progress.
 * @property tool - The selected board tool.
 * @property color - The selected ink color.
 * @property fillColor - The selected fill color for closed shapes ('' for no fill).
 * @property width - The selected ink width.
 * @property eraserWidth - The selected eraser width.
 * @property zoom - The current zoom factor.
 * @property setTool - Sets the selected board tool.
 * @property setColor - Sets the selected ink color.
 * @property setWidth - Sets the selected ink width.
 * @property setEraserWidth - Sets the selected eraser width.
 * @property setZoom - Sets the zoom factor within the allowed range.
 * @property addStroke - Adds a stroke drawn by the local user.
 * @property fillStroke - Fills one empty closed shape with the given color.
 * @property undo - Removes the newest local stroke that is still on the board.
 * @property redo - Restores the most recently undone stroke.
 * @property clearPage - Removes all strokes from the current surface and page.
 * @property flipPage - Changes the current page.
 * @property changeSurface - Changes the board surface.
 * @property setPageCount - Sets the page count reported for a PDF document.
 * @property uploadPdf - Uploads a PDF file and makes it the current board document.
 * @property presentPdf - Makes an uploaded PDF document the current board document.
 * @property applyRemote - Applies a board message received from another participant.
 * @property shareDrawers - Applies a new list of participants who may draw and
 *   sends the updated board state.
 * @property adopt - Applies a board state received from the server.
 * @property reset - Clears strokes and the session from the local board.
 * @property newStrokeId - Returns a new stroke identifier.
 */
export interface BoardApi {
    board: BoardState;
    canDraw: boolean;
    canUndo: boolean;
    canRedo: boolean;
    uploading: boolean;
    tool: BoardTool;
    color: string;
    fillColor: string;
    width: number;
    eraserWidth: number;
    zoom: number;
    setTool: (tool: BoardTool) => void;
    setColor: (color: string) => void;
    setFillColor: (color: string) => void;
    setWidth: (width: number) => void;
    setEraserWidth: (width: number) => void;
    setZoom: (zoom: number) => void;
    addStroke: (stroke: BoardStroke) => void;
    fillStroke: (id: number, fill: string) => void;
    undo: () => void;
    redo: () => void;
    clearPage: () => void;
    flipPage: (page: number) => void;
    changeSurface: (surface: BoardSurface) => void;
    setPageCount: (pages: number) => void;
    uploadPdf: (file: File) => Promise<void>;
    presentPdf: (document: BoardDocumentSummary) => Promise<void>;
    applyRemote: (message: BoardMessage, sender: FrameSender) => void;
    shareDrawers: (ids: number[]) => void;
    adopt: (state: BoardState) => void;
    reset: () => void;
    newStrokeId: typeof nextStrokeId;
}

/**
 * Manages the shared board state and board actions.
 *
 * A student can draw only when the host has selected that student. Undo can
 * remove only a stroke drawn by the current user, except that the host can
 * undo any stroke in a remote frame. Strokes are sent as realtime frames and
 * are not included in saved board settings. A server board state from a
 * different session replaces local strokes instead of merging with them.
 *
 * @param options - The board options.
 * @returns The board state and board actions.
 */
export function useBoard(options: UseBoardOptions): BoardApi {
    const optionsRef = useRef(options);
    optionsRef.current = options;

    const [board, setBoard] = useState<BoardState>(options.initial);
    const [uploading, setUploading] = useState(false);
    const [tool, setToolState] = useState<BoardTool>('pen');
    const [color, setColor] = useState(INK_COLORS[0]);
    const [fillColor, setFillColor] = useState('');
    const [width, setWidth] = useState(INK_WIDTHS[1]);
    const [eraserWidth, setEraserWidth] = useState(ERASER_WIDTHS[1]);
    const [zoom, setZoom] = useState(1);

    const boardRef = useRef(options.initial);
    const ledger = useRef(new StrokeLedger());
    /** Last page selected for each surface. */
    const pageMemory = useRef({
        canvas: options.initial.surface === 'canvas' ? options.initial.page : 1,
        pdf: options.initial.pdfPage ?? (options.initial.surface === 'pdf' ? options.initial.page : 1),
    });
    const redoStack = useRef<BoardStroke[]>([]);

    // A save response can contain a newer room. Adopt it with the same
    // function used for heartbeat board states.
    const adoptRef = useRef<(next: BoardState) => void>(() => undefined);

    // Time of the last reported drawing save failure. This limits repeated
    // failure messages for consecutive strokes.
    const inkFailureAt = useRef(0);

    /**
     * Stores one drawing change on the server for this live session.
     *
     * The stroke is shown locally and sent to the room before this request
     * finishes. A failure is reported at most once every 10 seconds.
     *
     * @param payload - The action body accepted by the board strokes endpoint.
     * @returns Nothing. Errors are reported through the notice callback.
     */
    const persistInk = useCallback((payload: Record<string, unknown>): void => {
        void postJson(optionsRef.current.inkUrl, payload).catch((error: unknown) => {
            const now = Date.now();

            if (now - inkFailureAt.current < 10_000) {
                return;
            }

            inkFailureAt.current = now;
            optionsRef.current.onNotice(
                error instanceof ApiError
                    ? error.message
                    : 'Your last drawing could not be saved. Check your connection and draw again.',
            );
        });
    }, []);
    const sync = useBoardSync(options.saveUrl, options.onNotice, (next) => adoptRef.current(next));

    const commit = useCallback((next: BoardState) => {
        boardRef.current = next;
        setBoard(next);
    }, []);

    // The local user can draw when they manage the board or when the host
    // has included them in allowedDrawerIds.
    const canDraw = options.canManage || board.allowedDrawerIds.includes(options.viewerId);

    // Selecting the paint bucket carries the current ink colour so that the
    // first pour already has a colour. The fill palette can change it.
    const setTool = useCallback(
        (next: BoardTool) => {
            setToolState(next);

            if (next === 'fill') {
                setFillColor((current) => (current === '' ? color : current));
            }
        },
        [color],
    );

    const broadcastState = useCallback((next: BoardState, destination?: string) => {
        optionsRef.current.send({ type: 'state', board: next }, 'reliable', destination);
    }, []);

    // Local editing actions.

    const addStroke = useCallback(
        (stroke: BoardStroke) => {
            if (!canDraw) {
                return;
            }

            const current = boardRef.current;
            const owned: BoardStroke = { ...stroke, by: stroke.by ?? optionsRef.current.identity ?? undefined };

            if (owned.tool !== 'laser') {
                redoStack.current = [];
                ledger.current.remember(owned.id, owned.by ?? null);
            }

            const strokes = sortStrokes([...current.strokes, owned]);
            commit({ ...current, strokes });
            optionsRef.current.send({ type: 'stroke', stroke: owned });

            if (owned.tool !== 'laser') {
                persistInk({ action: 'add', stroke: owned });
            }
        },
        [canDraw, commit, persistInk],
    );

    const fillStroke = useCallback(
        (id: number, fill: string) => {
            if (!canDraw || fill === '') {
                return;
            }

            const current = boardRef.current;
            const target = current.strokes.find((stroke) => stroke.id === id);

            if (
                target === undefined ||
                !CLOSED_SHAPE_TOOLS.includes(target.tool) ||
                (target.fill !== undefined && target.fill !== '')
            ) {
                return;
            }

            commit({
                ...current,
                strokes: current.strokes.map((stroke) => (stroke.id === id ? { ...stroke, fill } : stroke)),
            });
            optionsRef.current.send({ type: 'fill', id, fill });
            persistInk({ action: 'fill', id, fill });
        },
        [canDraw, commit, persistInk],
    );

    const undo = useCallback(() => {
        const current = boardRef.current;
        const id = ledger.current.latestOn(current.strokes);

        if (id === null) {
            return;
        }

        const removed = current.strokes.find((stroke) => stroke.id === id) ?? null;

        ledger.current.forget(id);

        if (removed !== null) {
            redoStack.current = [...redoStack.current.slice(-39), removed];
        }

        const strokes = current.strokes.filter((stroke) => stroke.id !== id);
        commit({ ...current, strokes });
        optionsRef.current.send({ type: 'undo', id });
        persistInk({ action: 'remove', id });
    }, [commit, persistInk]);

    const redo = useCallback(() => {
        const stroke = redoStack.current.pop();

        if (stroke === undefined) {
            return;
        }

        const current = boardRef.current;

        if (current.strokes.some((item) => item.id === stroke.id)) {
            return;
        }

        const restored: BoardStroke = { ...stroke, by: stroke.by ?? optionsRef.current.identity ?? undefined };

        ledger.current.remember(restored.id, restored.by ?? null);
        commit({ ...current, strokes: sortStrokes([...current.strokes, restored]) });
        optionsRef.current.send({ type: 'stroke', stroke: restored });

        if (restored.tool !== 'laser') {
            persistInk({ action: 'add', stroke: restored });
        }
    }, [commit, persistInk]);

    const clearPage = useCallback(() => {
        if (!optionsRef.current.canManage) {
            return;
        }

        const current = boardRef.current;
        const strokes = current.strokes.filter(
            (stroke) => stroke.surface !== current.surface || stroke.page !== current.page,
        );

        redoStack.current = [];
        commit({ ...current, strokes });
        optionsRef.current.send({ type: 'clear', surface: current.surface, page: current.page });
        persistInk({ action: 'clear', surface: current.surface, page: current.page });
    }, [commit, persistInk]);

    const flipPage = useCallback(
        (page: number) => {
            if (!optionsRef.current.canManage) {
                return;
            }

            const current = boardRef.current;
            const next = Math.max(1, Math.min(current.pages, page));

            if (next === current.page) {
                return;
            }

            pageMemory.current[current.surface] = next;

            const nextState: BoardState = {
                ...current,
                page: next,
                pdfPage: current.surface === 'pdf' ? next : current.pdfPage,
            };

            commit(nextState);
            optionsRef.current.send({ type: 'page', page: next });
            sync.save({ page: next }, { immediate: true });
        },
        [commit, sync],
    );

    const changeSurface = useCallback(
        (surface: BoardSurface) => {
            if (!optionsRef.current.canManage) {
                return;
            }

            const current = boardRef.current;

            if (surface === current.surface) {
                return;
            }

            const pages = pagesForSurface(surface, current.document?.pages ?? 1);

            pageMemory.current[current.surface] = current.page;

            const page =
                surface === 'pdf'
                    ? Math.max(1, Math.min(pages, pageMemory.current.pdf))
                    : 1;

            pageMemory.current[surface] = page;

            const next: BoardState = {
                ...current,
                surface,
                title: SURFACE_LABEL[surface],
                pages,
                page,
                pdfPage: surface === 'pdf' ? page : pageMemory.current.pdf,
            };

            // Keep the current zoom, tool, color, and strokes.
            commit(next);
            broadcastState(next);
            sync.save({ surface, page }, { immediate: true });
        },
        [broadcastState, commit, sync],
    );

    /**
     * Sets the page count for the PDF document after it is opened.
     *
     * @param pages - The page count reported for the document.
     */
    const setPageCount = useCallback(
        (pages: number) => {
            const current = boardRef.current;

            if (current.surface !== 'pdf' || pages < 1 || current.pages === pages) {
                return;
            }

            const document = current.document === null ? null : { ...current.document, pages };
            const next: BoardState = {
                ...current,
                pages,
                document,
                documents: current.documents.map((item) =>
                    item.id === document?.id ? { ...item, pages } : item,
                ),
            };

            commit(next);

            if (optionsRef.current.canManage) {
                broadcastState(next);
                sync.save({ pages }, { immediate: true });
            }
        },
        [broadcastState, commit, sync],
    );

    const setZoomLevel = useCallback((next: number) => {
        const clamped = Math.max(ZOOM.min, Math.min(ZOOM.max, next));

        setZoom(clamped);
        optionsRef.current.send({ type: 'zoom', zoom: clamped }, 'lossy');
    }, []);

    // Remove expired laser strokes in this browser only. Laser strokes are
    // not sent as drawing changes when they expire.
    useEffect(() => {
        const lasers = board.strokes.filter((stroke) => stroke.tool === 'laser');

        if (lasers.length === 0) {
            return;
        }

        const due = Math.min(...lasers.map((stroke) => (stroke.at ?? 0) + LASER_TTL_MS));
        const timer = window.setTimeout(
            () => {
                const current = boardRef.current;
                const stamp = Date.now();
                const strokes = current.strokes.filter(
                    (stroke) => stroke.tool !== 'laser' || stamp - (stroke.at ?? 0) < LASER_TTL_MS,
                );

                if (strokes.length !== current.strokes.length) {
                    commit({ ...current, strokes });
                }
            },
            Math.max(80, due - Date.now() + 80),
        );

        return () => window.clearTimeout(timer);
    }, [board.strokes, commit]);

    // Document actions.

    const adoptServerState = useCallback(
        (next: BoardState) => {
            pageMemory.current = {
                canvas: next.surface === 'canvas' ? next.page : 1,
                pdf: next.pdfPage ?? next.page,
            };
            redoStack.current = [];
            commit(next);
            broadcastState(next);
        },
        [broadcastState, commit],
    );

    const uploadPdf = useCallback(
        async (file: File): Promise<void> => {
            if (!optionsRef.current.canManage) {
                return;
            }

            setUploading(true);

            try {
                const form = new FormData();
                form.append('document', file);

                adoptServerState(await postForm<BoardState>(optionsRef.current.uploadUrl, form));
                optionsRef.current.onUploaded?.(file.name);
            } catch (error) {
                optionsRef.current.onNotice(
                    error instanceof ApiError
                        ? error.message
                        : 'That file could not be uploaded. Only PDF files up to 25 MB are allowed.',
                );
            } finally {
                setUploading(false);
            }
        },
        [adoptServerState],
    );

    const presentPdf = useCallback(
        async (document: BoardDocumentSummary): Promise<void> => {
            if (!optionsRef.current.canManage) {
                return;
            }

            setUploading(true);

            try {
                adoptServerState(await postJson<BoardState>(routes.boardDocumentPresent(document.classroom_id, document.id)));
                optionsRef.current.onUploaded?.(document.name);
            } catch (error) {
                optionsRef.current.onNotice(
                    error instanceof ApiError ? error.message : 'That stored PDF could not be opened.',
                );
            } finally {
                setUploading(false);
            }
        },
        [adoptServerState],
    );

    // Actions for board messages received from other participants.

    const applyRemote = useCallback(
        (message: BoardMessage, sender: FrameSender) => {
            const current = boardRef.current;

            // Any participant can request the current board state. Only the
            // host replies, with the board state from the host browser.
            if (message.type === 'ask') {
                if (optionsRef.current.canManage) {
                    broadcastState(current, sender.identity ?? undefined);
                }

                return;
            }

            if (sender.role !== 'host' && !mayActAsParticipant(message, current, sender)) {
                return;
            }

            switch (message.type) {
                case 'state':
                    // Accept the host board state as the current board state.
                    for (const stroke of message.board.strokes) {
                        ledger.current.attribute(stroke.id, stroke.by ?? null);
                    }

                    pageMemory.current.canvas =
                        message.board.surface === 'canvas' ? message.board.page : 1;
                    pageMemory.current.pdf = message.board.pdfPage ?? message.board.page;
                    redoStack.current = [];
                    commit(message.board);
                    return;

                case 'stroke': {
                    if (current.strokes.some((stroke) => stroke.id === message.stroke.id)) {
                        return;
                    }

                    const incoming: BoardStroke = {
                        ...message.stroke,
                        by: sender.identity ?? message.stroke.by ?? undefined,
                    };

                    ledger.current.attribute(incoming.id, incoming.by ?? null);
                    commit({ ...current, strokes: sortStrokes([...current.strokes, incoming]) });
                    return;
                }

                case 'fill': {
                    const target = current.strokes.find((stroke) => stroke.id === message.id);

                    if (
                        target === undefined ||
                        !CLOSED_SHAPE_TOOLS.includes(target.tool) ||
                        (target.fill !== undefined && target.fill !== '')
                    ) {
                        return;
                    }

                    commit({
                        ...current,
                        strokes: current.strokes.map((stroke) =>
                            stroke.id === message.id ? { ...stroke, fill: message.fill } : stroke,
                        ),
                    });
                    return;
                }

                case 'undo': {
                    // Allow undo for the stroke owner. Allow the host to undo
                    // any stroke.
                    const owner = ledger.current.ownerOf(message.id);

                    if (sender.role !== 'host' && (owner === null || owner !== sender.identity)) {
                        return;
                    }

                    ledger.current.forget(message.id);
                    commit({ ...current, strokes: current.strokes.filter((stroke) => stroke.id !== message.id) });
                    return;
                }

                case 'page':
                    pageMemory.current[current.surface] = message.page;
                    commit({
                        ...current,
                        page: message.page,
                        pdfPage: current.surface === 'pdf' ? message.page : current.pdfPage,
                    });
                    return;

                case 'clear':
                    commit({
                        ...current,
                        strokes: current.strokes.filter(
                            (stroke) => stroke.surface !== message.surface || stroke.page !== message.page,
                        ),
                    });
                    return;

                default:
                    // Ignore zoom messages. Zoom is local to each participant.
                    return;
            }
        },
        [broadcastState, commit],
    );

    /**
     * Applies a new list of participants who may draw and sends the updated
     * board state to the room.
     *
     * @param ids - Identifiers of participants who may draw.
     */
    const shareDrawers = useCallback(
        (ids: number[]) => {
            const current = boardRef.current;
            const next: BoardState = {
                ...current,
                allowedDrawerIds: [...new Set(ids)].sort((left, right) => left - right),
            };

            commit(next);
            broadcastState(next);
        },
        [broadcastState, commit],
    );

    /**
     * Applies a board state received from the server.
     *
     * The server state does not include strokes drawn in the current room.
     * Local strokes are kept for the same session. A different session
     * replaces the local strokes with the strokes in the received state.
     *
     * @param next - The board state received from the server.
     */
    const adopt = useCallback(
        (next: BoardState) => {
            const current = boardRef.current;

            if (next.session !== current.session) {
                ledger.current.reset();

                for (const stroke of next.strokes) {
                    ledger.current.attribute(stroke.id, stroke.by ?? null);
                }

                redoStack.current = [];
                sync.drop();
                pageMemory.current = {
                    canvas: 1,
                    pdf: next.pdfPage ?? pageMemory.current.pdf,
                };
                // Documents belong to the board, not the session. A light
                // state for the new session carries no list; keep the
                // list already loaded.
                commit({
                    ...next,
                    documents: next.documents.length > 0 ? next.documents : current.documents,
                });

                return;
            }

            pageMemory.current[next.surface] = next.page;
            pageMemory.current.pdf = next.pdfPage ?? pageMemory.current.pdf;
            // Heartbeats and settings saves send light states without the
            // document list. Keep the list already loaded instead of
            // replacing it with an empty one.
            commit({
                ...next,
                documents: next.documents.length > 0 ? next.documents : current.documents,
                strokes: current.strokes,
            });
        },
        [commit, sync],
    );

    adoptRef.current = adopt;

    const reset = useCallback(() => {
        ledger.current.reset();
        redoStack.current = [];
        sync.drop();
        commit({ ...boardRef.current, strokes: [], session: null });
    }, [commit, sync]);

    return {
        board,
        canDraw,
        canUndo: ledger.current.hasAnythingOn(board.strokes),
        canRedo: redoStack.current.length > 0,
        uploading,
        tool,
        color,
        fillColor,
        width,
        eraserWidth,
        zoom,
        setTool,
        setColor,
        setFillColor,
        setWidth,
        setEraserWidth,
        setZoom: setZoomLevel,
        addStroke,
        fillStroke,
        undo,
        redo,
        clearPage,
        flipPage,
        changeSurface,
        setPageCount,
        uploadPdf,
        presentPdf,
        applyRemote,
        shareDrawers,
        adopt,
        reset,
        newStrokeId: nextStrokeId,
    };
}

/**
 * Returns whether a participant message can be applied.
 *
 * Only stroke and undo messages from a participant are accepted, and only
 * when that participant is currently allowed to draw.
 *
 * @param message - The board message to check.
 * @param board - The current board state.
 * @param sender - The participant that sent the message.
 * @returns True when the message is a stroke or undo message from a
 *   participant who may draw.
 */
function mayActAsParticipant(message: BoardMessage, board: BoardState, sender: FrameSender): boolean {
    if (message.type !== 'stroke' && message.type !== 'fill' && message.type !== 'undo') {
        return false;
    }

    const senderId = userIdFromIdentity(sender.identity);

    return senderId !== null && board.allowedDrawerIds.includes(senderId);
}
