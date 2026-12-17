<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\UpdateAvatarRequest;
use App\Http\Requests\UpdatePasswordRequest;
use App\Http\Requests\UpdateProfileRequest;
use App\Models\Assignment;
use App\Models\Classroom;
use App\Models\ClassroomMembership;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use App\Support\MediaDisk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Shows and updates the signed-in user's profile.
 *
 * The profile page is the user's own account home: personal details, photo,
 * password, and role-aware totals. Anyone signed in may edit only their own
 * account.
 */
class ProfileController extends Controller
{
    /**
     * Shows the signed-in user profile and account totals.
     *
     * No database records are written.
     *
     * @param  Request  $request  Current request.
     * @return Response Inertia response rendering `Profile/Show` with payload keys `user` and `totals`. `user` contains id, name, email, bio, role, role_label, status, status_label, initials, avatar_url, email_verified, and member_since. `totals` contains role-aware counts.
     */
    public function show(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $isAdmin = $user->isAdmin();
        $isInstructor = $user->isInstructor();

        $classes = match (true) {
            $isAdmin => Classroom::query()->count(),
            $isInstructor => Classroom::query()->where('instructor_id', $user->getKey())->count(),
            default => Classroom::query()->whereHas('memberships', fn ($query) => $query->where('student_id', $user->getKey()))->count(),
        };

        return Inertia::render('Profile/Show', [
            'user' => [
                'id' => (int) $user->getKey(),
                'name' => $user->name,
                'email' => $user->email,
                'bio' => $user->bio,
                'role' => $user->role?->value ?? 'student',
                'role_label' => $user->role?->label() ?? 'Student',
                'status' => $user->status?->value ?? 'active',
                'status_label' => $user->status?->label() ?? 'Active',
                'initials' => $user->initials(),
                'avatar_url' => $user->avatarUrl(),
                'email_verified' => $user->email_verified_at !== null,
                'member_since' => $user->created_at?->format('F Y'),
            ],
            'totals' => [
                'courses_teaching' => Course::query()->where('instructor_id', $user->getKey())->count(),
                'courses_studying' => Enrollment::query()
                    ->where('student_id', $user->getKey())
                    ->count(),
                'classes' => $classes,
                'students' => $isInstructor
                    ? ClassroomMembership::query()
                        ->whereHas('classroom', fn ($query) => $query->where('instructor_id', $user->getKey()))
                        ->distinct()
                        ->count('student_id')
                    : 0,
                'assignments' => $user->isStudent()
                    ? Assignment::query()
                        ->visibleToStudent($user)
                        ->whereDoesntHave('submissions', fn ($query) => $query->where('student_id', $user->getKey()))
                        ->count()
                    : 0,
                'people' => $isAdmin ? User::query()->count() : 0,
                'courses' => $isAdmin ? Course::query()->count() : 0,
            ],
        ]);
    }

    /**
     * Saves the signed-in user's name, email address, and bio.
     *
     * @param  UpdateProfileRequest  $request  Validated profile fields.
     * @return RedirectResponse Redirect back with a success flash message.
     */
    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $user->fill($request->safe()->only(['name', 'email', 'bio']))->save();

        return back()->with('success', 'Your profile has been updated.');
    }

    /**
     * Replaces the signed-in user's password after checking the current one.
     *
     * @param  UpdatePasswordRequest  $request  Validated current and new password.
     * @return RedirectResponse Redirect back with a success flash message.
     */
    public function updatePassword(UpdatePasswordRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $user->forceFill(['password' => $request->validated('password')])->save();

        return back()->with('success', 'Your password has been changed.');
    }

    /**
     * Stores a new profile photo and points the account at it.
     *
     * The new file is written before the old one is deleted, so a failed
     * upload leaves the existing photo in place.
     *
     * @param  UpdateAvatarRequest  $request  Validated uploaded photo.
     * @return RedirectResponse Redirect back with a success or error flash message.
     */
    public function updateAvatar(UpdateAvatarRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $file = $request->file('avatar');

        if ($file === null) {
            return back()->with('error', 'Please choose a photo to upload.');
        }

        $disk = MediaDisk::name();
        $path = $file->store('avatars/'.$user->getKey(), $disk);

        if ($path === false) {
            return back()->with('error', 'The photo could not be saved. Please try again.');
        }

        $this->deleteAvatarFile($user);

        $user->forceFill([
            'avatar_path' => $path,
            'avatar_disk' => $disk,
        ])->save();

        return back()->with('success', 'Your profile photo has been updated.');
    }

    /**
     * Removes the signed-in user's profile photo.
     *
     * @param  Request  $request  Current request.
     * @return RedirectResponse Redirect back with a success flash message.
     */
    public function destroyAvatar(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->deleteAvatarFile($user);

        $user->forceFill([
            'avatar_path' => null,
            'avatar_disk' => null,
        ])->save();

        return back()->with('success', 'Your profile photo has been removed.');
    }

    /**
     * Streams a user's profile photo to a signed-in visitor.
     *
     * The photo is served from the media disk through the application so the
     * storage bucket can stay private. Browsers may cache the response for a
     * day because the URL contains a version for each stored file.
     *
     * @param  User  $user  The user whose photo is shown.
     * @return StreamedResponse The image stream.
     */
    public function avatar(User $user): StreamedResponse
    {
        abort_unless($user->hasAvatar(), 404);

        $disk = MediaDisk::of($user->avatar_disk);

        abort_unless($disk->exists((string) $user->avatar_path), 404);

        return $disk->response((string) $user->avatar_path, null, [
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Deletes the stored photo file for a user, when one exists. */
    private function deleteAvatarFile(User $user): void
    {
        if (! $user->hasAvatar()) {
            return;
        }

        MediaDisk::of($user->avatar_disk)->delete((string) $user->avatar_path);
    }
}
