<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Classroom;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Shows the signed-in user profile and account totals.
 */
class ProfileController extends Controller
{
    /**
     * Shows the signed-in user profile and account totals.
     *
     * No database records are written.
     *
     * @param  Request  $request  Current request.
     * @return Response Inertia response rendering `Profile/Show` with payload keys `user` and `totals`. `user` contains id, name, email, role, role_label, status, initials, and member_since. `totals` contains courses_teaching, courses_studying, and classes.
     */
    public function show(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('Profile/Show', [
            'user' => [
                'id' => (int) $user->getKey(),
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role?->value ?? 'student',
                'role_label' => $user->role?->label() ?? 'Student',
                'status' => $user->status?->value ?? 'active',
                'initials' => $user->initials(),
                'member_since' => $user->created_at?->toDateString(),
            ],
            'totals' => [
                'courses_teaching' => Course::query()->where('instructor_id', $user->getKey())->count(),
                'courses_studying' => Enrollment::query()
                    ->where('student_id', $user->getKey())
                    ->count(),
                'classes' => $user->isInstructor()
                    ? Classroom::query()->where('instructor_id', $user->getKey())->count()
                    : Classroom::query()->whereHas('memberships', fn ($query) => $query->where('student_id', $user->getKey()))->count(),
            ],
        ]);
    }
}
