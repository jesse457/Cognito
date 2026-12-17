<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BoardController;
use App\Http\Controllers\BoardDocumentController;
use App\Http\Controllers\CallAttendanceController;
use App\Http\Controllers\CallModerationController;
use App\Http\Controllers\CallSessionController;
use App\Http\Controllers\CourseMaterialController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\JoinController;
use App\Http\Controllers\LiveCallController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PollController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\WelcomeController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web routes
|--------------------------------------------------------------------------
|
| These routes define the public pages, sign-in pages, live call routes,
| and the three role based route groups.
|
| Admin routes at /admin manage accounts and review content. Instructor
| routes at /instructor manage courses, classes, and payouts. Student
| routes at /student study courses and join classes with a key. The live
| call and shared board routes are shared by the instructor and the
| students of a class.
|
*/

// These routes are public and do not require sign-in.
Route::get('/', WelcomeController::class)->name('welcome');

// A student can submit a class join code before signing in. The code is
// stored and applied after the student account is created or signed in.
Route::post('join', [JoinController::class, 'store'])->middleware('throttle:20,1')->name('join.store');

// Stripe sends payment notifications to this webhook route. No user is
// signed in for this route. Requests are authenticated by the Stripe
// signature.
Route::post('webhooks/stripe', StripeWebhookController::class)->name('webhooks.stripe');

Route::middleware('guest')->group(function (): void {
    Route::get('login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::get('register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:10,1');

    // These routes use the framework password broker. The broker stores an
    // expiring token for the email address and verifies it before the new
    // password is saved. Invited instructors set their first password here.
    Route::get('forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:6,1')->name('password.email');
    Route::get('reset-password/{token}', [PasswordResetController::class, 'reset'])->name('password.reset');
    Route::post('reset-password', [PasswordResetController::class, 'store'])->middleware('throttle:6,1')->name('password.store');
});

// These routes require a signed-in user.
Route::middleware('auth')->group(function (): void {
    Route::post('logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::get('profile', [ProfileController::class, 'show'])->name('profile');
    Route::patch('profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('profile/password', [ProfileController::class, 'updatePassword'])
        ->middleware('throttle:6,1')
        ->name('profile.password');
    Route::post('profile/avatar', [ProfileController::class, 'updateAvatar'])
        ->middleware('throttle:10,1')
        ->name('profile.avatar');
    Route::delete('profile/avatar', [ProfileController::class, 'destroyAvatar'])
        ->middleware('throttle:10,1')
        ->name('profile.avatar.destroy');

    // Profile photos are served through the application so the media bucket
    // can stay private. Any signed-in user may see another user's photo.
    Route::get('avatars/{user}', [ProfileController::class, 'avatar'])
        ->whereNumber('user')
        ->name('avatars.show');
    Route::patch('profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('profile/password', [ProfileController::class, 'updatePassword'])
        ->middleware('throttle:6,1')
        ->name('profile.password');
    Route::post('profile/avatar', [ProfileController::class, 'updateAvatar'])
        ->middleware('throttle:10,1')
        ->name('profile.avatar');
    Route::delete('profile/avatar', [ProfileController::class, 'destroyAvatar'])
        ->middleware('throttle:10,1')
        ->name('profile.avatar.destroy');
    Route::get('avatars/{user}', [ProfileController::class, 'avatar'])
        ->whereNumber('user')
        ->name('avatars.show');

    // These routes feed the dashboard notification bell. The panel lists the
    // stored copies of the alerts that are also broadcast over Reverb.
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.readAll');
    Route::post('notifications/{id}/read', [NotificationController::class, 'read'])->whereUuid('id')->name('notifications.read');

    // This route serves a private course file. Access is checked against
    // the course audience policy.
    Route::get('course-materials/{material}', [CourseMaterialController::class, 'show'])
        ->whereNumber('material')
        ->name('course-materials.show');

    // These routes display the live group call for a class and issue call
    // tokens. The instructor hosts the call. Enrolled students can join.
    Route::get('classes/{classroom}/call', [LiveCallController::class, 'show'])
        ->whereNumber('classroom')
        ->name('call.show');

    Route::post('classes/{classroom}/call/token', [LiveCallController::class, 'token'])
        ->whereNumber('classroom')
        ->middleware('throttle:30,1')
        ->name('call.token');

    // This route records the school identifier a student must supply before
    // entering a session when the instructor requires one.
    Route::post('classes/{classroom}/call/school-id', [LiveCallController::class, 'schoolId'])
        ->whereNumber('classroom')
        ->middleware('throttle:20,1')
        ->name('call.school-id');

    // This route returns a connection health report for the requesting
    // user's address. It is shown when joining a call fails.
    Route::get('classes/{classroom}/call/doctor', [LiveCallController::class, 'doctor'])
        ->whereNumber('classroom')
        ->middleware('throttle:20,1')
        ->name('call.doctor');

    // These routes keep a call session active while the call is open,
    // record when a participant leaves, and let the host restart the
    // board.
    Route::post('classes/{classroom}/call/session/touch', [CallSessionController::class, 'touch'])
        ->whereNumber('classroom')
        ->middleware('throttle:240,1')
        ->name('call.session.touch');

    Route::post('classes/{classroom}/call/session/leave', [CallSessionController::class, 'leave'])
        ->whereNumber('classroom')
        ->middleware('throttle:60,1')
        ->name('call.session.leave');

    Route::post('classes/{classroom}/call/session/restart', [CallSessionController::class, 'restart'])
        ->whereNumber('classroom')
        ->middleware('throttle:30,1')
        ->name('call.session.restart');

    // Only the instructor can end a class session with this route. No other
    // route closes a session.
    Route::post('classes/{classroom}/call/session/end', [CallSessionController::class, 'end'])
        ->whereNumber('classroom')
        ->middleware('throttle:30,1')
        ->name('call.session.end');

    // Only the instructor can schedule or start a session. Students can
    // enter a started session and wait for it.
    Route::post('classes/{classroom}/call/session/schedule', [CallSessionController::class, 'schedule'])
        ->whereNumber('classroom')
        ->middleware('throttle:30,1')
        ->name('call.session.schedule');

    Route::post('classes/{classroom}/call/session/start', [CallSessionController::class, 'start'])
        ->whereNumber('classroom')
        ->middleware('throttle:30,1')
        ->name('call.session.start');

    // These routes manage polls for one open class session. Polls, answers,
    // and results are removed from the room when the class ends.
    Route::get('classes/{classroom}/call/polls', [PollController::class, 'index'])
        ->whereNumber('classroom')
        ->middleware('throttle:240,1')
        ->name('call.polls.index');

    Route::post('classes/{classroom}/call/polls', [PollController::class, 'store'])
        ->whereNumber('classroom')
        ->middleware('throttle:30,1')
        ->name('call.polls.store');

    Route::post('classes/{classroom}/call/polls/{poll}/respond', [PollController::class, 'respond'])
        ->whereNumber(['classroom', 'poll'])
        ->middleware('throttle:60,1')
        ->name('call.polls.respond');

    Route::post('classes/{classroom}/call/polls/{poll}/close', [PollController::class, 'close'])
        ->whereNumber(['classroom', 'poll'])
        ->middleware('throttle:30,1')
        ->name('call.polls.close');

    // These routes record automatic attendance heartbeats. They also record
    // a participant leaving and let the instructor remove a participant
    // from the call.
    Route::post('classes/{classroom}/call/attendance/{attendance}/ping', [CallAttendanceController::class, 'ping'])
        ->whereNumber(['classroom', 'attendance'])
        ->middleware('throttle:120,1')
        ->name('call.attendance.ping');

    Route::post('classes/{classroom}/call/attendance/{attendance}/leave', [CallAttendanceController::class, 'leave'])
        ->whereNumber(['classroom', 'attendance'])
        ->middleware('throttle:30,1')
        ->name('call.attendance.leave');

    Route::post('classes/{classroom}/call/participants/{identity}/remove', [CallModerationController::class, 'remove'])
        ->whereNumber('classroom')
        ->where('identity', '[A-Za-z0-9-]+')
        ->middleware('throttle:30,1')
        ->name('call.participants.remove');

    // This route changes a participant's live microphone permission for the
    // current call only. The permission is not saved to the database and
    // does not carry into later calls.
    Route::post('classes/{classroom}/call/participants/{identity}/permission', [CallModerationController::class, 'permission'])
        ->whereNumber('classroom')
        ->where('identity', '[A-Za-z0-9-]+')
        ->middleware('throttle:60,1')
        ->name('call.participants.permission');

    // These routes record board strokes for the current call room and
    // update the shared class board.
    Route::post('classes/{classroom}/call/board/strokes', [BoardController::class, 'recordStroke'])
        ->whereNumber('classroom')
        ->middleware('throttle:240,1')
        ->name('call.board.strokes');

    Route::patch('classes/{classroom}/board', [BoardController::class, 'update'])
        ->whereNumber('classroom')
        ->middleware('throttle:240,1')
        ->name('board.update');

    // These routes manage the class PDF library. Uploaded documents remain
    // attached to the class and can be shown on the board again without
    // uploading them again.
    Route::post('classes/{classroom}/board/document', [BoardDocumentController::class, 'store'])
        ->whereNumber('classroom')
        ->name('board.document.store');

    Route::delete('classes/{classroom}/board/document', [BoardDocumentController::class, 'destroy'])
        ->whereNumber('classroom')
        ->name('board.document.destroy');

    Route::post('classes/{classroom}/board/documents/{document}/present', [BoardDocumentController::class, 'present'])
        ->whereNumber(['classroom', 'document'])
        ->name('board.documents.present');

    Route::get('classes/{classroom}/board/documents/{document}', [BoardDocumentController::class, 'show'])
        ->whereNumber(['classroom', 'document'])
        ->name('board.documents.show');

    // This route returns the PDF document currently shown on the board. It
    // supports older links and bookmarks.
    Route::get('classes/{classroom}/board/document', [BoardDocumentController::class, 'current'])
        ->whereNumber('classroom')
        ->name('board.document');
});

// These routes redirect older bookmark URLs to the current role based
// URLs.
foreach (['my-classes' => 'student', 'learn' => 'student', 'teach' => 'instructor'] as $old => $new) {
    Route::get($old.'/{path?}', function (?string $path = null) use ($new) {
        $suffix = $path === null || $path === '' ? '' : '/'.$path;
        $query = request()->getQueryString();

        return redirect('/'.$new.$suffix.($query === null ? '' : '?'.$query), 301);
    })->where('path', '.*')->name('legacy.'.$old);
}

// These routes load the student, instructor, and admin route files with
// authentication and role middleware.
Route::middleware(['auth', 'role:student'])
    ->prefix('student')
    ->name('student.')
    ->group(base_path('routes/student.php'));

Route::middleware(['auth', 'role:instructor'])
    ->prefix('instructor')
    ->name('instructor.')
    ->group(base_path('routes/instructor.php'));

Route::middleware(['auth', 'role:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(base_path('routes/admin.php'));
