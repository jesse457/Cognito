import type { BoardStroke, BoardSurface } from '@/types';
import { LASER_TTL_MS } from '@/lib/board';

/**
 * Drawing functions for the board canvases.
 *
 * The blank canvas surface has a fixed 4:3 aspect ratio. The PDF surface uses
 * the aspect ratio of the open document, or the US Letter ratio when no
 * document is open. Stroke points are stored as fractions from 0 to 1, so a
 * stroke has the same proportions on every device.
 */

/**
 * The aspect ratio of the blank canvas surface.
 *
 * A 4:3 ratio fits narrow screens better than a wider ratio. All devices use
 * this ratio, so a drawing has the same proportions on every device.
 */
export const CANVAS_RATIO = 4 / 3;

/**
 * The aspect ratio of a US Letter page, 8.5 by 11.
 */
export const LETTER_RATIO = 8.5 / 11;

/**
 * Returns the pixel ratio to use for canvas rendering.
 *
 * @returns The device pixel ratio, capped at 2.
 */
export function canvasPixelRatio(): number {
    return Math.min(window.devicePixelRatio || 1, 2);
}

/**
 * Returns the aspect ratio for a board surface.
 *
 * @param surface - The board surface.
 * @returns The aspect ratio of the surface, as width divided by height.
 */
export function ratioForSurface(surface: BoardSurface): number {
    return surface === 'canvas' ? CANVAS_RATIO : LETTER_RATIO;
}

/**
 * Returns the pixel size for text drawn from a stroke.
 *
 * The size is based on the stroke width, so text scales with the board.
 *
 * @param stroke - The text stroke.
 * @param widthPx - The canvas width in pixels.
 * @returns The text size in pixels, between 12 and 160.
 */
export function strokeTextPx(stroke: BoardStroke, widthPx: number): number {
    return Math.max(12, Math.min(160, stroke.width * widthPx * 6));
}

/**
 * Sets the font on a canvas context and returns the font string.
 *
 * @param context - The canvas rendering context.
 * @param px - The font size in pixels.
 * @returns The font string that was set on the context.
 */
export function fontFor(context: CanvasRenderingContext2D, px: number): string {
    context.font = `600 ${px}px 'Hanken Grotesk Variable', ui-sans-serif, system-ui, -apple-system, 'Segoe UI', sans-serif`;

    return context.font;
}

/**
 * Returns whether an error is a PDF.js render cancellation error.
 *
 * PDF.js uses the RenderingCancelledException and AbortException error names
 * when a newer render replaces an older one.
 *
 * @param error - The error to check.
 * @returns True when the error is a render cancellation error.
 */
export function isRenderCancellation(error: unknown): boolean {
    return error instanceof Error && ['RenderingCancelledException', 'AbortException'].includes(error.name);
}

/**
 * Draws one stroke on a canvas.
 *
 * @param context - The canvas rendering context.
 * @param stroke - The stroke to draw.
 * @param width - The canvas width in pixels.
 * @param height - The canvas height in pixels.
 * @returns Nothing. The stroke is drawn on the context.
 */
export function drawStroke(
    context: CanvasRenderingContext2D,
    stroke: BoardStroke,
    width: number,
    height: number,
): void {
    const points = stroke.points;

    if (points.length === 0) {
        return;
    }

    if (stroke.tool === 'text') {
        drawText(context, stroke, width, height);

        return;
    }

    if (stroke.tool === 'laser') {
        drawLaser(context, stroke, width, height);

        return;
    }

    context.save();
    context.globalCompositeOperation = stroke.tool === 'eraser' ? 'destination-out' : 'source-over';
    context.globalAlpha = stroke.tool === 'marker' ? 0.32 : 1;
    context.strokeStyle = stroke.tool === 'eraser' ? '#000000' : stroke.color;
    context.fillStyle = context.strokeStyle;
    context.lineWidth = Math.max(1, stroke.width * width);
    context.lineCap = 'round';
    context.lineJoin = 'round';

    if (isShape(stroke.tool)) {
        drawShape(context, stroke, width, height);
        context.restore();

        return;
    }

    drawFreehand(context, points, width, height);
    context.restore();
}

/**
 * Draws the blank page background on a canvas.
 *
 * The background is a white page with a dot grid.
 *
 * @param context - The canvas rendering context.
 * @param width - The canvas width in pixels.
 * @param height - The canvas height in pixels.
 * @param scale - The pixel ratio to scale the dot grid by.
 * @returns Nothing. The page background is drawn on the context.
 */
export function drawPaper(
    context: CanvasRenderingContext2D,
    width: number,
    height: number,
    scale: number,
): void {
    context.save();
    context.fillStyle = '#ffffff';
    context.fillRect(0, 0, width, height);

    const gap = 26 * scale;
    context.fillStyle = '#e5eaf4';

    for (let x = gap; x < width; x += gap) {
        for (let y = gap; y < height; y += gap) {
            context.beginPath();
            context.arc(x, y, 1.1 * scale, 0, Math.PI * 2);
            context.fill();
        }
    }

    context.restore();
}

function isShape(tool: BoardStroke['tool']): boolean {
    return tool === 'rect' || tool === 'ellipse' || tool === 'line' || tool === 'arrow';
}

/**
 * Draws a laser stroke. Laser strokes fade out over time.
 *
 * @param context - The canvas rendering context.
 * @param stroke - The laser stroke to draw.
 * @param width - The canvas width in pixels.
 * @param height - The canvas height in pixels.
 * @returns Nothing. The laser stroke is drawn on the context.
 */
function drawLaser(
    context: CanvasRenderingContext2D,
    stroke: BoardStroke,
    width: number,
    height: number,
): void {
    const age = stroke.at === undefined ? Number.POSITIVE_INFINITY : Date.now() - stroke.at;

    if (age >= LASER_TTL_MS) {
        return;
    }

    context.save();
    context.globalCompositeOperation = 'source-over';
    context.globalAlpha = Math.max(0.12, 1 - age / LASER_TTL_MS);
    context.strokeStyle = stroke.color;
    context.fillStyle = stroke.color;
    context.lineWidth = Math.max(2, stroke.width * width);
    context.lineCap = 'round';
    context.lineJoin = 'round';
    context.shadowColor = stroke.color;
    context.shadowBlur = Math.max(10, stroke.width * width * 2.5);
    drawFreehand(context, stroke.points, width, height);
    context.restore();
}

function drawText(
    context: CanvasRenderingContext2D,
    stroke: BoardStroke,
    width: number,
    height: number,
): void {
    const px = strokeTextPx(stroke, width);
    const [ax, ay] = stroke.points[0];

    context.save();
    context.fillStyle = stroke.color;
    fontFor(context, px);
    context.textBaseline = 'top';
    context.textAlign = 'left';

    const lines = (stroke.text ?? '').split('\n');

    for (let index = 0; index < lines.length; index += 1) {
        context.fillText(lines[index] ?? '', ax * width, ay * height + index * px * 1.2);
    }

    context.restore();
}

/**
 * Draws a shape or line from the first point of a stroke to the last point.
 *
 * @param context - The canvas rendering context.
 * @param stroke - The shape stroke to draw.
 * @param width - The canvas width in pixels.
 * @param height - The canvas height in pixels.
 * @returns Nothing. The shape is drawn on the context.
 */
function drawShape(
    context: CanvasRenderingContext2D,
    stroke: BoardStroke,
    width: number,
    height: number,
): void {
    const points = stroke.points;

    if (points.length === 1) {
        const [x, y] = points[0];

        context.beginPath();
        context.arc(x * width, y * height, context.lineWidth / 2, 0, Math.PI * 2);
        context.fill();

        return;
    }

    const [x0, y0] = points[0];
    const [x1, y1] = points[points.length - 1];
    const left = Math.min(x0, x1) * width;
    const top = Math.min(y0, y1) * height;
    const boxWidth = Math.abs(x1 - x0) * width;
    const boxHeight = Math.abs(y1 - y0) * height;

    if (stroke.tool === 'rect') {
        context.beginPath();
        context.rect(left, top, boxWidth, boxHeight);
        context.stroke();

        return;
    }

    if (stroke.tool === 'ellipse') {
        context.beginPath();
        context.ellipse(
            left + boxWidth / 2,
            top + boxHeight / 2,
            boxWidth / 2,
            boxHeight / 2,
            0,
            0,
            Math.PI * 2,
        );
        context.stroke();

        return;
    }

    context.beginPath();
    context.moveTo(x0 * width, y0 * height);
    context.lineTo(x1 * width, y1 * height);
    context.stroke();

    if (stroke.tool !== 'arrow') {
        return;
    }

    // Draw two lines to form the arrow head. The head size follows the line width.
    const angle = Math.atan2(y1 - y0, x1 - x0);
    const head = Math.max(9, context.lineWidth * 4);

    for (const spread of [Math.PI * 0.82, -Math.PI * 0.82]) {
        context.beginPath();
        context.moveTo(x1 * width, y1 * height);
        context.lineTo(x1 * width + head * Math.cos(angle + spread), y1 * height + head * Math.sin(angle + spread));
        context.stroke();
    }
}

function drawFreehand(
    context: CanvasRenderingContext2D,
    points: Array<[number, number]>,
    width: number,
    height: number,
): void {
    if (points.length === 1) {
        const [x, y] = points[0];

        context.beginPath();
        context.arc(x * width, y * height, context.lineWidth / 2, 0, Math.PI * 2);
        context.fill();

        return;
    }

    context.beginPath();
    context.moveTo(points[0][0] * width, points[0][1] * height);

    // Draw quadratic curves through the midpoints of the points. This produces a smooth line from the pointer samples.
    for (let index = 1; index < points.length - 1; index += 1) {
        const current = points[index];
        const next = points[index + 1];
        const midX = ((current[0] + next[0]) / 2) * width;
        const midY = ((current[1] + next[1]) / 2) * height;

        context.quadraticCurveTo(current[0] * width, current[1] * height, midX, midY);
    }

    const last = points[points.length - 1];
    context.lineTo(last[0] * width, last[1] * height);
    context.stroke();
}
