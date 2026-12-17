import { useEffect, useRef, useState } from 'react';
import CursorLayer from '@/components/board/CursorLayer';
import { canvasPixelRatio, drawPaper, drawStroke, fillTargetAt, ratioForSurface } from '@/components/board/ink';
import { usePdfPage } from '@/components/board/usePdfPage';
import { LASER_COLOR, LASER_TTL_MS, SHAPE_TOOLS, isClosedShapeTool } from '@/lib/board';
import { cn } from '@/lib/utils';
import { PRESENCE_STALE_MS, type PresenceFrame } from '@/realtime';
import type { BoardStroke, BoardSurface, BoardTool } from '@/types';

interface BoardStageProps {
    surface: BoardSurface;
    documentUrl: string | null;
    page: number;
    strokes: BoardStroke[];
    canDraw: boolean;
    tool: BoardTool;
    color: string;
    fillColor?: string;
    width: number;
    eraserWidth: number;
    zoom: number;
    presence: PresenceFrame[];
    now: number;
    immersive?: boolean;
    newStrokeId: () => number;
    onStroke: (stroke: BoardStroke) => void;
    onFill: (stroke: BoardStroke, fill: string) => void;
    onPageCount: (pages: number) => void;
    onCursor: (point: [number, number] | null) => void;
}

/**
 * A text draft that has not been committed to the board yet.
 *
 * @property x - Horizontal position of the text, from 0 to 1 across the sheet.
 * @property y - Vertical position of the text, from 0 to 1 down the sheet.
 * @property value - The text typed so far.
 */
interface TextDraft {
    x: number;
    y: number;
    value: string;
}

const CURSOR_INTERVAL_MS = 40;

/**
 * The shared board canvas.
 *
 * Two canvases are stacked. The lower canvas paints the page background or
 * the PDF page. The upper canvas paints the strokes and receives pointer
 * events. Because pointer events are handled only on the ink canvas, the
 * eraser tool can erase ink without repainting the page canvas.
 *
 * @param props - Board state, the current tool, and callbacks.
 * @param props.surface - The current surface, either the blank canvas or a PDF document.
 * @param props.documentUrl - The URL of the PDF document, or null when no document is open.
 * @param props.page - The current page number.
 * @param props.strokes - The strokes on the board, for all surfaces and pages.
 * @param props.canDraw - Whether the current user can draw on the board.
 * @param props.tool - The current drawing tool.
 * @param props.color - The current ink color.
 * @param props.fillColor - Fill color for closed shapes ('' for no fill).
 * @param props.width - The current stroke width, as a fraction of the sheet width.
 * @param props.eraserWidth - The current eraser width, as a fraction of the sheet width.
 * @param props.zoom - The current zoom level. A value of 1 shows the sheet at fit size.
 * @param props.presence - Presence frames from other participants, used for cursors and the spotlight.
 * @param props.now - The current time, used to check whether presence frames are stale.
 * @param props.immersive - When true, the board is in fullscreen view and uses reduced padding so the sheet fills the screen.
 * @param props.newStrokeId - Returns a new unique identifier for a stroke.
 * @param props.onStroke - Called with a completed stroke.
 * @param props.onFill - Called when the paint bucket pours a colour into an empty shape.
 * @param props.onPageCount - Called with the total number of pages when a PDF document loads.
 * @param props.onCursor - Called with the local cursor position, or null when the cursor leaves the board.
 * @returns The board stage element.
 */
export default function BoardStage({
    surface,
    documentUrl,
    page,
    strokes,
    canDraw,
    tool,
    color,
    fillColor = '',
    width,
    eraserWidth,
    zoom,
    presence,
    now,
    immersive = false,
    newStrokeId,
    onStroke,
    onFill,
    onPageCount,
    onCursor,
}: BoardStageProps) {
    const wrapRef = useRef<HTMLDivElement | null>(null);
    const paperRef = useRef<HTMLCanvasElement | null>(null);
    const inkRef = useRef<HTMLCanvasElement | null>(null);
    const cursorRef = useRef<HTMLDivElement | null>(null);
    const spotlightRef = useRef<HTMLDivElement | null>(null);
    const draftRef = useRef<BoardStroke | null>(null);
    const lastCursor = useRef(0);

    const [box, setBox] = useState({ width: 0, height: 0, scrollY: false });
    const [version, setVersion] = useState(0);
    const [textDraft, setTextDraft] = useState<TextDraft | null>(null);
    const [flipping, setFlipping] = useState(false);

    const isPdf = surface === 'pdf' && documentUrl !== null;
    const pdf = usePdfPage(isPdf ? documentUrl : null, onPageCount);
    const ratio = isPdf ? pdf.ratio ?? ratioForSurface('pdf') : ratioForSurface(surface);
    const zoomed = zoom > 1.001;
    const spotlightRadius = Math.max(110, Math.min(240, box.width * 0.2));

    // The spotlight follows the pointer of the participant who selected the spotlight tool.
    const remoteSpotlight =
        presence.find(
            (frame) =>
                frame.tool === 'spotlight' &&
                frame.surface === surface &&
                frame.page === page &&
                frame.cursor !== null &&
                !frame.hidden &&
                now - frame.ts < PRESENCE_STALE_MS,
        ) ?? null;

    // Laser strokes fade over time. Repaint the ink canvas while a laser stroke is still visible.
    useEffect(() => {
        const fresh = strokes.some(
            (stroke) =>
                stroke.tool === 'laser' &&
                stroke.surface === surface &&
                stroke.page === page &&
                Date.now() - (stroke.at ?? 0) < LASER_TTL_MS,
        );

        if (!fresh) {
            return;
        }

        const timer = window.setInterval(() => setVersion((current) => current + 1), 120);

        return () => window.clearInterval(timer);
    }, [strokes, surface, page]);

    // Hide the local spotlight when the tool, surface, or page changes.
    useEffect(() => {
        if (spotlightRef.current !== null) {
            spotlightRef.current.style.opacity = '0';
        }
    }, [tool, surface, page]);

    // Size the sheet to fit the stage without changing its aspect ratio.
    useEffect(() => {
        const node = wrapRef.current;

        if (node === null) {
            return;
        }

        const observer = new ResizeObserver((entries) => {
            const entry = entries[0];

            if (entry === undefined) {
                return;
            }

            // Use a smaller margin on narrow screens and in fullscreen view so
            // that the sheet fills the available space.
            const narrow = entry.contentRect.width < 640;
            const pad = immersive ? 4 : narrow ? 6 : 14;
            const availableWidth = Math.max(160, entry.contentRect.width - pad * 2);
            const availableHeight = Math.max(200, entry.contentRect.height - pad * 2);

            let fitWidth = availableWidth;
            let fitHeight = fitWidth / ratio;
            let scrollY = false;

            if (fitHeight > availableHeight) {
                // A portrait PDF page on a phone: filling the width and
                // scrolling vertically keeps the text readable, instead of
                // shrinking the page to a thumbnail. Only while the overflow
                // stays moderate; extreme cases keep the fit-inside shrink.
                if (isPdf && narrow && fitHeight <= availableHeight * 1.45) {
                    scrollY = true;
                } else {
                    fitHeight = availableHeight;
                    fitWidth = fitHeight * ratio;
                }
            }

            setBox({ width: Math.round(fitWidth * zoom), height: Math.round(fitHeight * zoom), scrollY });
        });

        observer.observe(node);

        return () => observer.disconnect();
    }, [ratio, zoom, immersive, isPdf]);

    // Clear the text draft and show a short transition when the page or surface changes.
    useEffect(() => {
        setTextDraft(null);
        setFlipping(true);
        const timer = window.setTimeout(() => setFlipping(false), 280);

        return () => window.clearTimeout(timer);
    }, [page, surface]);

    // Paint the page canvas below the ink canvas.
    useEffect(() => {
        const canvas = paperRef.current;

        if (canvas === null || box.width === 0) {
            return;
        }

        if (isPdf) {
            if (!pdf.loading) {
                pdf.paint(canvas, page, box.width);
            }

            return;
        }

        const context = canvas.getContext('2d');

        if (context === null) {
            return;
        }

        const pixelRatio = canvasPixelRatio();
        canvas.width = Math.round(box.width * pixelRatio);
        canvas.height = Math.round(box.height * pixelRatio);
        drawPaper(context, canvas.width, canvas.height, pixelRatio);
    }, [box.width, box.height, isPdf, page, pdf.loading, pdf.paint, surface]);

    // Repaint the ink canvas on top of the page canvas.
    useEffect(() => {
        const canvas = inkRef.current;

        if (canvas === null || box.width === 0) {
            return;
        }

        const context = canvas.getContext('2d');

        if (context === null) {
            return;
        }

        const pixelRatio = canvasPixelRatio();
        const pixelWidth = Math.round(box.width * pixelRatio);
        const pixelHeight = Math.round(box.height * pixelRatio);

        // Setting the canvas width or height clears the bitmap. Set them only when the size changed.
        if (canvas.width !== pixelWidth || canvas.height !== pixelHeight) {
            canvas.width = pixelWidth;
            canvas.height = pixelHeight;
        }

        context.clearRect(0, 0, canvas.width, canvas.height);

        for (const stroke of strokes) {
            if (stroke.surface === surface && stroke.page === page) {
                drawStroke(context, stroke, canvas.width, canvas.height);
            }
        }

        if (draftRef.current !== null) {
            drawStroke(context, draftRef.current, canvas.width, canvas.height);
        }
    }, [box.width, box.height, page, surface, strokes, version]);

    function pointFromClient(clientX: number, clientY: number): [number, number] | null {
        const canvas = inkRef.current;

        if (canvas === null) {
            return null;
        }

        const rect = canvas.getBoundingClientRect();

        if (rect.width === 0 || rect.height === 0) {
            return null;
        }

        const x = (clientX - rect.left) / rect.width;
        const y = (clientY - rect.top) / rect.height;

        return [Math.min(1, Math.max(0, x)), Math.min(1, Math.max(0, y))];
    }

    function pointFor(event: React.PointerEvent<HTMLCanvasElement>): [number, number] | null {
        return pointFromClient(event.clientX, event.clientY);
    }

    function updateLocalCursor(point: [number, number] | null): void {
        const node = cursorRef.current;

        if (node !== null) {
            if (point === null || !canDraw || !['pen', 'marker', 'eraser'].includes(tool)) {
                node.style.opacity = '0';
            } else {
                const brushWidth = tool === 'eraser' ? eraserWidth : width;
                const size = Math.max(tool === 'eraser' ? 18 : 8, brushWidth * box.width);

                node.style.left = `${point[0] * 100}%`;
                node.style.top = `${point[1] * 100}%`;
                node.style.width = `${size}px`;
                node.style.height = `${size}px`;
                node.style.opacity = '1';
            }
        }

        const spotlight = spotlightRef.current;

        if (spotlight !== null) {
            if (point === null || !canDraw || tool !== 'spotlight') {
                spotlight.style.opacity = '0';
            } else {
                spotlight.style.background = spotlightGradient(point, spotlightRadius);
                spotlight.style.opacity = '1';
            }
        }
    }

    function sendCursor(point: [number, number] | null): void {
        const stamp = Date.now();

        if (point !== null && stamp - lastCursor.current < CURSOR_INTERVAL_MS) {
            return;
        }

        lastCursor.current = stamp;
        onCursor(point);
    }

    function commitText(): void {
        const draft = textDraft;
        const value = draft?.value.trim() ?? '';

        setTextDraft(null);

        if (draft === null || value === '' || !canDraw) {
            return;
        }

        onStroke({
            id: newStrokeId(),
            tool: 'text',
            color,
            width,
            surface,
            page,
            points: [[draft.x, draft.y]],
            text: value,
        });
        setVersion((current) => current + 1);
    }

    function startStroke(event: React.PointerEvent<HTMLCanvasElement>): void {
        if (!canDraw || (event.pointerType === 'mouse' && event.button !== 0)) {
            return;
        }

        const point = pointFor(event);

        if (point === null) {
            return;
        }

        event.preventDefault();
        updateLocalCursor(point);
        sendCursor(point);

        // The spotlight tool does not create a stroke.
        if (tool === 'spotlight') {
            return;
        }

        // The text tool creates a text draft at the pointer position. It does not create a stroke.
        if (tool === 'text') {
            if (textDraft !== null) {
                commitText();
            }

            setTextDraft({ x: point[0], y: point[1], value: '' });

            return;
        }

        // The paint bucket pours the selected fill colour into the empty
        // closed shape under the pointer. It does not create a stroke.
        if (tool === 'fill') {
            const target = fillTargetAt(strokes, surface, page, point);

            if (target !== null) {
                onFill(target, fillColor);
            }

            return;
        }

        event.currentTarget.setPointerCapture(event.pointerId);
        const strokeWidth = tool === 'eraser' ? eraserWidth : width;

        draftRef.current = {
            id: newStrokeId(),
            tool,
            color: tool === 'laser' ? LASER_COLOR : color,
            fill: isClosedShapeTool(tool) && fillColor !== '' ? fillColor : undefined,
            width: strokeWidth,
            surface,
            page,
            points: [point],
            at: Date.now(),
        };
        setVersion((current) => current + 1);
    }

    function extendStroke(event: React.PointerEvent<HTMLCanvasElement>): void {
        const point = pointFor(event);

        if (point === null) {
            return;
        }

        updateLocalCursor(point);

        const draft = draftRef.current;

        if (draft === null || !canDraw) {
            if (canDraw) {
                sendCursor(point);
            }

            return;
        }

        const native = event.nativeEvent;
        const coalesced = typeof native.getCoalescedEvents === 'function' ? native.getCoalescedEvents() : [];
        const samples = coalesced.length > 0 ? coalesced : [native];
        const freehand =
            draft.tool === 'pen' || draft.tool === 'marker' || draft.tool === 'eraser' || draft.tool === 'laser';
        let lastPoint = point;
        let changed = false;

        if (draft.tool === 'laser') {
            draft.at = Date.now();
        }

        for (const sample of samples) {
            const next = pointFromClient(sample.clientX, sample.clientY);

            if (next === null) {
                continue;
            }

            lastPoint = next;

            if (freehand) {
                const last = draft.points[draft.points.length - 1];

                if (last !== undefined && Math.hypot(last[0] - next[0], last[1] - next[1]) < 0.0015) {
                    continue;
                }

                draft.points.push(next);
                changed = true;
            } else {
                // For shape tools, store only the start point and the current endpoint.
                draft.points[1] = next;
                changed = true;
            }
        }

        sendCursor(lastPoint);

        if (changed) {
            setVersion((current) => current + 1);
        }
    }

    function endStroke(event: React.PointerEvent<HTMLCanvasElement>): void {
        const draft = draftRef.current;
        draftRef.current = null;

        if (draft === null) {
            return;
        }

        if (event.currentTarget.hasPointerCapture(event.pointerId)) {
            event.currentTarget.releasePointerCapture(event.pointerId);
        }

        // If a shape has two nearly identical endpoints, remove the second point so the shape is drawn as a dot.
        if (
            SHAPE_TOOLS.includes(draft.tool) &&
            draft.points.length === 2 &&
            Math.hypot(draft.points[0][0] - draft.points[1][0], draft.points[0][1] - draft.points[1][1]) < 0.001
        ) {
            draft.points.pop();
        }

        if (draft.tool === 'laser') {
            draft.at = Date.now();
        }

        onStroke(draft);
        sendCursor(null);

        if (event.pointerType === 'touch') {
            updateLocalCursor(null);
        }

        setVersion((current) => current + 1);
    }

    // Use the same text size formula as the canvas drawing code. This keeps the draft box the same size as the committed text.
    const textPx = Math.max(12, Math.min(160, width * box.width * 6));
    const showBrushCursor = canDraw && ['pen', 'marker', 'eraser'].includes(tool);

    // In the fit-width phone mode (and for viewers who cannot draw) touch
    // pans the sheet instead of drawing; draw tools keep the canvas locked.
    const canPanByTouch = box.scrollY && (!canDraw || tool === 'laser' || tool === 'spotlight');
    const canvasTouch = !canPanByTouch
        ? 'touch-none'
        : zoomed
          ? '[touch-action:pan-x_pan-y]'
          : 'touch-pan-y';

    return (
        <div className="absolute inset-0">
            <div
                ref={wrapRef}
                className={cn(
                    // The stage box has an explicit pixel size, so the sheet is sized from measured pixels.
                    // Overflowing sheets anchor to the start corner so every edge stays reachable by scroll.
                    'absolute inset-0 flex',
                    zoomed
                        ? 'items-start justify-start overflow-auto overscroll-contain'
                        : box.scrollY
                          ? 'items-start justify-center overflow-x-hidden overflow-y-auto overscroll-contain'
                          : 'items-center justify-center overflow-hidden',
                )}
            >
            <div
                className={cn('board-paper board-surface relative', flipping && 'page-flip')}
                style={{
                    width: box.width > 0 ? box.width : undefined,
                    height: box.height > 0 ? box.height : undefined,
                    cursor: canDraw
                        ? tool === 'text'
                            ? 'text'
                            : showBrushCursor
                              ? 'none'
                              : 'crosshair'
                        : 'default',
                }}
            >
                <canvas ref={paperRef} className="absolute inset-0 h-full w-full" aria-hidden="true" />
                <canvas
                    ref={inkRef}
                    className={cn('absolute inset-0 h-full w-full', canvasTouch)}
                    onPointerDown={startStroke}
                    onPointerMove={extendStroke}
                    onPointerUp={endStroke}
                    onPointerCancel={endStroke}
                    onPointerLeave={(event) => {
                        updateLocalCursor(null);
                        sendCursor(null);

                        if (event.buttons === 0) {
                            endStroke(event);
                        }
                    }}
                    onPointerEnter={(event) => {
                        const point = pointFor(event);

                        if (point !== null) {
                            updateLocalCursor(point);
                            sendCursor(point);
                        }
                    }}
                    role="img"
                    aria-label="Shared class board. Draw with the pointer, or watch what the instructor and students draw."
                />
                {showBrushCursor ? (
                    <div
                        ref={cursorRef}
                        data-board-cursor="true"
                        aria-hidden="true"
                        className={cn(
                            'pointer-events-none absolute z-10 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 opacity-0 shadow-[0_1px_4px_rgba(25,28,32,0.25)]',
                            tool === 'eraser'
                                ? 'border-ink/45 bg-ink/10'
                                : 'border-ink/50 bg-white/25',
                        )}
                    />
                ) : null}
                <div
                    ref={spotlightRef}
                    aria-hidden="true"
                    className="pointer-events-none absolute inset-0 z-[5] opacity-0 transition-opacity duration-150"
                />
                {remoteSpotlight?.cursor != null ? (
                    <div
                        aria-hidden="true"
                        className="pointer-events-none absolute inset-0 z-[5]"
                        style={{ background: spotlightGradient(remoteSpotlight.cursor, spotlightRadius) }}
                    />
                ) : null}
                <CursorLayer frames={presence} now={now} page={page} surface={surface} />

                {textDraft !== null && canDraw ? (
                    <textarea
                        autoFocus
                        value={textDraft.value}
                        onChange={(event) => setTextDraft({ ...textDraft, value: event.target.value })}
                        onBlur={() => commitText()}
                        onKeyDown={(event) => {
                            if (event.key === 'Enter' && !event.shiftKey) {
                                event.preventDefault();
                                commitText();
                            }

                            if (event.key === 'Escape') {
                                event.currentTarget.blur();
                            }

                            event.stopPropagation();
                        }}
                        placeholder="Type here…"
                        rows={Math.max(1, textDraft.value.split('\n').length)}
                        aria-label="Text on the board. Press Enter to place it."
                        // No box: the text is edited directly on the board,
                        // in the same size, weight and colour it will have
                        // once placed, so typing feels like writing on it.
                        className="absolute z-10 min-w-[1ch] overflow-hidden bg-transparent p-0 leading-[1.2] outline-none placeholder:text-ink/35"
                        style={{
                            left: `${textDraft.x * 100}%`,
                            top: `${textDraft.y * 100}%`,
                            fontSize: textPx,
                            fontWeight: 600,
                            fontFamily: "'Hanken Grotesk Variable', ui-sans-serif, system-ui, sans-serif",
                            color,
                            caretColor: color,
                            width: `${Math.max(2, ...textDraft.value.split('\n').map((line) => line.length + 1))}ch`,
                            transform: textDraft.y > 0.82 ? 'translateY(-110%)' : undefined,
                        }}
                    />
                ) : null}

                {pdf.loading ? (
                    <div className="absolute inset-0 flex items-center justify-center bg-white/80">
                        <p className="text-sm font-medium text-ink-muted">The PDF page is being rendered.</p>
                    </div>
                ) : null}

                {pdf.error !== null ? (
                    <div className="absolute inset-0 flex items-center justify-center bg-white/90 p-6 text-center">
                        <p className="max-w-sm text-sm text-danger">{pdf.error}</p>
                    </div>
                ) : null}

            </div>
            </div>

            {/* Stage HUD: pinned to the stage corners in the non-scrolling
                outer layer, clear of the sheet content, and still visible
                while a zoomed or fit-width sheet is scrolled. */}
            <div className="pointer-events-none absolute bottom-2 left-2 z-20 rounded-full bg-ink/70 px-2 py-0.5 text-[11px] font-medium text-white">
                Page {page}
            </div>

            {canDraw ? null : (
                <div className="pointer-events-none absolute top-2 right-2 z-20 rounded-full bg-ink/70 px-2.5 py-1 text-[11px] font-medium text-white">
                    View only
                </div>
            )}
        </div>
    );
}

/**
 * Returns a gradient that darkens the board except for a circle around a point.
 *
 * @param point - The center of the clear circle, as fractions of the sheet width and height.
 * @param radius - The radius of the clear circle, in pixels.
 * @returns A CSS radial gradient string.
 */
function spotlightGradient(point: [number, number], radius: number): string {
    const x = point[0] * 100;
    const y = point[1] * 100;
    const edge = radius + Math.max(70, radius * 0.45);

    return `radial-gradient(circle at ${x}% ${y}%, rgba(4,7,12,0) 0px, rgba(4,7,12,0) ${radius}px, rgba(4,7,12,0.64) ${edge}px)`;
}
