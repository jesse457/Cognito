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
 * Course creation is deliberately tiny: a title, an optional description, a
 * visibility flag, and the instructor who owns it. Content is built in the
 * textbook editor (the curriculum); classes carry the live group call.
 */
class CourseController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $instructor */
        $instructor = $request->user();

        $this->authorize('viewAny', Course::class);

        return Inertia::render('Instructor/Courses', [
            'courses' => $instructor->courses()
                ->withCount('classrooms')
                ->orderByDesc('id')
                ->get()
                ->map(static fn (Course $course): array => [
                    'id' => (int) $course->getKey(),
                    'title' => $course->title,
                    'description' => $course->description,
                    'classrooms_count' => (int) $course->classrooms_count,
                    'created_at' => $course->created_at?->toDateString(),
                    'status' => $course->status?->value,
                    'status_label' => $course->status?->label(),
                    'is_private' => (bool) $course->is_private,
                ])
                ->values()
                ->all(),
        ]);
    }

    public function store(StoreCourseRequest $request): RedirectResponse
    {
        /** @var User $instructor */
        $instructor = $request->user();

        $this->authorize('create', Course::class);

        /** @var array{title: string, description?: string|null, status?: string|null, is_private?: bool|null} $data */
        $data = $request->validated();

        Course::query()->create([
            'instructor_id' => $instructor->getKey(),
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'status' => CourseStatus::from($data['status'] ?? CourseStatus::Published->value),
            'is_private' => (bool) ($data['is_private'] ?? false),
        ]);

        return back()->with('success', 'Course created. Open it to add sections and lessons.');
    }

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

        return back()->with('success', 'Course updated.');
    }

    public function destroy(Request $request, Course $course): RedirectResponse
    {
        $this->authorize('delete', $course);

        $course->delete();

        return back()->with('success', 'Course removed. Its classes were kept.');
    }
}
