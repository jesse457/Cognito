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

/**
 * Shows the published course catalogue, course outlines, lessons, and
 * lesson assessments to students. It also handles course enrollment and
 * assessment submissions.
 */
class CourseController extends Controller
{
    public function __construct(
        private CourseAccess $access,
        private CourseEnrollmentService $enrollments,
        private CoursePayments $payments,
        private LessonAssessmentService $assessments,
        private LessonCompletion $completion,
    ) {}

    /**
     * Lists published courses available to the student, split into enrolled
     * courses and other courses to explore, with lesson progress for each
     * course.
     *
     * No database records are written.
     *
     * @param  Request  $request  Request with optional `q`, `access`, `sort`, and page query values.
     * @return Response Inertia response rendering `Student/Courses` with payload keys `filters`, `explore`, and `mine`. `explore` and `mine` are paginators with independent page query names.
     */
    public function index(Request $request): Response
    {
        /** @var User $student */
        $student = $request->user();

        $search = trim((string) $request->query('q', ''));
        $access = (string) $request->query('access', 'all');
        $sort = (string) $request->query('sort', 'title');

        if (! in_array($access, ['all', 'free', 'paid'], true)) {
            $access = 'all';
        }

        if (! in_array($sort, ['title', 'sections', 'lessons'], true)) {
            $sort = 'title';
        }

        $base = fn () => Course::query()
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
            ->withCount(['sections', 'lessons']);

        $mine = $base()
            ->whereHas('enrollments', fn ($query) => $query->where('student_id', $student->getKey()))
            ->orderBy('title')
            ->paginate(25, ['*'], 'mine_page')
            ->withQueryString();

        $explore = $base()
            ->whereDoesntHave('enrollments', fn ($query) => $query->where('student_id', $student->getKey()))
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.mb_strtolower($search).'%';

                $query->where(function ($inner) use ($like): void {
                    $inner->whereRaw('LOWER(title) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(description) LIKE ?', [$like])
                        ->orWhereHas('instructor', fn ($instructor) => $instructor
                            ->whereRaw('LOWER(name) LIKE ?', [$like]));
                });
            })
            ->when($access === 'free', fn ($query) => $query->where('is_paid', false))
            ->when($access === 'paid', fn ($query) => $query->where('is_paid', true))
            ->when($sort === 'sections', fn ($query) => $query->orderByDesc('sections_count')->orderBy('title'))
            ->when($sort === 'lessons', fn ($query) => $query->orderByDesc('lessons_count')->orderBy('title'))
            ->when($sort === 'title', fn ($query) => $query->orderBy('title'))
            ->paginate(25)
            ->withQueryString();

        $lessonIds = $mine->getCollection()
            ->merge($explore->getCollection())
            ->flatMap(fn (Course $course) => $course->sections->flatMap->lessons->pluck('id'))
            ->unique()
            ->values();

        $progressRows = LessonProgress::query()
            ->where('user_id', $student->getKey())
            ->when($lessonIds->isNotEmpty(), fn ($query) => $query->whereIn('lesson_id', $lessonIds))
            ->when($lessonIds->isEmpty(), fn ($query) => $query->whereRaw('1 = 0'))
            ->get(['lesson_id', 'status'])
            ->keyBy('lesson_id');

        $mine->through(fn (Course $course): array => $this->courseRow($course, $progressRows));
        $explore->through(fn (Course $course): array => $this->courseRow($course, $progressRows));

        return Inertia::render('Student/Courses', [
            'filters' => [
                'q' => $search,
                'access' => $access,
                'sort' => $sort,
            ],
            'mine' => $mine,
            'explore' => $explore,
        ]);
    }

    /**
     * Shows one course with its outline, enrollment and payment state, lesson
     * progress, and upcoming live sessions when the student has access.
     *
     * No database records are written.
     *
     * @param  Request  $request  Current request.
     * @param  Course  $course  Course to show.
     * @return Response Inertia response rendering `Student/Course` with payload keys `enrolled`, `can_access`, `enroll_url`, `payment`, `course`, `progress`, `sections`, and `sessions`.
     */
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
            'can_enroll' => $enrollment === null,
            'payment' => $payment,
            'course' => [
                'id' => (int) $course->getKey(),
                'title' => $course->title,
                'description' => $course->description,
                'instructor' => $course->instructor?->name,
                'is_private' => $course->is_private,
                'is_paid' => $course->requiresPayment(),
                'price_label' => $course->requiresPayment() ? $course->priceLabel() : null,
            ],
            'progress' => [
                'completed' => $canAccess ? $completed : 0,
                'total' => $total,
                'percent' => $canAccess && $total > 0 ? (int) round($completed / $total * 100) : 0,
                'next_lesson_id' => $continueLesson === null ? null : (int) $continueLesson->getKey(),
            ],
            'sections' => $sections,
            'sessions' => $canAccess ? $this->sessions($course) : [],
        ]);
    }

    /**
     * Enrolls the student in a course and redirects to payment for a paid
     * course or to the course page otherwise, with a success flash message.
     *
     * Creates the enrollment record in the database. Aborts with 403 when the
     * course is not published.
     *
     * @param  Request  $request  Current request.
     * @param  Course  $course  Course to enroll in.
     */
    public function enroll(Request $request, Course $course): RedirectResponse
    {
        $this->authorize('view', $course);

        /** @var User $student */
        $student = $request->user();

        abort_unless($course->isPublished(), 403, 'This course is not currently open for enrollment.');

        $enrollment = $this->enrollments->enroll($student, $course);

        if ($course->requiresPayment() && ! $enrollment->isPaid()) {
            return to_route('student.payment.show', ['course' => $course->getKey()])
                ->with('success', 'Your enrollment was created. Please complete the payment to unlock the lessons.');
        }

        return to_route('student.courses.show', ['course' => $course->getKey()])
            ->with('success', 'You are now enrolled. You can start with the first lesson.');
    }

    /**
     * Shows one lesson with its materials, course outline, progress, and
     * assessment summary.
     *
     * Marks the lesson as viewed in the database. Queues assessment generation
     * when the lesson has no assessment yet. Aborts with 403 when the previous
     * lesson is not finished.
     *
     * @param  Request  $request  Current request.
     * @param  Lesson  $lesson  Lesson to show.
     * @return Response Inertia response rendering `Student/Lesson` with payload keys `lesson`, `sections`, `course_progress`, `assessment`, `tutor_url`, `previous`, and `next`.
     */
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
            'Please finish the previous lesson before opening this lesson.',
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
                ],
                'materials' => $this->materials($lesson->materials),
                'progress' => $progress->status->value,
                'completed' => $progress->isCompleted(),
                'completed_at' => $progress->completed_at?->toDateString(),
            ],
            'sections' => $this->outline($course, $progressRows, $this->access->canAccess($student, $course)),
            'course_progress' => $this->completion->courseProgress($student, $course),
            'assessment' => $this->assessmentSummary($assessment, $student, $lesson),
            'previous' => $previous === null ? null : [
                'id' => (int) $previous->getKey(),
                'title' => $previous->title,
            ],
            'next' => $next === null ? null : [
                'id' => (int) $next->getKey(),
                'title' => $next->title,
            ],
        ]);
    }

    /**
     * Shows the assessment for one lesson, or a preparing state when no
     * assessment exists yet.
     *
     * Queues assessment generation when the lesson has no assessment yet.
     * Aborts with 403 when the previous lesson is not finished.
     *
     * @param  Request  $request  Current request.
     * @param  Lesson  $lesson  Lesson whose assessment is shown.
     * @return Response Inertia response rendering `Student/Assessment` with payload keys `lesson`, `course`, `assessment`, and `submit_url`.
     */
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
            'Please finish the previous lesson before taking this assessment.',
        );

        $assessment = $this->assessments->existingFor($lesson);

        if ($assessment === null) {
            $this->assessments->queueGeneration($lesson);
        }

        return Inertia::render('Student/Assessment', [
            'lesson' => [
                'id' => (int) $lesson->getKey(),
                'title' => $lesson->title,
            ],
            'course' => [
                'id' => (int) $course->getKey(),
                'title' => $course->title,
            ],
            'assessment' => $assessment === null
                ? $this->preparingAssessment($lesson)
                : $this->presentAssessment($assessment, $assessment->latestAttemptFor($student)),
        ]);
    }

    /**
     * Records the student assessment attempt and redirects back to the
     * assessment with a success or error flash message.
     *
     * Writes the attempt in the database. When no assessment exists yet,
     * queues its generation and redirects to the lesson with an error flash
     * message. Aborts with 403 when the previous lesson is not finished.
     *
     * @param  Request  $request  Validated `answers` map of question IDs to answers.
     * @param  Lesson  $lesson  Lesson whose assessment is submitted.
     */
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
            'Please finish the previous lesson before taking this assessment.',
        );

        /** @var array{answers: array<string|int, int|string|null>} $data */
        $data = $request->validate([
            'answers' => ['required', 'array'],
            'answers.*' => ['nullable', function (string $attribute, mixed $value, Closure $fail): void {
                if ($value === null) {
                    return;
                }

                if (! is_int($value) && ! (is_string($value) && mb_strlen($value) <= 5000)) {
                    $fail('The :attribute must be a valid option number or a short essay answer.');
                }
            }],
        ]);

        $assessment = $this->assessments->existingFor($lesson);

        if ($assessment === null) {
            $this->assessments->queueGeneration($lesson);

            return to_route('student.lessons.show', ['lesson' => $lesson->getKey()])
                ->with('error', 'The assessment is still being prepared. Please try again in a moment.');
        }

        $attempt = $this->assessments->submit($student, $assessment, $data['answers']);

        return to_route('student.lessons.assessment.show', ['lesson' => $lesson->getKey()])
            ->with(
                $attempt->passed ? 'success' : 'error',
                $attempt->passed
                    ? 'You passed the assessment. The next lesson is now open.'
                    : 'You did not pass yet. Please review the lesson and try again.',
            );
    }

    /**
     * Formats the assessment availability and latest attempt result for one
     * lesson.
     *
     * @param  LessonAssessment|null  $assessment  Assessment for the lesson, when one exists.
     * @param  User  $student  Student who may have attempted the assessment.
     * @return array<string, mixed>
     */
    private function assessmentSummary(?LessonAssessment $assessment, User $student, Lesson $lesson): array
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
                'lesson_id' => (int) $lesson->getKey(),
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
            'lesson_id' => (int) $assessment->lesson_id,
        ];
    }

    /**
     * Formats the placeholder assessment payload shown while generation is
     * still pending.
     *
     * @param  Lesson  $lesson  Lesson whose assessment is pending.
     * @return array<string, mixed>
     */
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

    /**
     * Formats an assessment with its questions. When the student has passed,
     * the payload also includes the correct answers, explanations, and attempt
     * result.
     *
     * @param  LessonAssessment  $assessment  Assessment to format.
     * @param  AssessmentAttempt|null  $attempt  Latest attempt by the student, when one exists.
     * @return array<string, mixed>
     */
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
     * Formats one course for the student catalogue with progress for its
     * published lessons.
     *
     * @param  Course  $course  Course with instructor, sections, lessons, and enrollment loaded.
     * @param  Collection<int, LessonProgress>  $progressRows  Student lesson progress keyed by lesson ID.
     * @return array<string, mixed>
     */
    private function courseRow(Course $course, Collection $progressRows): array
    {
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
            'can_enroll' => $enrollment === null,
            'needs_payment' => $enrollment !== null && $course->requiresPayment() && ! $enrollment->isPaid(),
            'next_lesson_id' => $next === null ? null : (int) $next->getKey(),
        ];
    }

    /**
     * Builds the course outline payload with per-lesson progress and unlock
     * state. Lessons unlock in order after the previous lesson is completed.
     *
     * @param  Course  $course  Course whose outline is built.
     * @param  Collection<int, LessonProgress>  $progressRows  Student lesson progress keyed by lesson ID.
     * @param  bool  $canAccess  Whether the student can access the course content.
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
     * Formats lesson materials for display.
     *
     * @param  Collection<int, CourseMaterial>  $materials  Materials to format.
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

    /**
     * Lists upcoming scheduled and live sessions for a course, limited to
     * eight.
     *
     * @param  Course  $course  Course whose sessions are listed.
     * @return list<array<string, mixed>>
     */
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
                'classroom_id' => (int) $session->classroom_id,
            ])
            ->values()
            ->all();
    }
}
