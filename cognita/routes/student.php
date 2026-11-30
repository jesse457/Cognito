<?php

declare(strict_types=1);

use App\Http\Controllers\CourseAssessmentController;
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
| Student routes (prefix: /my-classes, middleware: auth + role:student)
|--------------------------------------------------------------------------
| The home page is the class list plus the key form. Joining itself is handled
| by the public JoinController so the same key form works before and after
| sign-in. The remaining pages are read-only views of the same membership:
| every class, the attendance the call recorded, and the PDFs the class keeps.
|
*/

Route::get('/', [HomeController::class, 'index'])->name('home');

// Self-paced courses: outline, lessons and progress.
Route::get('courses', [CourseController::class, 'index'])->name('courses.index');
Route::get('courses/{course}', [CourseController::class, 'show'])
    ->whereNumber('course')
    ->name('courses.show');
Route::get('lessons/{lesson}', [CourseController::class, 'lesson'])
    ->whereNumber('lesson')
    ->name('lessons.show');
Route::post('lessons/{lesson}/progress', [CourseController::class, 'progress'])
    ->whereNumber('lesson')
    ->name('lessons.progress');
Route::post('lessons/{lesson}/tutor', [StudyAssistantController::class, 'store'])
    ->whereNumber('lesson')
    ->middleware('throttle:20,1')
    ->name('lessons.tutor');

Route::get('courses/{course}/assessment', [CourseAssessmentController::class, 'show'])
    ->whereNumber('course')
    ->name('assessment.show');
Route::post('courses/{course}/assessment', [CourseAssessmentController::class, 'submit'])
    ->whereNumber('course')
    ->middleware('throttle:10,1')
    ->name('assessment.submit');
Route::post('courses/{course}/assessment/retake', [CourseAssessmentController::class, 'retake'])
    ->whereNumber('course')
    ->middleware('throttle:5,1')
    ->name('assessment.retake');

// The course page's payment button opens the payment page for this student's
// class, joining the course's class first when they have not joined one yet.
Route::post('courses/{course}/payment', [PaymentController::class, 'startCourse'])
    ->whereNumber('course')
    ->name('course.payment.start');

Route::get('classes', [ClassroomController::class, 'index'])->name('classes.index');
Route::get('classes/{classroom}', [ClassroomController::class, 'show'])
    ->whereNumber('classroom')
    ->name('classes.show');

// A paid class has one checkout page for every way a student can pay.
Route::get('classes/{classroom}/payment', [PaymentController::class, 'show'])
    ->whereNumber('classroom')
    ->name('payment.show');

// Paid courses: Stripe collects the card payment. The manual notice stays
// available for bank transfers the instructor confirms themselves.
Route::post('classes/{classroom}/checkout', [PaymentController::class, 'checkout'])
    ->whereNumber('classroom')
    ->middleware('throttle:10,1')
    ->name('payment.checkout');
Route::post('classes/{classroom}/payment', [PaymentController::class, 'store'])
    ->whereNumber('classroom')
    ->name('payment.store');

Route::get('attendance', [AttendanceController::class, 'index'])->name('attendance.index');
Route::get('materials', [MaterialController::class, 'index'])->name('materials.index');
