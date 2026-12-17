<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\BoardSurface;
use App\Http\Requests\StoreBoardStrokeRequest;
use App\Http\Requests\UpdateBoardRequest;
use App\Models\ClassBoard;
use App\Models\ClassDocument;
use App\Models\Classroom;
use App\Models\User;
use App\Services\BoardSessions;
use App\Services\DrawPermissions;
use App\Services\LiveBoardStore;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Manages the saved board settings for a classroom, including the current
 * surface and PDF page. Drawing strokes for a live session are handled by
 * recordStroke in this controller.
 */
class BoardController extends Controller
{
    public function __construct(
        private readonly BoardSessions $sessions,
        private readonly LiveBoardStore $boardStore,
        private readonly DrawPermissions $drawPermissions,
    ) {}

    /**
     * Updates the board surface, PDF page, and PDF page count for a classroom.
     *
     * Writes the board record in the database. When a page count is submitted
     * it also updates the page count of the document on the board. Returns the
     * board state as JSON when the request expects JSON. Otherwise it
     * redirects back with no flash message. Aborts with 422 when the request
     * contains a `strokes` field.
     *
     * @param  UpdateBoardRequest  $request  Validated surface, page, and pages values.
     * @param  Classroom  $classroom  Classroom that owns the board.
     * @return JsonResponse|RedirectResponse JSON responses contain a `data` key with the board state.
     */
    public function update(UpdateBoardRequest $request, Classroom $classroom): JsonResponse|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->authorize('manageBoard', $classroom);

        abort_if(
            $request->has('strokes'),
            422,
            'Drawings cannot be saved here. This request only changes the board surface and page.',
        );

        $board = $classroom->boardOrCreate();

        /** @var array{surface?: string, page?: int, pages?: int} $data */
        $data = $request->validated();

        $this->applyToBoard($board, $data);
        $board->save();

        // Settings echo only: the client already holds the document list
        // and strokes, so they are not loaded again for a page change.
        $state = $board->refresh()->state($this->sessions->live($classroom), withDocuments: false, withStrokes: false);

        return $request->expectsJson() ? response()->json(['data' => $state]) : back();
    }

    /**
     * Saves one drawing change for the live session of this classroom.
     *
     * The instructor may always draw. A student may only save strokes while
     * the instructor has given them drawing permission for this class.
     * Clearing a page is limited to the instructor. Strokes are kept in
     * Redis (see {@see LiveBoardStore}) and deleted when the class ends.
     *
     * @return JsonResponse JSON body: { data: { ok: true } }
     *
     * @throws AuthorizationException when the user may not join the call
     * @throws HttpException 403 when the user may not draw, 409 when no class is live
     */
    public function recordStroke(StoreBoardStrokeRequest $request, Classroom $classroom): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->authorize('joinCall', $classroom);

        $isHost = (int) $classroom->instructor_id === (int) $user->getKey();

        abort_if(
            ! $isHost && ! $this->drawPermissions->permits((int) $classroom->getKey(), (int) $user->getKey()),
            403,
            'You cannot draw on the board right now. Ask your instructor to hand you the pen.',
        );

        /** @var array{action: string, stroke?: array<string, mixed>, id?: int, fill?: string, surface?: string, page?: int} $data */
        $data = $request->validated();

        if ($data['action'] === 'clear') {
            abort_if(
                ! $isHost,
                403,
                'Only the instructor can clear the board.',
            );
        }

        $session = $this->sessions->live($classroom);

        abort_if(
            $session === null || $session->token === null || $session->token === '',
            409,
            'The class is not live right now, so the board cannot be saved.',
        );

        $classroomId = (int) $classroom->getKey();

        match ($data['action']) {
            'add' => $this->boardStore->add($classroomId, $session->token, $data['stroke'] ?? []),
            'fill' => $this->boardStore->fill(
                $classroomId,
                $session->token,
                (int) ($data['id'] ?? 0),
                (string) ($data['fill'] ?? ''),
            ),
            'remove' => $this->boardStore->remove($classroomId, $session->token, (int) ($data['id'] ?? 0)),
            'clear' => $this->boardStore->clearPage(
                $classroomId,
                $session->token,
                (string) ($data['surface'] ?? ''),
                (int) ($data['page'] ?? 0),
            ),
            default => null,
        };

        return response()->json(['data' => ['ok' => true]]);
    }

    /**
     * Applies validated surface and page values to the board model in memory,
     * and updates the stored page count of the document on the board.
     *
     * The caller saves the board model.
     *
     * @param  ClassBoard  $board  Board model to update.
     * @param  array{surface?: string, page?: int, pages?: int}  $data  Validated board values.
     */
    private function applyToBoard(ClassBoard $board, array $data): void
    {
        if (array_key_exists('surface', $data)) {
            $board->surface = BoardSurface::from($data['surface']);
            $board->title = $board->surface->label();
        }

        if (array_key_exists('pages', $data)) {
            // Update the stored page count for the document on the board.
            if ($board->document_id !== null) {
                ClassDocument::query()
                    ->whereKey($board->document_id)
                    ->update(['pages' => max(1, (int) $data['pages'])]);

                $board->unsetRelation('document');
            }
        }

        if (array_key_exists('page', $data) && $board->surface === BoardSurface::Pdf) {
            $board->page = max(1, (int) $data['page']);
        }

        // Keep the current PDF page when the surface changes.
        if ($board->surface === BoardSurface::Pdf) {
            $board->page = max(1, min($board->page, $board->pageCount()));
        }
    }
}
