import {
    ArrowClockwise,
    ArrowCounterClockwise,
    ArrowLeft,
    ArrowRight,
    ArrowUpRight,
    ArrowsClockwise,
    ArrowsIn,
    ArrowsOut,
    Circle,
    Crosshair,
    Eraser,
    FilePdf,
    Flashlight,
    LineSegment,
    MarkerCircle,
    Minus,
    PencilSimpleLine,
    Plus,
    Sparkle,
    Square,
    SquaresFour,
    TextAa,
} from '@phosphor-icons/react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import PdfLibrary from '@/components/board/PdfLibrary';
import { ERASER_WIDTHS, INK_COLORS, INK_WIDTHS, SURFACE_LABEL, TOOLS, ZOOM } from '@/lib/board';
import { cn } from '@/lib/utils';
import type { BoardDocumentSummary, BoardSurface, BoardTool } from '@/types';

export type { BoardTool } from '@/types';

interface BoardToolbarProps {
    surface: BoardSurface;
    page: number;
    pages: number;
    canManage: boolean;
    canDraw: boolean;
    canUndo: boolean;
    canRedo: boolean;
    hasDocument: boolean;
    documents: BoardDocumentSummary[];
    uploading: boolean;
    tool: BoardTool;
    color: string;
    width: number;
    eraserWidth: number;
    zoom: number;
    fullscreen: boolean;
    onSurface: (surface: BoardSurface) => void;
    onPage: (page: number) => void;
    onUpload: (file: File) => void;
    onSelectDocument: (document: BoardDocumentSummary) => void;
    onClear: () => void;
    onTool: (tool: BoardTool) => void;
    onColor: (color: string) => void;
    onWidth: (width: number) => void;
    onEraserWidth: (width: number) => void;
    onZoom: (zoom: number) => void;
    onUndo: () => void;
    onRedo: () => void;
    onToggleFullscreen: () => void;
    onNewRoom?: () => void;
}

const SURFACES: BoardSurface[] = ['canvas', 'pdf'];

const SURFACE_ICON = { canvas: SquaresFour, pdf: FilePdf } as const;

const TOOL_ICON = {
    pen: PencilSimpleLine,
    marker: MarkerCircle,
    laser: Crosshair,
    spotlight: Flashlight,
    eraser: Eraser,
    line: LineSegment,
    arrow: ArrowUpRight,
    rect: Square,
    ellipse: Circle,
    text: TextAa,
} as const;

/**
 * The board toolbar.
 *
 * The first row controls what is on the sheet. It includes the surface
 * selector, zoom, page navigation, and fullscreen. The second row controls
 * the drawing tools, ink color, and stroke width.
 *
 * @param props - Board state, tool settings, and callbacks.
 * @param props.surface - The current surface, either the blank canvas or a PDF document.
 * @param props.page - The current page number.
 * @param props.pages - The total number of pages in the current document or surface.
 * @param props.canManage - Whether the current user can manage the board surface and documents.
 * @param props.canDraw - Whether the current user can draw on the board.
 * @param props.canUndo - Whether there is a stroke that can be undone.
 * @param props.canRedo - Whether there is a stroke that can be redone.
 * @param props.hasDocument - Whether a PDF document is currently open.
 * @param props.documents - The PDF documents attached to the class.
 * @param props.uploading - Whether a PDF upload is in progress.
 * @param props.tool - The current drawing tool.
 * @param props.color - The current ink color.
 * @param props.width - The current stroke width.
 * @param props.eraserWidth - The current eraser width.
 * @param props.zoom - The current zoom level.
 * @param props.fullscreen - Whether the board is shown in fullscreen view.
 * @param props.onSurface - Called when the user selects a surface.
 * @param props.onPage - Called with the page number to show.
 * @param props.onUpload - Called with a PDF file selected for upload.
 * @param props.onSelectDocument - Called when the user selects a PDF document from the library.
 * @param props.onClear - Called to clear the current page.
 * @param props.onTool - Called when the user selects a drawing tool.
 * @param props.onColor - Called when the user selects an ink color.
 * @param props.onWidth - Called when the user selects a stroke width.
 * @param props.onEraserWidth - Called when the user selects an eraser width.
 * @param props.onZoom - Called with the new zoom level.
 * @param props.onUndo - Called to undo the last stroke.
 * @param props.onRedo - Called to redo the last undone stroke.
 * @param props.onToggleFullscreen - Called to enter or leave fullscreen view.
 * @param props.onNewRoom - Host only. Called to clear the board and start a new room.
 * @returns The board toolbar element.
 */
export default function BoardToolbar(props: BoardToolbarProps) {
    const {
        surface,
        page,
        pages,
        canManage,
        canDraw,
        canUndo,
        canRedo,
        hasDocument,
        documents,
        uploading,
        tool,
        color,
        width,
        eraserWidth,
        zoom,
        fullscreen,
    } = props;

    const fileInput = useRef<HTMLInputElement | null>(null);
    const toolsRef = useRef<HTMLDivElement | null>(null);
    const [libraryOpen, setLibraryOpen] = useState(false);
    const [toolsAtEnd, setToolsAtEnd] = useState(false);

    // The tools row scrolls sideways on phones; its right-edge fade hint is
    // only shown while there is more to scroll to, and drops away at the end.
    useEffect(() => {
        function measure(): void {
            const node = toolsRef.current;

            if (node !== null) {
                setToolsAtEnd(node.scrollWidth <= node.clientWidth + 4);
            }
        }

        measure();
        window.addEventListener('resize', measure);

        return () => window.removeEventListener('resize', measure);
    }, []);

    /** Switches to the open document. If no document is open, opens the document library or the file picker. */
    function choosePdf(): void {
        if (hasDocument) {
            props.onSurface('pdf');

            return;
        }

        if (documents.length > 0) {
            setLibraryOpen(true);

            return;
        }

        fileInput.current?.click();
    }

    return (
        <div className="board-toolbar">
            <div className="flex flex-wrap items-center gap-1.5">
                {canManage ? (
                    <>
                        <div
                            className="flex items-center gap-0.5 rounded-full bg-stage-ink/5 p-0.5"
                            role="group"
                            aria-label="Board surface"
                        >
                            {SURFACES.map((value) => {
                                const Icon = SURFACE_ICON[value];

                                return (
                                    <button
                                        key={value}
                                        type="button"
                                        onClick={() => (value === 'pdf' ? choosePdf() : props.onSurface(value))}
                                        className={cn('surface-tab', surface === value && 'surface-tab-active')}
                                        aria-pressed={surface === value}
                                    >
                                        <Icon size={15} aria-hidden="true" />
                                        <span className="hidden sm:inline">{SURFACE_LABEL[value]}</span>
                                    </button>
                                );
                            })}
                        </div>

                        <PdfLibrary
                            open={libraryOpen}
                            onOpenChange={setLibraryOpen}
                            documents={documents}
                            uploading={uploading}
                            surface={surface}
                            onSelect={props.onSelectDocument}
                            onUpload={() => fileInput.current?.click()}
                        />

                        <input
                            ref={fileInput}
                            type="file"
                            accept="application/pdf"
                            className="hidden"
                            onChange={(event) => {
                                const file = event.target.files?.[0];

                                if (file) {
                                    props.onUpload(file);
                                }

                                event.target.value = '';
                            }}
                        />
                    </>
                ) : null}

                <div className="ml-auto flex flex-wrap items-center justify-end gap-1">
                    {canManage ? (
                        <>
                            <div className="flex items-center rounded-full bg-stage-ink/5">
                                <ControlButton
                                    label="Zoom out"
                                    disabled={zoom <= ZOOM.min}
                                    onClick={() => props.onZoom(zoom - ZOOM.step)}
                                >
                                    <Minus size={14} aria-hidden="true" />
                                </ControlButton>
                                <span className="min-w-9 text-center text-[11px] font-medium text-stage-ink/75 tabular sm:min-w-[44px]">
                                    {Math.round(zoom * 100)}%
                                </span>
                                <ControlButton
                                    label="Zoom in"
                                    disabled={zoom >= ZOOM.max}
                                    onClick={() => props.onZoom(zoom + ZOOM.step)}
                                >
                                    <Plus size={14} aria-hidden="true" />
                                </ControlButton>
                            </div>

                            <ControlButton
                                label="Previous page"
                                disabled={page <= 1}
                                onClick={() => props.onPage(page - 1)}
                            >
                                <ArrowLeft size={15} aria-hidden="true" />
                            </ControlButton>
                            <span className="min-w-10 text-center text-[12px] font-medium text-stage-ink/75 tabular sm:min-w-[52px]">
                                {page} / {Math.max(1, pages)}
                            </span>
                            <ControlButton
                                label="Next page"
                                disabled={page >= pages}
                                onClick={() => props.onPage(page + 1)}
                            >
                                <ArrowRight size={15} aria-hidden="true" />
                            </ControlButton>
                            <ControlButton label="Clear this page" onClick={props.onClear}>
                                <ArrowsClockwise size={15} aria-hidden="true" />
                            </ControlButton>

                            {props.onNewRoom ? (
                                <ControlButton
                                    label="Start a new room. This clears every drawing."
                                    onClick={props.onNewRoom}
                                >
                                    <Sparkle size={15} weight="fill" aria-hidden="true" />
                                </ControlButton>
                            ) : null}
                        </>
                    ) : (
                        <span className="px-1 text-[11px] text-stage-ink/50 tabular">
                            {page} / {Math.max(1, pages)}
                        </span>
                    )}

                    <ControlButton
                        label={fullscreen ? 'Leave fullscreen (Esc)' : 'Fullscreen'}
                        onClick={props.onToggleFullscreen}
                        className="bg-stage-ink/5 hover:bg-stage-ink/10"
                    >
                        {fullscreen ? (
                            <ArrowsIn size={15} aria-hidden="true" />
                        ) : (
                            <ArrowsOut size={15} aria-hidden="true" />
                        )}
                    </ControlButton>
                </div>
            </div>

            <div className="relative mt-1.5 border-t border-stage-ink/10 pt-1.5 pb-0.5">
                <div
                    ref={toolsRef}
                    className="no-scrollbar flex items-center gap-1.5 overflow-x-auto overscroll-x-contain"
                    onScroll={(event) => {
                        const node = event.currentTarget;
                        setToolsAtEnd(node.scrollLeft + node.clientWidth >= node.scrollWidth - 4);
                    }}
                >
                <div className="flex items-center gap-0.5" role="group" aria-label="Drawing tool">
                    {TOOLS.map((item) => {
                        const Icon = TOOL_ICON[item.value];

                        return (
                            <button
                                key={item.value}
                                type="button"
                                disabled={!canDraw}
                                onClick={() => props.onTool(item.value)}
                                className={cn('tool-button', tool === item.value && 'tool-button-active')}
                                aria-pressed={tool === item.value}
                                title={
                                    item.value === 'eraser'
                                        ? `${item.label} (E)`
                                        : item.value === 'laser'
                                          ? `${item.label} pointer (L)`
                                          : item.value === 'spotlight'
                                            ? `${item.label} (S)`
                                            : item.label
                                }
                            >
                                <Icon size={15} aria-hidden="true" />
                                <span className="hidden sm:inline">{item.label}</span>
                            </button>
                        );
                    })}
                </div>

                {tool === 'eraser' ? (
                    <div
                        className="flex items-center gap-1 border-l border-stage-ink/10 pl-2"
                        role="group"
                        aria-label="Eraser size"
                    >
                        <span className="hidden px-1 text-[10px] font-semibold tracking-[0.12em] text-stage-ink/40 uppercase sm:inline">
                            Eraser
                        </span>
                        {ERASER_WIDTHS.map((value, index) => (
                            <button
                                key={value}
                                type="button"
                                disabled={!canDraw}
                                onClick={() => props.onEraserWidth(value)}
                                className="flex h-10 w-10 shrink-0 touch-manipulation items-center justify-center rounded-full transition hover:bg-stage-ink/10 disabled:pointer-events-none disabled:opacity-40"
                                aria-label={`Eraser size ${index + 1}`}
                                aria-pressed={eraserWidth === value}
                                title={['Small eraser', 'Large eraser', 'Extra-large eraser'][index]}
                            >
                                <span
                                    className={cn(
                                        'rounded-full border-2 bg-stage-ink/10 transition',
                                        eraserWidth === value
                                            ? 'scale-110 border-stage-ink ring-2 ring-stage-ink/60 ring-offset-1 ring-offset-transparent'
                                            : 'border-stage-ink/60',
                                    )}
                                    style={{ width: 9 + index * 6, height: 9 + index * 6 }}
                                />
                            </button>
                        ))}
                    </div>
                ) : tool === 'spotlight' ? null : (
                    <>
                        {tool !== 'laser' ? (
                            <div
                                className="flex items-center gap-1 border-l border-stage-ink/10 pl-2"
                                role="group"
                                aria-label="Ink colour"
                            >
                                {INK_COLORS.map((value) => (
                                    <button
                                        key={value}
                                        type="button"
                                        disabled={!canDraw}
                                        onClick={() => {
                                            props.onColor(value);
                                        }}
                                        className="flex h-10 w-10 shrink-0 touch-manipulation items-center justify-center rounded-full transition disabled:pointer-events-none disabled:opacity-40"
                                        aria-label={`Ink colour ${value}`}
                                        aria-pressed={color === value}
                                    >
                                        <span
                                            className={cn(
                                                'h-5 w-5 rounded-full border-2 transition',
                                                color === value
                                                    ? 'scale-110 border-stage-ink ring-2 ring-stage-ink/70 ring-offset-2 ring-offset-transparent'
                                                    : 'border-stage-ink/25 hover:border-stage-ink/60',
                                            )}
                                            style={{ backgroundColor: value }}
                                        />
                                    </button>
                                ))}
                            </div>
                        ) : null}

                        <div
                            className="flex items-center gap-1 border-l border-stage-ink/10 pl-2"
                            role="group"
                            aria-label="Stroke size"
                        >
                            {INK_WIDTHS.map((value, index) => (
                                <button
                                    key={value}
                                    type="button"
                                    disabled={!canDraw}
                                    onClick={() => props.onWidth(value)}
                                    className="flex h-10 w-10 shrink-0 touch-manipulation items-center justify-center rounded-full transition hover:bg-stage-ink/10 disabled:pointer-events-none disabled:opacity-40"
                                    aria-label={`Stroke size ${index + 1}`}
                                    aria-pressed={width === value}
                                >
                                    <span
                                        className={cn(
                                            'rounded-full bg-stage-ink/80 transition',
                                            width === value &&
                                                'scale-125 ring-2 ring-stage-ink/70 ring-offset-1 ring-offset-transparent',
                                        )}
                                        style={{ width: 4 + index * 4, height: 4 + index * 3 }}
                                    />
                                </button>
                            ))}
                        </div>
                    </>
                )}

                <button
                    type="button"
                    disabled={!canDraw || !canUndo}
                    onClick={props.onUndo}
                    className="tool-button ml-1 disabled:pointer-events-none disabled:opacity-40"
                    title="Undo your last stroke"
                >
                    <ArrowCounterClockwise size={15} aria-hidden="true" />
                    <span className="hidden sm:inline">Undo</span>
                </button>
                <button
                    type="button"
                    disabled={!canDraw || !canRedo}
                    onClick={props.onRedo}
                    className="tool-button disabled:pointer-events-none disabled:opacity-40"
                    title="Redo the stroke you just undid"
                >
                    <ArrowClockwise size={15} aria-hidden="true" />
                    <span className="hidden sm:inline">Redo</span>
                </button>
                </div>

                {!toolsAtEnd ? (
                    <div
                        className="pointer-events-none absolute inset-y-0 right-0 w-10 bg-gradient-to-l from-[color-mix(in_srgb,var(--color-stage-raised)_90%,transparent)] to-transparent sm:hidden"
                        aria-hidden="true"
                    />
                ) : null}
            </div>
        </div>
    );
}

/**
 * A single icon button in the board toolbar.
 *
 * @param props - Button label, state, and content.
 * @param props.label - The tooltip and accessible label for the button.
 * @param props.disabled - Whether the button is disabled.
 * @param props.onClick - Called when the button is clicked.
 * @param props.className - Optional extra classes for the button.
 * @param props.children - The icon shown in the button.
 * @returns The toolbar button element.
 */
function ControlButton({
    label,
    disabled = false,
    onClick,
    className,
    children,
}: {
    label: string;
    disabled?: boolean;
    onClick: () => void;
    className?: string;
    children: ReactNode;
}) {
    return (
        <button
            type="button"
            className={cn('call-control h-10 min-w-10 shrink-0 px-2 sm:h-9 sm:min-w-9', className)}
            onClick={onClick}
            disabled={disabled}
            title={label}
            aria-label={label}
        >
            {children}
        </button>
    );
}
