<?php

declare(strict_types=1);

namespace App\Http\Controllers\Student;

use App\Enums\CourseStatus;
use App\Enums\LessonProgressStatus;
use App\Enums\LessonStatus;
use App\Enums\LiveSessionStatus;
use App\Http\Controllers\Controller;
use App\Models\AssessmentAttempt;
use App\Models\CallSession;
use App\Models\Course;
use App\Models\CourseMaterial;
use App\Models\Lesson;
use App\Models\LessonAssessment;
use App\Models\LessonProgress;
use App\Models\User;
use App\Services\CourseAccess;
use App\Services\CourseEnrollmentService;
use App\Services\CoursePayments;
use App\Services\LessonAssessmentService;
use App\Services\LessonCompletion;
use App\Support\LessonText;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/** The self-paced side of a student's courses: catalogue, outline and lessons. */
class CourseController extends Controller
{
    public function __construct(
        private CourseAccess $access,
        private CourseEnrollmentService $enrollments,
        private CoursePayments $payments,
        private LessonAssessmentService $assessments,
        private LessonCompletion $completion,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $student */
        $student = $request->user();

        $courses = Course::query()
            ->where('status', CourseStatus::Published)
            ->where(function ($query) use ($student): void {
                $query->where('is_private', false)
                    ->orWhereHas('enrollments', fn ($query) => $query->where('student_id', $student->getKey()));
            })
            ->with([
                'instructor:id,name',
                'sections.lessons' => fn ($query) => $query->where('status', LessonStatus::Published),
                'enrollments' => fn ($query) => $query->where('student_id', $student->getKey()),
            ])
            ->withCount(['sections', 'lessons'])
            ->orderBy('title')
            ->get();

        $progressRows = LessonProgress::query()
            ->where('user_id', $student->getKey())
            ->get(['lesson_id', 'status'])
            ->keyBy('lesson_id');

        $rows = $courses
            ->map(function (Course $course) use ($progressRows): array {
                $enrollment = $course->enrollments->first();
                $canAccess = $enrollment?->grantsAccess() ?? false;
                $lessons = $course->sections->flatMap->lessons;
                $completed = $lessons->filter(
                    fn (Lesson $lesson): bool => $progressRows->get($lesson->getKey())?->isCompleted() === true,
                )->count();
                $next = $canAccess
                    ? $lessons->first(fn (Lesson $lesson): bool => $progressRows->get($lesson->getKey())?->isCompleted() !== true)
                    : null;

                return [
                    'id' => (int) $course->getKey(),
                    'title' => $course->title,
                    'description' => $course->description,
                    'instructor' => $course->instructor?->name,
                    'sections_count' => (int) $course->sections_count,
                    'lessons_count' => (int) $course->lessons_count,
                    'is_private' => $course->is_private,
                    'is_paid' => $course->requiresPayment(),
                    'price_label' => $course->requiresPayment() ? $course->priceLabel() : null,
                    'enrolled' => $enrollment !== null,
                    'can_access' => $canAccess,
                    'payment_status' => $enrollment?->payment_status->value,
                    'payment_label' => $enrollment?->payment_status->label(),
                    'progress' => [
                        'completed' => $canAccess ? $completed : 0,
                        'total' => $lessons->count(),
                        'percent' => $canAccess && $lessons->count() > 0
                            ? (int) round($completed / $lessons->count() * 100)
                            : 0,
                    ],
                    'enroll_url' => $enrollment === null
                        ? route('student.courses.enroll', ['course' => $course->getKey()])
                        : null,
                    'payment_url' => $enrollment !== null && $course->requiresPayment() && ! $enrollment->isPaid()
                        ? route('student.payment.show', ['course' => $course->getKey()])
                        : null,
                    'continue_url' => $next !== null
                        ? route('student.lessons.show', ['lesson' => $next->getKey()])
                        : null,
                    'url' => route('student.courses.show', ['course' => $course->getKey()]),
                ];
            })
            ->values()
            ->all();

        return Inertia::render('Student/Courses', [
            'courses' => $rows,
            'explore' => array_values(array_filter(
                $rows,
                static fn (array $row): bool => ! $row['enrolled'],
            )),
            'mine' => array_values(array_filter(
                $rows,
                static fn (array $row): bool => $row['enrolled'],
            )),
        ]);
    }

    public function show(Request $request, Course $course): Response
    {
        $this->authorize('view', $course);

        /** @var User $student */
        $student = $request->user();

        $course->load([
            'instructor:id,name',
            'sections.lessons' => fn ($query) => $query->where('status', LessonStatus::Published),
            'enrollments' => fn ($query) => $query->where('student_id', $student->getKey()),
        ]);

        $enrollment = $course->enrollments->first();
        $canAccess = $enrollment?->grantsAccess() ?? false;
        $payment = $this->payments->stateFor($course, $student);

        $progressRows = LessonProgress::query()
            ->where('user_id', $student->getKey())
            ->whereIn('lesson_id', $course->sections->flatMap->lessons->pluck('id'))
            ->get()
            ->keyBy('lesson_id');

        $lessons = $course->sections->flatMap->lessons->values();
        $completed = $lessons->filter(
            fn (Lesson $lesson): bool => $progressRows->get($lesson->getKey())?->isCompleted() === true,
        )->count();
        $total = $lessons->count();
        $continueLesson = $canAccess
            ? $lessons->first(fn (Lesson $lesson): bool => $progressRows->get($lesson->getKey())?->isCompleted() !== true)
            : null;

        $sections = $this->outline($course, $progressRows, $canAccess);

        return Inertia::render('Student/Course', [
            'enrolled' => $enrollment !== null,
            'can_access' => $canAccess,
            'enroll_url' => $enrollment === null
                ? route('student.courses.enroll', ['course' => $course->getKey()])
                : null,
            'payment' => $payment,
            'course' => [
                'id' => (int) $course->getKey(),
                'title' => $course->title,
                'description' => $course->description,
                'instructor' => $course->instructor?->name,
                'is_private' => $course->is_private,
                'is_paid' => $course->requiresPayment(),
                'price_label' => $course->requiresPayment() ? $course->priceLabel() : null,
                'url' => route('student.courses.show', ['course' => $course->getKey()]),
            ],
            'progress' => [
                'completed' => $canAccess ? $completed : 0,
                'total' => $total,
                'percent' => $canAccess && $total > 0 ? (int) round($completed / $total * 100) : 0,
                'continue_url' => $continueLesson !== null
                    ? route('student.lessons.show', ['lesson' => $continueLesson->getKey()])
                    : null,
            ],
            'sections' => $sections,
            'sessions' => $canAccess ? $this->sessions($course) : [],
        ]);
    }

    public function enroll(Request $request, Course $course): RedirectResponse
    {
        $this->authorize('view', $course);

        /** @var User $student */
        $student = $request->user();

        abort_unless($course->isPublished(), 403, 'This course is not open for enrollment.');

        $enrollment = $this->enrollments->enroll($student, $course);

        if ($course->requiresPayment() && ! $enrollment->isPaid()) {
            return to_route('student.payment.show', ['course' => $course->getKey()])
                ->with('success', 'Enrollment created. Complete the payment to unlock the lessons.');
        }

        return to_route('student.courses.show', ['course' => $course->getKey()])
            ->with('success', 'You are enrolled. Start with the first lesson.');
    }

    public function lesson(Request $request, Lesson $lesson): Response
    {
        $this->authorize('view', $lesson);

        /** @var User $student */
        $student = $request->user();

        $lesson->load(['section.course', 'materials']);

        $course = $lesson->section?->course;
        abort_if($course === null, 404);

        abort_unless(
            $this->access->isUnlocked($student, $course, $lesson),
            403,
            'Finish the previous lesson before opening this one.',
        );

        $progress = $this->completion->viewed($student, $lesson);
        $assessment = $this->assessments->existingFor($lesson);

        if ($assessment === null) {
            $this->assessments->queueGeneration($lesson);
        }

        $ordered = $this->access->orderedLessons($course);
        $index = $ordered->search(fn (Lesson $item): bool => (int) $item->getKey() === (int) $lesson->getKey());
        $previous = $index !== false && $index > 0 ? $ordered->get($index - 1) : null;
        $next = $index !== false ? $ordered->get($index + 1) : null;

        if ($next !== null && ! $this->completion->completed($student, $lesson)) {
            $next = null;
        }

        $progressRows = LessonProgress::query()
            ->where('user_id', $student->getKey())
            ->whereIn('lesson_id', $ordered->pluck('id'))
            ->get()
            ->keyBy('lesson_id');

        return Inertia::render('Student/Lesson', [
            'lesson' => [
                'id' => (int) $lesson->getKey(),
                'title' => $lesson->title,
                'type' => $lesson->type->value,
                'type_label' => $lesson->type->label(),
                'content' => $lesson->content,
                'summary' => LessonText::summary($lesson->content, $lesson->title),
                'key_terms' => LessonText::keywords($lesson->content ?? '', 6),
                'video_url' => $lesson->video_url,
                'duration_minutes' => $lesson->duration_minutes,
                'section' => $lesson->section?->title,
                'course' => [
                    'id' => (int) $course->getKey(),
                    'title' => $course->title,
                    'url' => route('student.courses.show', ['course' => $course->getKey()]),
                ],
                'materials' => $this->materials($lesson->materials),
                'progress' => $progress->status->value,
                'completed' => $progress->isCompleted(),
                'completed_at' => $progress->completed_at?->toDateString(),
            ],
            'sections' => $this->outline($course, $progressRows, $this->access->canAccess($student, $course)),
            'course_progress' => $this->completion->courseProgress($student, $course),
            'assessment' => $this->assessmentSummary($assessment, $student),
            'tutor_url' => route('student.lessons.tutor', ['lesson' => $lesson->getKey()]),
            'previous' => $previous === null ? null : [
                'id' => (int) $previous->getKey(),
                'title' => $previous->title,
                'url' => route('student.lessons.show', ['lesson' => $previous->getKey()]),
            ],
            'next' => $next === null ? null : [
                'id' => (int) $next->getKey(),
                'title' => $next->title,
                'url' => route('student.lessons.show', ['lesson' => $next->getKey()]),
            ],
        ]);
    }

    public function assessment(Request $request, Lesson $lesson): Response
    {
        $this->authorize('view', $lesson);

        /** @var User $student */
        $student = $request->user();

        $lesson->load('section.course');
        $course = $lesson->section?->course;
        abort_if($course === null, 404);

        abort_unless(
            $this->access->isUnlocked($student, $course, $lesson),
            403,
            'Finish the previous lesson before taking this assessment.',
        );

        $assessment = $this->assessments->existingFor($lesson);

        if ($assessment === null) {
            $this->assessments->queueGeneration($lesson);
        }

        return Inertia::render('Student/Assessment', [
            'lesson' => [
                'id' => (int) $lesson->getKey(),
                'title' => $lesson->title,
                'url' => route('student.lessons.show', ['lesson' => $lesson->getKey()]),
            ],
            'course' => [
                'id' => (int) $course->getKey(),
                'title' => $course->title,
                'url' => route('student.courses.show', ['course' => $course->getKey()]),
            ],
            'assessment' => $assessment === null
                ? $this->preparingAssessment($lesson)
                : $this->presentAssessment($assessment, $assessment->latestAttemptFor($student)),
            'submit_url' => route('student.lessons.assessment.submit', ['lesson' => $lesson->getKey()]),
        ]);
    }

    public function submitAssessment(Request $request, Lesson $lesson): RedirectResponse
    {
        $this->authorize('view', $lesson);

        /** @var User $student */
        $student = $request->user();

        $lesson->load('section.course');
        $course = $lesson->section?->course;
        abort_if($course === null, 404);

        abort_unless(
            $this->access->isUnlocked($student, $course, $lesson),
            403,
            'Finish the previous lesson before taking this assessment.',
        );

        /** @var array{answers: array<string|int, int|string|null>} $data */
        $data = $request->validate([
            'answers' => ['required', 'array'],
            'answers.*' => ['nullable', function (string $attribute, mixed $value, Closure $fail): void {
                if ($value === null) {
                    return;
                }

                if (! is_int($value) && ! (is_string($value) && mb_strlen($value) <= 5000)) {
                    $fail('The :attribute must be an option number or a short essay answer.');
                }
            }],
        ]);

        $assessment = $this->assessments->existingFor($lesson);

        if ($assessment === null) {
            $this->assessments->queueGeneration($lesson);

            return to_route('student.lessons.show', ['lesson' => $lesson->getKey()])
                ->with('error', 'The check is still being prepared. Try again in a moment.');
        }

        $attempt = $this->assessments->submit($student, $assessment, $data['answers']);

        return to_route('student.lessons.assessment.show', ['lesson' => $lesson->getKey()])
            ->with(
                $attempt->passed ? 'success' : 'error',
                $attempt->passed
                    ? 'Passed. The next lesson is now open.'
                    : 'Not quite yet. Review the lesson and try again.',
            );
    }

    /** @return array<string, mixed> */
    private function assessmentSummary(?LessonAssessment $assessment, User $student): array
    {
        if ($assessment === null) {
            return [
                'available' => false,
                'preparing' => true,
                'passed' => false,
                'attempted' => false,
                'score' => null,
                'total' => 0,
                'percent' => null,
                'pass_percent' => (int) config('services.study.assessment.pass_percent', 70),
                'url' => null,
            ];
        }

        $attempt = $assessment->latestAttemptFor($student);

        return [
            'available' => true,
            'preparing' => false,
            'passed' => $assessment->passedBy($student),
            'attempted' => $attempt !== null,
            'score' => $attempt?->score,
            'total' => $attempt?->total ?? $assessment->questions()->count(),
            'percent' => $attempt?->percent,
            'pass_percent' => (int) $assessment->pass_percent,
            'url' => route('student.lessons.assessment.show', ['lesson' => $assessment->lesson_id]),
        ];
    }

    /** @return array<string, mixed> */
    private function preparingAssessment(Lesson $lesson): array
    {
        return [
            'id' => 0,
            'title' => $lesson->title.' check',
            'preparing' => true,
            'pass_percent' => (int) config('services.study.assessment.pass_percent', 70),
            'questions' => [],
            'attempt' => null,
        ];
    }

    /** @return array<string, mixed> */
    private function presentAssessment(LessonAssessment $assessment, ?AssessmentAttempt $attempt): array
    {
        $answerKeyVisible = $attempt?->passed === true;
        $feedback = $attempt !== null && is_array($attempt->feedback) ? $attempt->feedback : [];

        $questions = $assessment->questions
            ->map(function ($question) use ($attempt, $answerKeyVisible, $feedback): array {
                $row = [
                    'id' => (int) $question->getKey(),
                    'type' => $question->type->value,
                    'prompt' => $question->prompt,
                    'options' => $question->options ?? [],
                    'concept' => $question->concept,
                ];

                if ($attempt === null) {
                    return $row;
                }

                $key = (string) $question->getKey();
                $chosen = ($attempt->answers ?? [])[$key] ?? null;

                if ($question->isEssay()) {
                    $row['chosen_text'] = is_string($chosen) ? $chosen : null;
                } else {
                    $row['chosen_index'] = is_numeric($chosen) ? (int) $chosen : null;
                }

                if (! $answerKeyVisible) {
                    return $row;
                }

                $row['correct'] = $question->isEssay()
                    ? (bool) ($feedback[$key]['correct'] ?? false)
                    : (is_numeric($chosen) && (int) $chosen === (int) $question->correct_index);
                $row['explanation'] = $question->explanation;

                if ($question->isEssay()) {
                    $row['model_answer'] = $question->model_answer;
                    $row['key_points'] = $question->key_points ?? [];
                    $row['feedback'] = $feedback[$key]['feedback'] ?? null;
                } else {
                    $row['correct_index'] = (int) $question->correct_index;
                }

                return $row;
            })
            ->values()
            ->all();

        return [
            'id' => (int) $assessment->getKey(),
            'title' => $assessment->title,
            'preparing' => false,
            'pass_percent' => (int) $assessment->pass_percent,
            'questions' => $questions,
            'attempt' => $attempt === null ? null : [
                'score' => $attempt->score,
                'total' => $attempt->total,
                'percent' => $attempt->percent,
                'passed' => $attempt->passed,
                'answer_key_visible' => $answerKeyVisible,
                'completed_at' => $attempt->completed_at?->toIso8601String(),
            ],
        ];
    }

    /**
     * @param  Collection<int, LessonProgress>  $progressRows
     * @return list<array<string, mixed>>
     */
    private function outline(Course $course, Collection $progressRows, bool $canAccess): array
    {
        $course->loadMissing([
            'sections.lessons' => fn ($query) => $query->where('status', LessonStatus::Published),
        ]);

        $unlocked = $canAccess;

        return $course->sections
            ->map(function ($section) use ($progressRows, $canAccess, &$unlocked): array {
                return [
                    'id' => (int) $section->getKey(),
                    'title' => $section->title,
                    'description' => $section->description,
                    'lessons' => $section->lessons
                        ->map(function (Lesson $lesson) use ($progressRows, $canAccess, &$unlocked): array {
                            $row = $progressRows->get($lesson->getKey());
                            $isUnlocked = $canAccess && $unlocked;
                            $isCompleted = $canAccess && ($row?->isCompleted() ?? false);

                            if ($canAccess && ! $isCompleted) {
                                $unlocked = false;
                            }

                            return [
                                'id' => (int) $lesson->getKey(),
                                'title' => $lesson->title,
                                'type' => $lesson->type->value,
                                'type_label' => $lesson->type->label(),
                                'duration_minutes' => $lesson->duration_minutes,
                                'progress' => $canAccess
                                    ? ($row?->status->value ?? LessonProgressStatus::NotStarted->value)
                                    : LessonProgressStatus::NotStarted->value,
                                'completed' => $isCompleted,
                                'unlocked' => $isUnlocked,
                                'url' => $isUnlocked
                                    ? route('student.lessons.show', ['lesson' => $lesson->getKey()])
                                    : null,
                            ];
                        })
                        ->values()
                        ->all(),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, CourseMaterial>  $materials
     * @return list<array<string, mixed>>
     */
    private function materials(Collection $materials): array
    {
        return $materials
            ->map(static fn (CourseMaterial $material): array => [
                ...$material->reference(),
                'lesson_id' => (int) $material->lesson_id,
            ])
            ->values()
            ->all();
    }

    /** @return list<array<string, mixed>> */
    private function sessions(Course $course): array
    {
        return CallSession::query()
            ->with(['classroom:id,name', 'lesson:id,title'])
            ->where(fn ($query) => $query
                ->where('course_id', $course->getKey())
                ->orWhereHas('classroom', fn ($inner) => $inner->where('course_id', $course->getKey())))
            ->whereIn('status', [LiveSessionStatus::Scheduled, LiveSessionStatus::Live])
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()->subHour()))
            ->orderBy('starts_at')
            ->orderBy('id')
            ->limit(8)
            ->get()
            ->map(fn (CallSession $session): array => [
                'id' => (int) $session->getKey(),
                'title' => $session->title ?? 'Live class',
                'description' => $session->description,
                'lesson' => $session->lesson?->title,
                'classroom' => $session->classroom?->name,
                'state' => $session->state(),
                'starts_at' => $session->starts_at?->toIso8601String(),
                'ends_at' => $session->ends_at?->toIso8601String(),
                'join_url' => route('call.show', ['classroom' => $session->classroom_id]),
            ])
            ->values()
            ->all();
    }
}
