<?php

declare(strict_types=1);

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Http\Requests\UploadCourseMaterialRequest;
use App\Models\Course;
use App\Models\CourseMaterial;
use App\Models\Lesson;
use App\Services\CourseMaterialStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Uploads, attaches, and deletes files for a course outline and its
 * lessons.
 */
class CourseMaterialController extends Controller
{
    public function __construct(private readonly CourseMaterialStore $materials) {}

    /**
     * Stores an uploaded file for one lesson in the course and redirects back
     * with a success flash message.
     *
     * Writes the file to storage and creates the material record. Returns an
     * error flash message when no file is submitted or the file cannot be
     * stored.
     *
     * @param  UploadCourseMaterialRequest  $request  Validated uploaded file, optional title, and lesson ID.
     * @param  Course  $course  Course that owns the lesson.
     * @return RedirectResponse Redirects back with a `success` or `error` flash message.
     */
    public function store(UploadCourseMaterialRequest $request, Course $course): RedirectResponse
    {
        $this->authorize('manageCurriculum', $course);

        $file = $request->file('document');

        if ($file === null) {
            return back()->with('error', 'Please choose a file to upload.');
        }

        /** @var array{title?: string|null, lesson_id: int} $data */
        $data = $request->validated();

        $lesson = Lesson::query()
            ->whereHas('section', fn ($query) => $query->where('course_id', $course->getKey()))
            ->findOrFail($data['lesson_id']);

        $material = $this->materials->store($file, $lesson, $request->user(), $data['title'] ?? null);

        if ($material === null) {
            return back()->with('error', 'The file could not be saved. Please try again.');
        }

        return back()->with('success', $material->title.' is now attached to the lesson '.$lesson->title.'.');
    }

    /**
     * Stores an uploaded image for the lesson editor and returns its served
     * URL as JSON.
     *
     * Writes the file to storage and creates the material record. Aborts with
     * 422 when the image cannot be stored.
     *
     * @param  Request  $request  Request with a validated image file.
     * @param  Course  $course  Course that owns the lesson.
     * @param  Lesson  $lesson  Lesson the image is stored for.
     * @return JsonResponse JSON body contains a `data` key with `url` and `title`.
     */
    public function storeEditorImage(Request $request, Course $course, Lesson $lesson): JsonResponse
    {
        $this->authorize('manageCurriculum', $course);
        abort_unless($lesson->section?->course_id === $course->getKey(), 404);

        $data = $request->validate([
            'document' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:10240'],
        ]);

        $material = $this->materials->store($data['document'], $lesson, $request->user());

        abort_if($material === null, 422, 'The image could not be saved. Please try again.');

        return response()->json([
            'data' => [
                'id' => (int) $material->getKey(),
                'title' => $material->title,
            ],
        ]);
    }

    /**
     * Deletes one course material file and redirects back with a success flash
     * message.
     *
     * Deletes the stored file and the material record. Aborts with 404 when
     * the material does not belong to the course.
     *
     * @param  Request  $request  Current request.
     * @param  Course  $course  Course that owns the material.
     * @param  CourseMaterial  $material  Material to delete.
     * @return RedirectResponse Redirects back with a `success` flash message.
     */
    public function destroy(Request $request, Course $course, CourseMaterial $material): RedirectResponse
    {
        $this->authorize('delete', $material);
        abort_unless((int) $material->course_id === (int) $course->getKey(), 404);

        $this->materials->delete($material);

        return back()->with('success', 'The course material was removed.');
    }
}
