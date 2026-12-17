import type { BoardStroke, BoardSurface, BoardTool } from '@/types';

/**
 * Board constants and helper functions shared by board components.
 */

/** Display labels for each board surface, keyed by surface. */
export const SURFACE_LABEL: Record<BoardSurface, string> = {
    canvas: 'Canvas',
    pdf: 'PDF',
};

/**
 * Available board tools.
 *
 * @property value - The tool identifier stored on a stroke.
 * @property label - The display label for the tool.
 */
export const TOOLS: Array<{ value: BoardTool; label: string }> = [
    { value: 'pen', label: 'Pen' },
    { value: 'marker', label: 'Highlighter' },
    { value: 'laser', label: 'Laser' },
    { value: 'spotlight', label: 'Spotlight' },
    { value: 'eraser', label: 'Eraser' },
    { value: 'line', label: 'Line' },
    { value: 'arrow', label: 'Arrow' },
    { value: 'rect', label: 'Rectangle' },
    { value: 'ellipse', label: 'Ellipse' },
    { value: 'triangle', label: 'Triangle' },
    { value: 'diamond', label: 'Diamond' },
    { value: 'pentagon', label: 'Pentagon' },
    { value: 'hexagon', label: 'Hexagon' },
    { value: 'star', label: 'Star' },
    { value: 'text', label: 'Text' },
    { value: 'fill', label: 'Fill' },
];

/** Shape tools drawn from two endpoints (start and end of the drag). */
export const SHAPE_TOOLS: BoardTool[] = ['line', 'arrow', 'rect', 'ellipse', 'triangle', 'diamond', 'pentagon', 'hexagon', 'star'];

/** Closed shapes that can be filled with a color. */
export const CLOSED_SHAPE_TOOLS: BoardTool[] = ['rect', 'ellipse', 'triangle', 'diamond', 'pentagon', 'hexagon', 'star'];

/** Returns whether a tool draws a closed shape that accepts a fill color. */
export function isClosedShapeTool(tool: BoardTool): boolean {
    return CLOSED_SHAPE_TOOLS.includes(tool);
}

/**
 * Draw tools shown on the board toolbar at all times. They are the
 * default mode; shapes live in their own flyout beside them, like the
 * shape menu in Figma or Word.
 */
export const DRAW_TOOLS: BoardTool[] = ['pen', 'marker', 'laser', 'spotlight', 'eraser', 'text'];

/** Colors available for ink strokes. */
export const INK_COLORS = ['#191c20', '#0b57d0', '#1a7f3c', '#b3261e', '#9a6a00'];

/** Fill colors available for closed shapes. The empty string means no fill. */
export const FILL_COLORS = ['', '#ffffff', ...INK_COLORS];

/** Stroke widths available for ink tools, as fractions of the board width. */
export const INK_WIDTHS = [0.0025, 0.005, 0.009];

/** Eraser widths, as fractions of the board width. These are wider than the ink widths. */
export const ERASER_WIDTHS = [0.04, 0.08, 0.14];

/**
 * Minimum, maximum, and step values for board zoom.
 *
 * @property min - Minimum zoom factor.
 * @property max - Maximum zoom factor.
 * @property step - Amount added or removed by one zoom step.
 */
export const ZOOM = { min: 1, max: 3, step: 0.25 } as const;

/** Time in milliseconds that a laser stroke remains visible. */
export const LASER_TTL_MS = 1_800;

/** Color used for laser strokes, regardless of the selected ink color. */
export const LASER_COLOR = '#e11d48';

/**
 * Returns the number of pages for a board surface.
 *
 * @param surface - The board surface.
 * @param documentPages - Page count reported for a PDF document. Ignored for the canvas surface.
 * @returns 1 for the canvas surface, or at least 1 for the PDF surface.
 */
export function pagesForSurface(surface: BoardSurface, documentPages = 1): number {
    return surface === 'pdf' ? Math.max(1, documentPages) : 1;
}

/**
 * Returns strokes sorted by identifier in ascending order.
 *
 * @param strokes - The strokes to sort. The input array is not changed.
 * @returns A new sorted array.
 */
export function sortStrokes(strokes: BoardStroke[]): BoardStroke[] {
    return [...strokes].sort((left, right) => left.id - right.id);
}

let lastId = 0;

/**
 * Returns the next stroke identifier.
 *
 * Identifiers must be unique within a room and greater than every identifier
 * returned earlier, so that strokes sort in the order they were drawn.
 *
 * @returns A new increasing identifier.
 */
export function nextStrokeId(): number {
    lastId = Math.max(Date.now() * 1000 + (lastId % 1000) + 1, lastId + 1);

    return lastId;
}
