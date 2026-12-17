import { Eye } from '@phosphor-icons/react';
import { useEffect, useRef } from 'react';
import type { ReactNode } from 'react';
import BoardStage from '@/components/board/BoardStage';
import BoardToolbar from '@/components/board/BoardToolbar';
import CallStage from '@/components/call/CallStage';
import { useFullscreen } from '@/hooks/useFullscreen';
import type { BoardApi } from '@/hooks/useBoard';
import { routes } from '@/lib/routes';
import { cn } from '@/lib/utils';
import type { CallParticipant, PresenceFrame } from '@/realtime';

interface BoardWorkspaceProps {
    board: BoardApi;
    presence: PresenceFrame[];
    now: number;
    canManage: boolean;
    live: boolean;
    participants: CallParticipant[];
    hands: Set<string>;
    onCursor: (point: [number, number] | null) => void;
    onNewRoom: () => void;
    onFullscreenChange?: (active: boolean) => void;
    fullscreenControls?: ReactNode;
    fullscreenPanel?: ReactNode;
    showFullscreenControls?: boolean;
    onShowFullscreenControls?: () => void;
    /** Whether a side panel (comments, people, polls…) is open beside the board. */
    sidePanelOpen?: boolean;
}

/**
 * The board and its toolbar, with the call participants shown beside it.
 *
 * The board stage is sized by the available space. In fullscreen view the
 * board uses the full display. Fullscreen uses the browser fullscreen API
 * where supported and a fixed overlay where it is not supported, such as on
 * iOS.
 *
 * @param props - Board state, participants, and callbacks.
 * @param props.board - The board state and actions from the board hook.
 * @param props.presence - Presence frames from participants, shown as cursors on the board.
 * @param props.now - The current time, used to check whether presence frames are stale.
 * @param props.canManage - Whether the current user can manage the board.
 * @param props.live - Whether a room is open. Drawing is allowed only when a room is open.
 * @param props.participants - The participants in the call.
 * @param props.hands - The identities of participants who have a raised hand.
 * @param props.onCursor - Called with the local cursor position on the board, or null when it leaves the board.
 * @param props.onNewRoom - Called to clear the board and start a new room.
 * @param props.onFullscreenChange - Called when fullscreen view starts or ends. The board handles the Escape key and the F key. Escape is left to the browser fullscreen handling.
 * @param props.fullscreenControls - The call controls shown inside the fullscreen board.
 * @param props.fullscreenPanel - The panel shown beside the board in fullscreen view.
 * @param props.showFullscreenControls - Whether the fullscreen controls are shown. Defaults to true.
 * @param props.onShowFullscreenControls - Called when the user asks to show the fullscreen controls again.
 * @param props.sidePanelOpen - Whether a side panel is open beside the board. Below xl the participant strip then hides so the board keeps the room; it returns at xl and whenever the panel closes.
 * @returns The board workspace element.
 */
export default function BoardWorkspace({
    board,
    presence,
    now,
    canManage,
    live,
    participants,
    hands,
    onCursor,
    onNewRoom,
    onFullscreenChange,
    fullscreenControls,
    fullscreenPanel,
    showFullscreenControls = true,
    onShowFullscreenControls,
    sidePanelOpen = false,
}: BoardWorkspaceProps) {
    const state = board.board;

    const shell = useRef<HTMLDivElement | null>(null);
    const fullscreen = useFullscreen(shell);
    const active = fullscreen.active;
    // Drawing is allowed only when the board permits it and a room is open.
    const canDraw = board.canDraw && live;

    useEffect(() => {
        onFullscreenChange?.(active);

        return () => {
            if (active) {
                onFullscreenChange?.(false);
            }
        };
    }, [active, onFullscreenChange]);

    // Handle keyboard shortcuts for fullscreen and for the eraser, laser, and spotlight tools.
    useEffect(() => {
        function onKey(event: KeyboardEvent): void {
            if (event.metaKey || event.ctrlKey || event.altKey) {
                return;
            }

            const target = event.target as HTMLElement | null;

            if (target !== null && ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName)) {
                return;
            }

            const key = event.key.toLowerCase();

            if (key === 'f') {
                event.preventDefault();
                fullscreen.toggle();

                return;
            }

            if (key === 'e' && canDraw) {
                event.preventDefault();
                board.setTool(board.tool === 'eraser' ? 'pen' : 'eraser');
            }

            if (key === 'l' && canDraw) {
                event.preventDefault();
                board.setTool(board.tool === 'laser' ? 'pen' : 'laser');
            }

            if (key === 's' && canDraw) {
                event.preventDefault();
                board.setTool(board.tool === 'spotlight' ? 'pen' : 'spotlight');
            }
        }

        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, [board.setTool, board.tool, canDraw, fullscreen.toggle]);

    return (
        <div
            ref={shell}
            className={cn(active ? 'board-shell-immersive' : 'flex min-h-0 flex-1 flex-col gap-2 px-2 pb-2 lg:flex-row lg:px-3')}
        >
            <div
                className={cn(
                    'flex min-h-0 min-w-0 flex-1 gap-2',
                    active && fullscreenPanel !== undefined ? 'flex-col sm:flex-row' : 'flex-col',
                )}
            >
                <div className="flex min-h-0 min-w-0 flex-1 flex-col gap-2">
                    {active && !showFullscreenControls ? null : (
                    <BoardToolbar
                        surface={state.surface}
                        page={state.page}
                        pages={state.pages}
                        canManage={canManage}
                        canDraw={canDraw}
                        canUndo={board.canUndo}
                        canRedo={board.canRedo}
                        hasDocument={state.document !== null}
                        documents={state.documents}
                        uploading={board.uploading}
                        tool={board.tool}
                        color={board.color}
                        fillColor={board.fillColor}
                        width={board.width}
                        eraserWidth={board.eraserWidth}
                        zoom={board.zoom}
                        fullscreen={active}
                        onSurface={board.changeSurface}
                        onPage={board.flipPage}
                        onUpload={(file) => void board.uploadPdf(file)}
                        onSelectDocument={(document) => void board.presentPdf(document)}
                        onClear={board.clearPage}
                        onTool={board.setTool}
                        onColor={board.setColor}
                        onFillColor={board.setFillColor}
                        onWidth={board.setWidth}
                        onEraserWidth={board.setEraserWidth}
                        onZoom={board.setZoom}
                        onUndo={board.undo}
                        onRedo={board.redo}
                        onToggleFullscreen={fullscreen.toggle}
                        onNewRoom={canManage ? onNewRoom : undefined}
                    />
                )}

                <div className="relative min-h-0 min-w-0 flex-1">
                    <BoardStage
                        surface={state.surface}
                        documentUrl={state.document === null ? null : routes.boardDocumentShow(state.document.classroom_id, state.document.id)}
                        page={state.page}
                        strokes={state.strokes}
                        canDraw={canDraw}
                        tool={board.tool}
                        color={board.color}
                        fillColor={board.fillColor}
                        width={board.width}
                        eraserWidth={board.eraserWidth}
                        zoom={board.zoom}
                        presence={presence}
                        now={now}
                        immersive={active}
                        newStrokeId={board.newStrokeId}
                        onStroke={board.addStroke}
                        onFill={(stroke, fill) => board.fillStroke(stroke.id, fill)}
                        onPageCount={board.setPageCount}
                        onCursor={onCursor}
                    />
                    </div>
                </div>

                {active && fullscreenPanel !== undefined ? (
                    <div className="flex max-h-[52%] min-h-0 w-full shrink-0 flex-col overflow-y-auto overscroll-contain sm:max-h-none sm:w-[340px] [&>aside]:min-h-0 [&>aside]:flex-1">
                        {fullscreenPanel}
                    </div>
                ) : null}
            </div>

            {active && fullscreenControls !== undefined ? (
                showFullscreenControls ? (
                    <div className="relative z-30 flex shrink-0 justify-center">{fullscreenControls}</div>
                ) : (
                    <button
                        type="button"
                        onClick={onShowFullscreenControls}
                        className="absolute right-[max(1rem,env(safe-area-inset-right))] bottom-[max(1rem,env(safe-area-inset-bottom))] z-30 inline-flex min-h-11 touch-manipulation items-center gap-2 rounded-full border border-stage-ink/15 bg-stage-raised/95 px-4 py-2 text-[12px] font-medium text-stage-ink/80 shadow-[0_16px_40px_rgba(0,0,0,0.5)] transition hover:bg-stage-raised hover:text-stage-ink"
                        aria-label="Show the call controls"
                        title="Show the call controls"
                    >
                        <Eye size={16} aria-hidden="true" />
                        <span className="hidden sm:inline">Show controls</span>
                    </button>
                )
            ) : null}

            {/* Hide the participant strip in fullscreen view so the board uses the full space.
                Below xl it also yields while a side panel is open; the board sheet
                repacks into the freed space instead of clipping the strip and panel. */}
            {active ? null : (
                <div className={sidePanelOpen ? 'hidden xl:contents' : 'contents'}>
                    <CallStage participants={participants} hands={hands} layout="strip" />
                </div>
            )}
        </div>
    );
}
