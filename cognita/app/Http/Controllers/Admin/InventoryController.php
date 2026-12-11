<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\Course;
use App\Models\User;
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
     * @return Response Inertia response rendering `Admin/Courses` with payload key `courses`. Each course contains id, title, description, instructor, is_paid, price_label, classrooms_count, and created_at.
     */
    public function courses(): Response
    {
        $this->authorize('viewAdminConsole', User::class);

        return Inertia::render('Admin/Courses', [
            'courses' => Course::query()
                ->with('instructor:id,name')
                ->withCount('classrooms')
                ->orderByDesc('id')
                ->get()
                ->map(static fn (Course $course): array => [
                    'id' => (int) $course->getKey(),
                    'title' => $course->title,
                    'description' => $course->description,
                    'instructor' => $course->instructor?->name,
                    'is_paid' => $course->requiresPayment(),
                    'price_label' => $course->requiresPayment() ? $course->priceLabel() : null,
                    'classrooms_count' => (int) $course->classrooms_count,
                    'created_at' => $course->created_at?->toDateString(),
                ])
                ->values()
                ->all(),
        ]);
    }

    /**
     * Lists all classrooms with their course, instructor, and member count.
     *
     * No database records are written.
     *
     * @return Response Inertia response rendering `Admin/Classrooms` with payload key `classrooms`. Each classroom contains id, name, course, instructor, members, and created_at.
     */
    public function classrooms(): Response
    {
        $this->authorize('viewAdminConsole', User::class);

        return Inertia::render('Admin/Classrooms', [
            'classrooms' => Classroom::query()
                ->with(['instructor:id,name', 'course:id,title'])
                ->withCount('memberships')
                ->orderByDesc('id')
                ->get()
                ->map(static fn (Classroom $classroom): array => [
                    'id' => (int) $classroom->getKey(),
                    'name' => $classroom->name,
                    'course' => $classroom->course?->title,
                    'instructor' => $classroom->instructor?->name,
                    'members' => (int) $classroom->memberships_count,
                    'created_at' => $classroom->created_at?->toDateString(),
                ])
                ->values()
                ->all(),
        ]);
    }
}
