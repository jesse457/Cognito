<?php

declare(strict_types=1);

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Http\Requests\UploadClassMaterialRequest;
use App\Models\ClassDocument;
use App\Models\Classroom;
use App\Services\ClassMaterials;
use App\Services\ClassroomAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Manages PDF files stored in a classroom library. Uploading a file adds
 * it to the library for later use in a session.
 */
class MaterialController extends Controller
{
    public function __construct(
        private readonly ClassroomAccess $access,
        private readonly ClassMaterials $materials,
    ) {}

    /**
     * Adds an uploaded PDF to the classroom library and redirects back with a
     * success flash message.
     *
     * Writes the file to storage and creates or reuses the document record.
     * Returns an error flash message when no file is submitted or the file
     * cannot be stored.
     *
     * @param  UploadClassMaterialRequest  $request  Validated uploaded PDF file.
     * @param  Classroom  $classroom  Classroom that receives the document.
     * @return RedirectResponse Redirects back with a `success` or `error` flash message.
     */
    public function store(UploadClassMaterialRequest $request, Classroom $classroom): RedirectResponse
    {
        $this->authorize('manageMaterials', $classroom);

        $file = $request->file('document');

        if ($file === null) {
            return back()->with('error', 'Please choose a PDF file to upload.');
        }

        $document = $this->materials->storeIfNew($file, $classroom, $request->user());

        if ($document === null) {
            return back()->with('error', 'The PDF file could not be saved. Please try again.');
        }

        return back()->with('success', $document->name.' was added to the class materials.');
    }

    /**
     * Removes one document from the classroom library and redirects back with
     * a success flash message.
     *
     * Deletes the stored file and the document record. Aborts with 404 when
     * the document does not belong to the classroom.
     *
     * @param  Request  $request  Current request.
     * @param  Classroom  $classroom  Classroom that owns the document.
     * @param  ClassDocument  $document  Document to delete.
     * @return RedirectResponse Redirects back with a `success` flash message.
     */
    public function destroy(Request $request, Classroom $classroom, ClassDocument $document): RedirectResponse
    {
        $this->authorize('manageMaterials', $classroom);
        abort_unless((int) $document->classroom_id === (int) $classroom->getKey(), 404);

        $this->materials->delete($document);

        return back()->with('success', 'The material was removed from the class.');
    }
}
