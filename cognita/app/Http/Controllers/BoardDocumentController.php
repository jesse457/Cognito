<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\BoardSurface;
use App\Http\Requests\UploadBoardDocumentRequest;
use App\Models\ClassBoard;
use App\Models\ClassDocument;
use App\Models\Classroom;
use App\Services\BoardSessions;
use App\Services\ClassMaterials;
use App\Support\MediaDisk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Handles PDF files that an instructor can present on the classroom board.
 * Uploaded files remain in the classroom library after they are removed
 * from the board.
 */
class BoardDocumentController extends Controller
{
    public function __construct(
        private readonly BoardSessions $sessions,
        private readonly ClassMaterials $materials,
    ) {}

    /**
     * Stores an uploaded PDF in the classroom library and puts it on the board
     * at page 1.
     *
     * Writes the file to storage and creates or reuses the document record. It
     * also updates the board record. Returns a JSON board state or redirects
     * back with a success or error flash message.
     *
     * @param  UploadBoardDocumentRequest  $request  Validated uploaded PDF file.
     * @param  Classroom  $classroom  Classroom that receives the document.
     * @return JsonResponse|RedirectResponse JSON responses contain a `data` key with the board state.
     */
    public function store(UploadBoardDocumentRequest $request, Classroom $classroom): JsonResponse|RedirectResponse
    {
        $this->authorize('manageBoard', $classroom);

        $board = $classroom->boardOrCreate();
        $file = $request->file('document');

        if ($file === null) {
            return back()->with('error', 'Please choose a PDF file to present on the board.');
        }

        $document = $this->materials->storeIfNew($file, $classroom, $request->user());

        if ($document === null) {
            return back()->with('error', 'The PDF file could not be saved. Please try again.');
        }

        $board->presentDocument($document);

        return $this->respond($request, $classroom, $board, 'The PDF is now on the board. Everyone in the call can see page 1.');
    }

    /**
     * Puts a PDF that is already in the classroom library back on the board.
     *
     * Updates the board record in the database. The page is reset to 1 when a
     * different document is selected. Returns a JSON board state or redirects
     * back with a success flash message.
     *
     * @param  Request  $request  Current request.
     * @param  Classroom  $classroom  Classroom that owns the board.
     * @param  ClassDocument  $document  Stored PDF to present.
     * @return JsonResponse|RedirectResponse JSON responses contain a `data` key with the board state.
     */
    public function present(Request $request, Classroom $classroom, ClassDocument $document): JsonResponse|RedirectResponse
    {
        $this->authorize('manageBoard', $classroom);
        abort_unless((int) $document->classroom_id === (int) $classroom->getKey(), 404);

        $board = $classroom->boardOrCreate();
        $sameDocument = (int) $board->document_id === (int) $document->getKey();

        $board->presentDocument($document, resetPage: ! $sameDocument);

        return $this->respond($request, $classroom, $board, 'The stored PDF is now back on the board.');
    }

    /**
     * Removes the current PDF from the board and returns the board to the
     * blank surface.
     *
     * Updates the board record in the database. The document file and library
     * record are kept. Returns a JSON board state or redirects back with a
     * success flash message.
     *
     * @param  Request  $request  Current request.
     * @param  Classroom  $classroom  Classroom that owns the board.
     * @return JsonResponse|RedirectResponse JSON responses contain a `data` key with the board state.
     */
    public function destroy(Request $request, Classroom $classroom): JsonResponse|RedirectResponse
    {
        $this->authorize('manageBoard', $classroom);

        $board = $classroom->boardOrCreate();

        $board->forceFill([
            'document_id' => null,
            'surface' => BoardSurface::Canvas,
            'title' => BoardSurface::Canvas->label(),
            'page' => 1,
        ])->save();

        return $this->respond($request, $classroom, $board, 'The PDF was removed from the board. It is still in the class PDF library.');
    }

    /**
     * Serves the PDF that is currently on the classroom board.
     *
     * No database records are written. The response uses revalidation cache
     * headers because this URL always serves the current document. Aborts with
     * 404 when no document is on the board.
     *
     * @param  Request  $request  Current request, used for conditional requests.
     * @param  Classroom  $classroom  Classroom that owns the board.
     * @return BinaryFileResponse|StreamedResponse|RedirectResponse File response containing the PDF, or a redirect to a temporary object storage URL.
     */
    public function current(Request $request, Classroom $classroom): BinaryFileResponse|StreamedResponse|RedirectResponse
    {
        $this->authorize('viewMaterials', $classroom);

        $board = $classroom->board()->first();

        abort_if($board === null || ! $board->hasDocument(), 404);

        $document = ClassDocument::query()
            ->where('classroom_id', $classroom->getKey())
            ->find($board->document_id);

        abort_if($document === null, 404);

        // This URL always serves the current PDF, so the response must revalidate.
        return $this->stream($request, $document, immutable: false);
    }

    /**
     * Serves one stored PDF from the classroom library by its document URL.
     *
     * No database records are written. The response uses immutable cache
     * headers for this document URL. Aborts with 404 when the document does
     * not belong to the classroom.
     *
     * @param  Request  $request  Current request, used for conditional requests.
     * @param  Classroom  $classroom  Classroom that owns the document.
     * @param  ClassDocument  $document  Stored PDF to serve.
     * @return BinaryFileResponse|StreamedResponse|RedirectResponse File response containing the PDF, or a redirect to a temporary object storage URL.
     */
    public function show(Request $request, Classroom $classroom, ClassDocument $document): BinaryFileResponse|StreamedResponse|RedirectResponse
    {
        $this->authorize('viewMaterials', $classroom);
        abort_unless((int) $document->classroom_id === (int) $classroom->getKey(), 404);

        return $this->stream($request, $document, immutable: true);
    }

    /**
     * Returns the updated board state as JSON, or redirects back with a
     * success flash message for form requests.
     *
     * @param  Request  $request  Current request.
     * @param  Classroom  $classroom  Classroom that owns the board.
     * @param  ClassBoard  $board  Updated board model.
     * @param  string  $message  Success flash message for form requests.
     * @return JsonResponse|RedirectResponse JSON responses contain a `data` key with the board state.
     */
    private function respond(Request $request, Classroom $classroom, ClassBoard $board, string $message): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'data' => $board->refresh()->state($this->sessions->live($classroom)),
            ]);
        }

        return back()->with('success', $message);
    }

    /**
     * Serves a stored PDF, or redirects to a temporary object storage URL when
     * one is available.
     *
     * Sets cache headers from the immutable flag. Aborts with 404 when the
     * file does not exist on its disk.
     *
     * @param  Request  $request  Current request, used for conditional requests.
     * @param  ClassDocument  $document  Stored PDF to serve.
     * @param  bool  $immutable  Whether the document URL can use immutable cache headers.
     */
    private function stream(Request $request, ClassDocument $document, bool $immutable): BinaryFileResponse|StreamedResponse|RedirectResponse
    {
        $diskName = $document->disk !== null && $document->disk !== ''
            ? $document->disk
            : $this->documentDisk();
        $disk = Storage::disk($diskName);

        abort_unless($disk->exists($document->path), 404);

        $isLocal = (config("filesystems.disks.{$diskName}.driver") ?? null) === 'local';
        $cacheControl = $immutable
            ? 'private, max-age=2592000, immutable'
            : 'private, max-age=0, must-revalidate';

        // Redirect to object storage so it serves the file and handles range requests.
        if ($immutable && ! $isLocal && $disk->providesTemporaryUrls()) {
            try {
                return redirect()->away($disk->temporaryUrl($document->path, now()->addHours(6), [
                    'ResponseContentType' => 'application/pdf',
                    'ResponseCacheControl' => $cacheControl,
                    'ResponseContentDisposition' => 'inline; filename="'.$this->safeFilename($document->name).'"',
                ]), 302, ['Cache-Control' => 'private, no-store']);
            } catch (\Throwable) {
                // Fall through to a streamed response if pre-signing fails.
            }
        }

        if ($isLocal) {
            return $this->streamLocal($request, $disk->path($document->path), $document, $cacheControl, $immutable);
        }

        return $disk->response($document->path, $document->name, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => $cacheControl,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Returns a local PDF file response with private cache headers and ETag
     * validation.
     *
     * @param  Request  $request  Current request, used for conditional requests.
     * @param  string  $path  Local file path of the PDF.
     * @param  ClassDocument  $document  Stored PDF being served.
     * @param  string  $cacheControl  Cache-Control header value.
     * @param  bool  $immutable  Whether immutable cache headers are used.
     */
    private function streamLocal(
        Request $request,
        string $path,
        ClassDocument $document,
        string $cacheControl,
        bool $immutable,
    ): BinaryFileResponse {
        $response = response()->file($path, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => $cacheControl,
            'X-Content-Type-Options' => 'nosniff',
        ]);

        $response->setPrivate();
        $response->setLastModified($document->updated_at);
        $response->setEtag($document->checksum ?: $this->fileEtag($path));

        if ($immutable) {
            $response->setMaxAge(2592000);
            $response->setImmutable();
        } else {
            $response->setMaxAge(0);
            $response->headers->addCacheControlDirective('must-revalidate');
        }

        // Check the ETag before returning so unchanged files return 304.
        $response->isNotModified($request);

        return $response;
    }

    /**
     * Returns the name of the disk used for board documents when a document
     * has no stored disk name.
     */
    private function documentDisk(): string
    {
        return MediaDisk::name();
    }

    /**
     * Removes characters from a file name that cannot be sent safely in a
     * Content-Disposition header.
     *
     * @param  string  $name  Original document name.
     */
    private function safeFilename(string $name): string
    {
        return str_replace(['"', '\\', "\r", "\n"], '_', $name);
    }

    /**
     * Builds a fallback ETag value from the file modification time and size.
     *
     * @param  string  $path  Local file path.
     */
    private function fileEtag(string $path): string
    {
        return (@filemtime($path) ?: 0).'-'.(@filesize($path) ?: 0);
    }
}
