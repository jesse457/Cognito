<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\Course;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Shows all courses and classrooms to administrators for review. This
 * controller does not create or edit teaching content.
 */
class InventoryController extends Controller
{
    /**
     * Lists all courses with their instructor and classroom count.
     *
     * No database records are written.
     *
     * @param  Request  $request  Request with an optional `q` search value.
     * @return Response Inertia response rendering `Admin/Courses` with payload keys `courses` and `filters`. `courses` is a paginator of id, title, description, instructor, is_paid, price_label, classrooms_count, and created_at values. `filters` contains `q`.
     */
    public function courses(Request $request): Response
    {
        $this->authorize('viewAdminConsole', User::class);

        $search = trim((string) $request->query('q', ''));

        return Inertia::render('Admin/Courses', [
            'courses' => Course::query()
                ->with('instructor:id,name')
                ->withCount('classrooms')
                ->when($search !== '', function ($query) use ($search): void {
                    $like = '%'.mb_strtolower($search).'%';

                    $query->where(function ($inner) use ($like): void {
                        $inner->whereRaw('LOWER(title) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(description) LIKE ?', [$like])
                            ->orWhereHas('instructor', fn ($instructor) => $instructor
                                ->whereRaw('LOWER(name) LIKE ?', [$like]));
                    });
                })
                ->orderByDesc('id')
                ->paginate(25)
                ->withQueryString()
                ->through(static fn (Course $course): array => [
                    'id' => (int) $course->getKey(),
                    'title' => $course->title,
                    'description' => $course->description,
                    'instructor' => $course->instructor?->name,
                    'is_paid' => $course->requiresPayment(),
                    'price_label' => $course->requiresPayment() ? $course->priceLabel() : null,
                    'classrooms_count' => (int) $course->classrooms_count,
                    'created_at' => $course->created_at?->toDateString(),
                ]),
            'filters' => ['q' => $search],
        ]);
    }

    /**
     * Lists all classrooms with their course, instructor, and member count.
     *
     * No database records are written.
     *
     * @param  Request  $request  Request with an optional `q` search value.
     * @return Response Inertia response rendering `Admin/Classrooms` with payload keys `classrooms` and `filters`. `classrooms` is a paginator of id, name, course, instructor, members, and created_at values. `filters` contains `q`.
     */
    public function classrooms(Request $request): Response
    {
        $this->authorize('viewAdminConsole', User::class);

        $search = trim((string) $request->query('q', ''));

        return Inertia::render('Admin/Classrooms', [
            'classrooms' => Classroom::query()
                ->with(['instructor:id,name', 'course:id,title'])
                ->withCount('memberships')
                ->when($search !== '', function ($query) use ($search): void {
                    $like = '%'.mb_strtolower($search).'%';

                    $query->where(function ($inner) use ($like): void {
                        $inner->whereRaw('LOWER(name) LIKE ?', [$like])
                            ->orWhereHas('course', fn ($course) => $course
                                ->whereRaw('LOWER(title) LIKE ?', [$like]))
                            ->orWhereHas('instructor', fn ($instructor) => $instructor
                                ->whereRaw('LOWER(name) LIKE ?', [$like]));
                    });
                })
                ->orderByDesc('id')
                ->paginate(25)
                ->withQueryString()
                ->through(static fn (Classroom $classroom): array => [
                    'id' => (int) $classroom->getKey(),
                    'name' => $classroom->name,
                    'course' => $classroom->course?->title,
                    'instructor' => $classroom->instructor?->name,
                    'members' => (int) $classroom->memberships_count,
                    'created_at' => $classroom->created_at?->toDateString(),
                ]),
            'filters' => ['q' => $search],
        ]);
    }
}
