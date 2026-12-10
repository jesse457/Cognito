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
| Courses are self-paced and require enrollment. Classes are the live layer:
| joining with a key also enrolls the student in the linked course.
|
*/

Route::get('/', [HomeController::class, 'index'])->name('home');

// Self-paced courses: catalogue, enrollment, payment, lessons and assessments.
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

// Class assignments: the list, one assignment, the submission and its file.
Route::get('assignments', [AssignmentController::class, 'index'])->name('assignments.index');
Route::get('assignments/{assignment}', [AssignmentController::class, 'show'])
    ->whereNumber('assignment')
    ->name('assignments.show');
Route::get('assignments/{assignment}/brief', [AssignmentController::class, 'brief'])
    ->whereNumber('assignment')
    ->name('assignments.brief');
Route::post('assignments/{assignment}/submit', [AssignmentController::class, 'submit'])
    ->whereNumber('assignment')
    ->name('assignments.submit');
Route::get('assignments/{assignment}/file', [AssignmentController::class, 'file'])
    ->whereNumber('assignment')
    ->name('assignments.file');

Route::get('classes', [ClassroomController::class, 'index'])->name('classes.index');
Route::get('classes/{classroom}', [ClassroomController::class, 'show'])
    ->whereNumber('classroom')
    ->name('classes.show');

Route::get('attendance', [AttendanceController::class, 'index'])->name('attendance.index');
Route::get('materials', [MaterialController::class, 'index'])->name('materials.index');

// Workspace assistant across enrolled courses (the lesson tutor stays per-lesson).
Route::get('assistant', [AssistantController::class, 'index'])->name('assistant.index');
Route::post('assistant/chat', [AssistantController::class, 'store'])->middleware('throttle:20,1')->name('assistant.chat');
