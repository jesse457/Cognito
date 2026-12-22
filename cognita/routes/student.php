<?php

declare(strict_types=1);

use App\Http\Controllers\Student\AssignmentController;
use App\Http\Controllers\Student\AssistantController;
use App\Http\Controllers\Student\AttendanceController;
use App\Http\Controllers\Student\ClassroomController;
use App\Http\Controllers\Student\CourseController;
use App\Http\Controllers\Student\HomeController;
use App\Http\Controllers\Student\MaterialController;
use App\Http\Controllers\Student\PaymentController;
use App\Http\Controllers\StudyAssistantController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Student routes (prefix: /student, middleware: auth + role:student)
|--------------------------------------------------------------------------
| Course routes require enrollment and are completed at the student's own
| pace. Joining a class with a key also enrolls the student in the linked
| course.
|
*/

Route::get('/', [HomeController::class, 'index'])->name('home');

// These routes list courses and enroll students. They also handle course
// payment, lessons, assessments, and the lesson tutor.
Route::get('courses', [CourseController::class, 'index'])->name('courses.index');
Route::get('courses/{course}', [CourseController::class, 'show'])
    ->whereNumber('course')
    ->name('courses.show');
Route::post('courses/{course}/enroll', [CourseController::class, 'enroll'])
    ->whereNumber('course')
    ->name('courses.enroll');

Route::get('courses/{course}/payment', [PaymentController::class, 'show'])
    ->whereNumber('course')
    ->name('payment.show');
Route::post('courses/{course}/payment', [PaymentController::class, 'store'])
    ->whereNumber('course')
    ->name('payment.store');
Route::post('courses/{course}/checkout', [PaymentController::class, 'checkout'])
    ->whereNumber('course')
    ->middleware('throttle:10,1')
    ->name('payment.checkout');

Route::get('lessons/{lesson}', [CourseController::class, 'lesson'])
    ->whereNumber('lesson')
    ->name('lessons.show');
Route::get('lessons/{lesson}/assessment', [CourseController::class, 'assessment'])
    ->whereNumber('lesson')
    ->name('lessons.assessment.show');
Route::post('lessons/{lesson}/assessment', [CourseController::class, 'submitAssessment'])
    ->whereNumber('lesson')
    ->middleware('throttle:20,1')
    ->name('lessons.assessment.submit');
Route::post('lessons/{lesson}/tutor', [StudyAssistantController::class, 'store'])
    ->whereNumber('lesson')
    ->middleware('throttle:20,1')
    ->name('lessons.tutor');

// These routes list assignments, show one assignment, submit work, and
// download assignment files.
Route::get('assignments', [AssignmentController::class, 'index'])->name('assignments.index');
Route::get('assignments/{assignment}', [AssignmentController::class, 'show'])
    ->whereNumber('assignment')
    ->name('assignments.show');
Route::get('assignments/{assignment}/brief', [AssignmentController::class, 'brief'])
    ->whereNumber('assignment')
    ->name('assignments.brief');
Route::get('assignments/{assignment}/documents/{document}', [AssignmentController::class, 'document'])
    ->whereNumber(['assignment', 'document'])
    ->name('assignments.documents.show');
Route::post('assignments/{assignment}/submit', [AssignmentController::class, 'submit'])
    ->whereNumber('assignment')
    ->name('assignments.submit');
Route::get('assignments/{assignment}/file', [AssignmentController::class, 'file'])
    ->whereNumber('assignment')
    ->name('assignments.file');
Route::get('assignments/{assignment}/submission/documents/{document}', [AssignmentController::class, 'submissionDocument'])
    ->whereNumber(['assignment', 'document'])
    ->name('assignments.submission.documents.show');

Route::get('classes', [ClassroomController::class, 'index'])->name('classes.index');
Route::get('classes/{classroom}', [ClassroomController::class, 'show'])
    ->whereNumber('classroom')
    ->name('classes.show');

Route::get('attendance', [AttendanceController::class, 'index'])->name('attendance.index');
Route::get('materials', [MaterialController::class, 'index'])->name('materials.index');

// This assistant answers questions across enrolled courses. The lesson
// tutor is separate and works within one lesson.
Route::get('assistant', [AssistantController::class, 'index'])->name('assistant.index');
Route::post('assistant/chat', [AssistantController::class, 'store'])->middleware('throttle:20,1')->name('assistant.chat');
