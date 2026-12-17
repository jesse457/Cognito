<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BoardSurface;
use App\Services\DrawPermissions;
use App\Services\LiveBoardStore;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stores the board settings for one classroom, including the active surface, document and page.
 *
 * The selected document is stored with this model. Board drawings are stored in the cache by LiveBoardStore and are not stored in the database.
 */
class ClassBoard extends Model
{
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'classroom_id',
        'surface',
        'title',
        'document_id',
        'page',
    ];

    /**
     * Returns the attribute casts for this model.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'surface' => BoardSurface::class,
            'page' => 'integer',
        ];
    }

    /** Returns the classroom that owns this board. @return BelongsTo<Classroom, $this> */
    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    /** Returns the document currently selected for this board, if any. @return BelongsTo<ClassDocument, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(ClassDocument::class);
    }

    /** Returns whether this board has a selected document. */
    public function hasDocument(): bool
    {
        return $this->document_id !== null;
    }

    /** Returns the number of pages available on the current surface. */
    public function pageCount(): int
    {
        return match ($this->surface) {
            BoardSurface::Pdf => $this->hasDocument() ? max(1, (int) ($this->document?->pages ?? 1)) : 1,
            default => self::defaultPagesFor($this->surface),
        };
    }

    /** Shows a stored classroom document on the board without uploading it again. This method saves the board settings to the database. */
    public function presentDocument(ClassDocument $document, bool $resetPage = true): void
    {
        $this->forceFill([
            'document_id' => $document->getKey(),
            'surface' => BoardSurface::Pdf,
            'title' => BoardSurface::Pdf->label(),
            ...($resetPage ? ['page' => 1] : []),
        ])->save();

        // The board now points to another document. The previously loaded document relation is cleared.
        $this->unsetRelation('document');
    }

    /** Returns the number of pages that a new surface starts with. A canvas surface starts with one page. */
    public static function defaultPagesFor(BoardSurface $surface): int
    {
        return match ($surface) {
            BoardSurface::Canvas, BoardSurface::Pdf => 1,
        };
    }

    /**
     * Returns the board state used to initialize the call page. The caller passes the session that the reader is allowed to see. The session token is included in the result. The strokes stored for the session in the cache are also included.
     *
     * Heartbeats and settings saves pass `$withDocuments = false` and `$withStrokes = false` for a light state: the client already holds the document list and strokes, so re-sending them on every poll would load the same data twice. The light state still carries surface, page, active document and drawer ids.
     *
     * @return array{
     *     surface: string,
     *     title: string,
     *     document: array{id: int, name: string, url: string, pages: int, size: int}|null,
     *     documents: list<array{id: int, name: string, url: string, pages: int, size: int, selectUrl: string, active: bool}>,
     *     page: int,
     *     pages: int,
     *     pdfPage: int,
     *     allowedDrawerIds: list<int>,
     *     session: string|null,
     *     strokes: list<array<string, mixed>>
     * }
     */
    public function state(?CallSession $session = null, bool $withDocuments = true, bool $withStrokes = true): array
    {
        $documents = $withDocuments
            ? ClassDocument::query()
                ->where('classroom_id', $this->classroom_id)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get()
            : collect();

        $active = $withDocuments
            ? ($this->document_id === null
                ? null
                : $documents->first(fn (ClassDocument $document): bool => (int) $document->getKey() === (int) $this->document_id))
            : $this->document;

        $pdfPages = $active !== null ? max(1, (int) $active->pages) : 1;
        $pages = $this->surface === BoardSurface::Pdf && $active !== null ? $pdfPages : 1;

        return [
            'surface' => $this->surface->value,
            'title' => (string) ($this->title ?: $this->surface->label()),
            'document' => $active?->boardReference(),
            'documents' => $documents
                ->map(fn (ClassDocument $item): array => $item->boardSummary((int) ($this->document_id ?? 0)))
                ->values()
                ->all(),
            'page' => max(1, min($this->page, $pages)),
            'pages' => $pages,
            // The PDF page is kept while the canvas surface is shown. Switching back to the PDF therefore returns to the same page.
            'pdfPage' => max(1, min((int) $this->page, $pdfPages)),
            'allowedDrawerIds' => $this->allowedDrawerIds(),
            'session' => $session?->token,
            'strokes' => $withStrokes ? app(LiveBoardStore::class)->strokesFor(
                (int) $this->classroom_id,
                $session?->token,
            ) : [],
        ];
    }

    /**
     * Returns the ids of the students who may draw on the board at this time. The list is stored in the cache for the duration of the class session.
     *
     * @return list<int>
     */
    private function allowedDrawerIds(): array
    {
        return app(DrawPermissions::class)->allowed((int) $this->classroom_id);
    }
}
