<?php

declare(strict_types=1);

namespace App\Http\Controllers\Instructor;

use App\Enums\CourseStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCourseRequest;
use App\Http\Requests\UpdateCourseRequest;
use App\Models\Course;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Lists, creates, updates, and deletes courses owned by an instructor.
 * Course content is managed in the curriculum controller.
 */
class CourseController extends Controller
{
    /**
     * Lists courses owned by the instructor with their classroom counts.
     *
     * No database records are written.
     *
     * @param  Request  $request  Request with an optional `q` search value.
     * @return Response Inertia response rendering `Instructor/Courses` with payload keys `courses` and `filters`. `courses` is a paginator of id, title, description, classrooms_count, created_at, status, status_label, and is_private values. `filters` contains `q`.
     */
    public function index(Request $request): Response
    {
        /** @var User $instructor */
        $instructor = $request->user();

        $this->authorize('viewAny', Course::class);

        $search = trim((string) $request->query('q', ''));

        return Inertia::render('Instructor/Courses', [
            'courses' => $instructor->courses()
                ->withCount('classrooms')
                ->when($search !== '', function ($query) use ($search): void {
                    $like = '%'.mb_strtolower($search).'%';

                    $query->where(fn ($inner) => $inner
                        ->whereRaw('LOWER(title) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(description) LIKE ?', [$like]));
                })
                ->orderByDesc('id')
                ->paginate(25)
                ->withQueryString()
                ->through(static fn (Course $course): array => [
                    'id' => (int) $course->getKey(),
                    'title' => $course->title,
                    'description' => $course->description,
                    'classrooms_count' => (int) $course->classrooms_count,
                    'created_at' => $course->created_at?->toDateString(),
                    'status' => $course->status?->value,
                    'status_label' => $course->status?->label(),
                    'is_private' => (bool) $course->is_private,
                ]),
            'filters' => ['q' => $search],
            'created_course_id' => $request->session()->get('created_course_id'),
        ]);
    }

    /**
     * Creates a course owned by the instructor and redirects back with a
     * success flash message.
     *
     * Creates the course record in the database.
     *
     * @param  StoreCourseRequest  $request  Validated course title, description, status, and privacy flag.
     * @return RedirectResponse Redirects back with a `success` flash message.
     */
    public function store(StoreCourseRequest $request): RedirectResponse
    {
        /** @var User $instructor */
        $instructor = $request->user();

        $this->authorize('create', Course::class);

        /** @var array{title: string, description?: string|null, status?: string|null, is_private?: bool|null} $data */
        $data = $request->validated();

        $course = Course::query()->create([
            'instructor_id' => $instructor->getKey(),
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'status' => CourseStatus::from($data['status'] ?? CourseStatus::Published->value),
            'is_private' => (bool) ($data['is_private'] ?? false),
        ]);

        return back()
            ->with('success', 'The course was created. Open it to add sections and lessons.')
            ->with('created_course_id', $course->getKey());
    }

    /**
     * Updates one course and redirects back with a success flash message.
     *
     * Writes the course record in the database.
     *
     * @param  UpdateCourseRequest  $request  Validated course fields.
     * @param  Course  $course  Course to update.
     * @return RedirectResponse Redirects back with a `success` flash message.
     */
    public function update(UpdateCourseRequest $request, Course $course): RedirectResponse
    {
        $this->authorize('update', $course);

        /** @var array{title: string, description?: string|null, status?: string|null, is_private?: bool|null} $data */
        $data = $request->validated();

        $course->update([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'status' => CourseStatus::from($data['status'] ?? $course->status?->value ?? CourseStatus::Published->value),
            'is_private' => (bool) ($data['is_private'] ?? $course->is_private),
        ]);

        return back()->with('success', 'The course was updated.');
    }

    /**
     * Deletes one course and redirects back with a success flash message.
     *
     * Deletes the course record. Classrooms that used the course are kept.
     *
     * @param  Request  $request  Current request.
     * @param  Course  $course  Course to delete.
     * @return RedirectResponse Redirects back with a `success` flash message.
     */
    public function destroy(Request $request, Course $course): RedirectResponse
    {
        $this->authorize('delete', $course);

        $course->delete();

        return back()->with('success', 'The course was removed. Its classes were kept.');
    }
}
