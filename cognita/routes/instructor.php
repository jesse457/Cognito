<?php

declare(strict_types=1);

use App\Http\Controllers\Instructor\AssignmentController;
use App\Http\Controllers\Instructor\AssistantController;
use App\Http\Controllers\Instructor\AttendanceController;
use App\Http\Controllers\Instructor\AttendanceExportController;
use App\Http\Controllers\Instructor\ClassroomController;
use App\Http\Controllers\Instructor\CourseController;
use App\Http\Controllers\Instructor\CourseMaterialController;
use App\Http\Controllers\Instructor\CurriculumController;
use App\Http\Controllers\Instructor\DashboardController;
use App\Http\Controllers\Instructor\LessonAssessmentController;
use App\Http\Controllers\Instructor\MaterialController;
use App\Http\Controllers\Instructor\PaymentController;
use App\Http\Controllers\Instructor\PayoutController;
use App\Http\Controllers\Instructor\SectionQuestionController;
use App\Http\Controllers\Instructor\StudentController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Instructor routes (prefix: /instructor, middleware: auth + role:instructor)
|--------------------------------------------------------------------------
| These routes manage instructor courses, classes, assignments, payouts,
| and attendance. Each class has one live group call and one board.
|
*/

Route::get('/', DashboardController::class)->name('dashboard');

// This assistant drafts answers from the instructor's own courses.
Route::get('assistant', [AssistantController::class, 'index'])->name('assistant.index');
Route::post('assistant/chat', [AssistantController::class, 'store'])->middleware('throttle:20,1')->name('assistant.chat');

// These routes list payouts and handle withdrawals and Stripe onboarding.
Route::get('payouts', [PayoutController::class, 'index'])->name('payouts');
Route::post('payouts/withdraw', [PayoutController::class, 'withdraw'])->name('payouts.withdraw');
Route::post('payouts/onboarding', [PayoutController::class, 'onboarding'])->name('payouts.onboarding');

// These routes list, create, edit, reorder, and delete courses.
Route::get('courses', [CourseController::class, 'index'])->name('courses.index');
Route::post('courses', [CourseController::class, 'store'])->name('courses.store');
Route::get('courses/{course}/edit', [CurriculumController::class, 'edit'])->whereNumber('course')->name('courses.edit');
Route::get('courses/{course}', [CurriculumController::class, 'show'])->whereNumber('course')->name('courses.show');
Route::patch('courses/{course}', [CourseController::class, 'update'])->whereNumber('course')->name('courses.update');
Route::post('courses/{course}/reorder', [CurriculumController::class, 'reorder'])->whereNumber('course')->name('courses.reorder');
Route::delete('courses/{course}', [CourseController::class, 'destroy'])->whereNumber('course')->name('courses.destroy');

// These routes manage course sections, lessons, assessments, and course
// files.
Route::post('courses/{course}/sections', [CurriculumController::class, 'storeSection'])
    ->whereNumber('course')
    ->name('courses.sections.store');
Route::patch('sections/{section}', [CurriculumController::class, 'updateSection'])
    ->whereNumber('section')
    ->name('sections.update');
Route::delete('sections/{section}', [CurriculumController::class, 'destroySection'])
    ->whereNumber('section')
    ->name('sections.destroy');
Route::post('sections/{section}/questions/generate', [SectionQuestionController::class, 'generate'])
    ->whereNumber('section')
    ->middleware('throttle:10,1')
    ->name('sections.questions.generate');
Route::post('sections/{section}/questions', [SectionQuestionController::class, 'store'])
    ->whereNumber('section')
    ->middleware('throttle:30,1')
    ->name('sections.questions.store');
Route::post('sections/{section}/lessons', [CurriculumController::class, 'storeLesson'])
    ->whereNumber('section')
    ->name('sections.lessons.store');
Route::patch('lessons/{lesson}', [CurriculumController::class, 'updateLesson'])
    ->whereNumber('lesson')
    ->name('lessons.update');
Route::delete('lessons/{lesson}', [CurriculumController::class, 'destroyLesson'])
    ->whereNumber('lesson')
    ->name('lessons.destroy');
Route::post('lessons/{lesson}/assessment', [LessonAssessmentController::class, 'store'])
    ->whereNumber('lesson')
    ->name('lessons.assessment.store');
Route::post('courses/{course}/lessons/{lesson}/editor-image', [CourseMaterialController::class, 'storeEditorImage'])
    ->whereNumber(['course', 'lesson'])
    ->middleware('throttle:30,1')
    ->name('courses.lessons.editor-image');
Route::post('courses/{course}/materials', [CourseMaterialController::class, 'store'])
    ->whereNumber('course')
    ->name('courses.materials.store');
Route::delete('courses/{course}/materials/{material}', [CourseMaterialController::class, 'destroy'])
    ->whereNumber(['course', 'material'])
    ->name('courses.materials.destroy');

// These routes manage class assignments and assignment submissions.
Route::get('assignments', [AssignmentController::class, 'index'])->name('assignments.index');
Route::post('assignments', [AssignmentController::class, 'store'])->name('assignments.store');
Route::get('assignments/{assignment}', [AssignmentController::class, 'show'])
    ->whereNumber('assignment')
    ->name('assignments.show');
Route::get('assignments/{assignment}/brief', [AssignmentController::class, 'brief'])
    ->whereNumber('assignment')
    ->name('assignments.brief');
Route::get('assignments/{assignment}/documents/{document}', [AssignmentController::class, 'document'])
    ->whereNumber(['assignment', 'document'])
    ->name('assignments.documents.show');
Route::patch('assignments/{assignment}', [AssignmentController::class, 'update'])
    ->whereNumber('assignment')
    ->name('assignments.update');
Route::delete('assignments/{assignment}', [AssignmentController::class, 'destroy'])
    ->whereNumber('assignment')
    ->name('assignments.destroy');
Route::get('assignments/{assignment}/submissions/{submission}/file', [AssignmentController::class, 'file'])
    ->whereNumber(['assignment', 'submission'])
    ->name('assignments.submissions.file');
Route::get('assignments/{assignment}/submissions/{submission}/documents/{document}', [AssignmentController::class, 'submissionDocument'])
    ->whereNumber(['assignment', 'submission', 'document'])
    ->name('assignments.submissions.documents.show');
Route::patch('assignments/{assignment}/submissions/{submission}', [AssignmentController::class, 'grade'])
    ->whereNumber(['assignment', 'submission'])
    ->name('assignments.submissions.grade');

// These routes list, create, show, update, and delete classes.
Route::get('classes', [ClassroomController::class, 'index'])->name('classes.index');
Route::post('classes', [ClassroomController::class, 'store'])->name('classes.store');
Route::get('classes/{classroom}', [ClassroomController::class, 'show'])
    ->whereNumber('classroom')
    ->name('classes.show');

// These routes list students and attendance across all classes. The
// routes after this comment manage individual classes.
Route::get('students', [StudentController::class, 'index'])->name('students.index');
Route::get('attendance', [AttendanceController::class, 'index'])->name('attendance.index');
Route::patch('classes/{classroom}', [ClassroomController::class, 'update'])
    ->whereNumber('classroom')
    ->name('classes.update');
Route::delete('classes/{classroom}', [ClassroomController::class, 'destroy'])
    ->whereNumber('classroom')
    ->name('classes.destroy');
Route::post('classes/{classroom}/materials', [MaterialController::class, 'store'])
    ->whereNumber('classroom')
    ->name('classes.materials.store');
Route::delete('classes/{classroom}/materials/{document}', [MaterialController::class, 'destroy'])
    ->whereNumber(['classroom', 'document'])
    ->name('classes.materials.destroy');
Route::post('classes/{classroom}/key', [ClassroomController::class, 'rotateKey'])
    ->whereNumber('classroom')
    ->name('classes.key');
Route::patch('classes/{classroom}/students/{student}/drawing', [ClassroomController::class, 'updateDrawing'])
    ->whereNumber(['classroom', 'student'])
    ->name('classes.students.drawing');

// This route confirms student payment for a paid course. Confirmed
// payment allows access to the live class room.
Route::patch('classes/{classroom}/students/{student}/payment', [PaymentController::class, 'update'])
    ->whereNumber(['classroom', 'student'])
    ->name('classes.students.payment');
// These routes show attendance for one class on one day. The export route
// downloads the register as a spreadsheet or PDF file.
Route::get('classes/{classroom}/attendance', [AttendanceController::class, 'show'])
    ->whereNumber('classroom')
    ->name('classes.attendance');

Route::get('classes/{classroom}/attendance/export/{format}', AttendanceExportController::class)
    ->whereNumber('classroom')
    ->whereIn('format', ['xlsx', 'pdf'])
    ->name('classes.attendance.export');
