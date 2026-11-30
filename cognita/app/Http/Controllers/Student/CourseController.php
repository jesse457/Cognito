<?php

declare(strict_types=1);

namespace App\Http\Controllers\Student;

use App\Enums\AssessmentStatus;
use App\Enums\CourseStatus;
use App\Enums\LessonProgressStatus;
use App\Enums\LessonStatus;
use App\Enums\LiveSessionStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\CallSession;
use App\Models\Classroom;
use App\Models\Course;
use App\Models\CourseAssessment;
use App\Models\CourseMaterial;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\User;
use App\Services\CourseAssessmentService;
use App\Services\KnowledgeGraph;
use App\Services\LessonCompletion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The self-paced side of a student's courses: outline, lessons and progress. */
class CourseController extends Controller
{
    public function __construct(
        private LessonCompletion $completion,
        private KnowledgeGraph $graph,
        private CourseAssessmentService $assessments,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $student */
        $student = $request->user();

        $courses = Course::query()
            ->where('status', CourseStatus::Published)
            ->with(['instructor:id,name', 'sections.lessons' => fn ($query) => $query->where('status', LessonStatus::Published)])
            ->withCount(['sections', 'lessons'])
            ->orderBy('title')
            ->get();

        $enrolledCourseIds = Classroom::query()
            ->whereNotNull('course_id')
            ->whereHas('enrollments', fn ($query) => $query->where('student_id', $student->getKey()))
            ->pluck('course_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $unpaidEnrollments = Enrollment::query()
            ->where('student_id', $student->getKey())
            ->whereIn('payment_status', [PaymentStatus::Unpaid->value, PaymentStatus::Pending->value])
            ->whereHas('classroom', fn ($query) => $query->whereNotNull('course_id'))
            ->with('classroom:id,course_id')
            ->get()
            ->keyBy(static fn (Enrollment $enrollment): int => (int) ($enrollment->classroom?->course_id ?? 0));

        $progressRows = LessonProgress::query()
            ->where('user_id', $student->getKey())
            ->get(['lesson_id', 'status'])
            ->keyBy('lesson_id');

        $rows = $courses
            ->map(static function (Course $course) use ($student, $enrolledCourseIds, $progressRows, $unpaidEnrollments): array {
                $lessonIds = $course->sections->flatMap->lessons->pluck('id');
                $completed = $lessonIds->filter(
                    static fn ($id): bool => $progressRows->get($id)?->isCompleted() === true,
                )->count();
                $total = $lessonIds->count();
                $enrolled = in_array((int) $course->getKey(), $enrolledCourseIds, true);
                $nextLesson = $course->sections
                    ->flatMap->lessons
                    ->first(fn (Lesson $lesson): bool => $progressRows->get($lesson->getKey())?->isCompleted() !== true);

                $owned = (int) $course->instructor_id === (int) $student->getKey();
                $paymentEnrollment = $course->requiresPayment()
                    ? $unpaidEnrollments->get((int) $course->getKey())
                    : null;

                return [
                    'id' => (int) $course->getKey(),
                    'title' => $course->title,
                    'description' => $course->description,
                    'instructor' => $course->instructor?->name,
                    'sections_count' => (int) $course->sections_count,
                    'lessons_count' => (int) $course->lessons_count,
                    'is_paid' => $course->requiresPayment(),
                    'price_label' => $course->requiresPayment() ? $course->priceLabel() : null,
                    'payment_status' => $paymentEnrollment?->payment_status->value,
                    'payment_url' => $paymentEnrollment?->classroom === null
                        ? null
                        : route('student.payment.show', ['classroom' => $paymentEnrollment->classroom_id]),
                    'enrolled' => $enrolled,
                    'owned' => $owned,
                    'progress' => [
                        'completed' => $enrolled ? $completed : 0,
                        'total' => $total,
                        'percent' => $enrolled && $total > 0 ? (int) round($completed / $total * 100) : 0,
                    ],
                    'continue_url' => ($enrolled || $owned) && $nextLesson !== null
                        ? route('community.lessons.show', ['lesson' => $nextLesson->getKey()])
                        : null,
                    'url' => route('community.courses.show', ['course' => $course->getKey()]),
                ];
            })
            ->values()
            ->all();

        return Inertia::render('Student/Courses', [
            'courses' => $rows,
            'explore' => array_values(array_filter(
                $rows,
                static fn (array $row): bool => ! $row['owned'] && ! $row['enrolled'],
            )),
            'mine' => array_values(array_filter(
                $rows,
                static fn (array $row): bool => $row['owned'] || $row['enrolled'],
            )),
        ]);
    }

    public function show(Request $request, Course $course): Response
    {
        $this->authorize('view', $course);

        /** @var User $student */
        $student = $request->user();

        $enrollment = Enrollment::query()
            ->where('student_id', $student->getKey())
            ->whereHas('classroom', fn ($query) => $query->where('course_id', $course->getKey()))
            ->with('classroom')
            ->first();
        $classroom = $enrollment?->classroom;
        $enrolled = $enrollment !== null;
        $owned = (int) $course->instructor_id === (int) $student->getKey();
        $hasAccess = Gate::forUser($student)->allows('viewContent', $course);
        $accessReason = $hasAccess || $owned
            ? null
            : ($enrolled ? 'payment' : 'enroll');

        $course->load([
            'sections.lessons' => fn ($query) => $query->where('status', LessonStatus::Published),
        ]);

        $lessonIds = $course->sections->flatMap(fn ($section) => $section->lessons->pluck('id'))->all();
        $progress = LessonProgress::query()
            ->where('user_id', $student->getKey())
            ->whereIn('lesson_id', $lessonIds)
            ->get()
            ->keyBy('lesson_id');

        $completed = $progress->filter(fn (LessonProgress $row): bool => $row->isCompleted())->count();
        $total = count($lessonIds);
        $continueLesson = $course->sections
            ->flatMap->lessons
            ->first(fn (Lesson $lesson): bool => ! $progress->get($lesson->getKey())?->isCompleted());

        $assessment = null;
        $knowledge = null;

        if ($hasAccess || $owned) {
            $assessment = $this->assessments->forStudent($student, $course);

            if ($assessment === null && $this->assessments->courseCompleted($student, $course)) {
                $assessment = $this->assessments->ensureFor($student, $course);
            }

            $knowledge = $this->graph->overviewFor($student, $course);
        }

        return Inertia::render('Student/Course', [
            'enrolled' => $enrolled,
            'owned' => $owned,
            'can_access' => $hasAccess || $owned,
            'access_reason' => $accessReason,
            'payment' => [
                'required' => $course->requiresPayment(),
                'price_label' => $course->requiresPayment() ? $course->priceLabel() : null,
                'instructions' => $course->payment_instructions,
                'payment_url' => $course->payment_url,
                'status' => $enrollment?->payment_status->value ?? null,
                'classroom_id' => $classroom?->getKey(),
                'page_url' => $classroom === null
                    ? null
                    : route('student.payment.show', ['classroom' => $classroom->getKey()]),
                'course_payment_url' => $course->requiresPayment()
                    ? route('student.course.payment.start', ['course' => $course->getKey()])
                    : null,
            ],
            'course' => [
                'id' => (int) $course->getKey(),
                'title' => $course->title,
                'description' => $course->description,
                'instructor' => $course->instructor?->name,
                'is_paid' => $course->requiresPayment(),
                'price_label' => $course->requiresPayment() ? $course->priceLabel() : null,
                'url' => route('community.courses.show', ['course' => $course->getKey()]),
            ],
            'progress' => [
                'completed' => $hasAccess ? $completed : 0,
                'total' => $hasAccess ? $total : 0,
                'percent' => $hasAccess && $total > 0 ? (int) round($completed / $total * 100) : 0,
                'continue_url' => $hasAccess && $continueLesson !== null
                    ? route('community.lessons.show', ['lesson' => $continueLesson->getKey()])
                    : null,
            ],
            'sections' => $hasAccess || $owned
                ? $course->sections
                    ->map(fn ($section): array => [
                        'id' => (int) $section->getKey(),
                        'title' => $section->title,
                        'description' => $section->description,
                        'lessons' => $section->lessons
                            ->map(fn (Lesson $lesson): array => [
                                'id' => (int) $lesson->getKey(),
                                'title' => $lesson->title,
                                'type' => $lesson->type->value,
                                'type_label' => $lesson->type->label(),
                                'duration_minutes' => $lesson->duration_minutes,
                                'progress' => $progress->get($lesson->getKey())?->status->value ?? LessonProgressStatus::NotStarted->value,
                                'completed' => (bool) $progress->get($lesson->getKey())?->isCompleted(),
                                'url' => route('community.lessons.show', ['lesson' => $lesson->getKey()]),
                            ])
                            ->values()
                            ->all(),
                    ])
                    ->values()
                    ->all()
                : [],
            'sessions' => $hasAccess ? $this->sessions($course) : [],
            'knowledge' => $knowledge,
            'assessment' => $assessment === null ? null : $this->assessmentSummary($assessment),
        ]);
    }

    public function lesson(Request $request, Lesson $lesson): Response
    {
        $this->authorize('view', $lesson);

        /** @var User $student */
        $student = $request->user();

        $lesson->load(['section.course', 'materials']);

        $course = $lesson->section?->course;
        abort_if($course === null, 404);

        $progress = LessonProgress::query()->firstOrCreate(
            ['user_id' => $student->getKey(), 'lesson_id' => $lesson->getKey()],
            ['status' => LessonProgressStatus::InProgress, 'last_viewed_at' => now()],
        );

        if ($progress->status === LessonProgressStatus::NotStarted) {
            $progress->forceFill([
                'status' => LessonProgressStatus::InProgress,
                'last_viewed_at' => now(),
            ])->save();
        } else {
            $progress->forceFill(['last_viewed_at' => now()])->save();
        }

        $ordered = $this->orderedLessons($course);
        $index = $ordered->search(fn (Lesson $item): bool => (int) $item->getKey() === (int) $lesson->getKey());
        $previous = $index !== false && $index > 0 ? $ordered->get($index - 1) : null;
        $next = $index !== false ? $ordered->get($index + 1) : null;

        $courseProgress = $this->completion->courseProgress($student, $course);
        $knowledge = $this->graph->overviewFor($student, $course, $lesson);
        $assessment = $this->assessments->courseCompleted($student, $course)
            ? $this->assessments->ensureFor($student, $course)
            : null;

        return Inertia::render('Student/Lesson', [
            'lesson' => [
                'id' => (int) $lesson->getKey(),
                'title' => $lesson->title,
                'type' => $lesson->type->value,
                'type_label' => $lesson->type->label(),
                'content' => $lesson->content,
                'video_url' => $lesson->video_url,
                'duration_minutes' => $lesson->duration_minutes,
                'section' => $lesson->section?->title,
                'course' => [
                    'id' => (int) $course->getKey(),
                    'title' => $course->title,
                    'url' => route('community.courses.show', ['course' => $course->getKey()]),
                ],
                'materials' => $this->materials($lesson->materials),
                'progress' => $progress->status->value,
                'completed' => $progress->isCompleted(),
                'completed_at' => $progress->completed_at?->toDateString(),
                'watched_seconds' => (int) $progress->watched_seconds,
                'required_seconds' => $this->completion->requiredSeconds($lesson),
            ],
            'course_progress' => $courseProgress,
            'knowledge' => $knowledge,
            'assessment' => $assessment === null ? null : $this->assessmentSummary($assessment),
            'tutor_url' => route('community.lessons.tutor', ['lesson' => $lesson->getKey()]),
            'previous' => $previous === null ? null : [
                'id' => (int) $previous->getKey(),
                'title' => $previous->title,
                'url' => route('community.lessons.show', ['lesson' => $previous->getKey()]),
            ],
            'next' => $next === null ? null : [
                'id' => (int) $next->getKey(),
                'title' => $next->title,
                'url' => route('community.lessons.show', ['lesson' => $next->getKey()]),
            ],
        ]);
    }

    public function progress(Request $request, Lesson $lesson): JsonResponse|RedirectResponse
    {
        $this->authorize('track', $lesson);

        /** @var User $student */
        $student = $request->user();

        /** @var array{status: string, watched_seconds?: int|null} $data */
        $data = $request->validate([
            'status' => ['required', Rule::in([
                LessonProgressStatus::InProgress->value,
                LessonProgressStatus::Completed->value,
            ])],
            'watched_seconds' => ['nullable', 'integer', 'min:0', 'max:86400'],
        ]);

        $result = $this->completion->record(
            $student,
            $lesson,
            (int) ($data['watched_seconds'] ?? 0),
            LessonProgressStatus::from($data['status']),
        );

        /** @var LessonProgress $progress */
        $progress = $result['progress'];
        /** @var CourseAssessment|null $assessment */
        $assessment = $result['assessment'];

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'data' => [
                    'status' => $progress->status->value,
                    'completed' => $progress->isCompleted(),
                    'completed_at' => $progress->completed_at?->toIso8601String(),
                    'auto_completed' => $result['auto_completed'],
                    'just_completed' => $result['just_completed'],
                    'course_completed' => $result['course_completed'],
                    'assessment_status' => $assessment?->status->value,
                    'assessment_url' => $assessment !== null && $assessment->status !== AssessmentStatus::Failed
                        ? route('community.assessment.show', ['course' => $assessment->course_id])
                        : null,
                ],
            ]);
        }

        $message = match (true) {
            $result['auto_completed'] => 'Lesson completed automatically.',
            $result['just_completed'] => 'Lesson marked complete.',
            default => 'Lesson progress saved.',
        };

        if ($result['course_completed']) {
            $message .= ' Your final assessment is ready.';
        }

        return back()->with('success', $message);
    }

    /** @return array<string, mixed> */
    private function assessmentSummary(CourseAssessment $assessment): array
    {
        return [
            'status' => $assessment->status->value,
            'status_label' => $assessment->status->label(),
            'available' => $assessment->isReady() || $assessment->isCompleted(),
            'ready' => $assessment->isReady(),
            'completed' => $assessment->isCompleted(),
            'passed' => $assessment->passed(),
            'score' => $assessment->score,
            'percent' => $assessment->percent,
            'total' => $assessment->total_questions,
            'weaknesses_count' => count($assessment->weaknesses ?? []),
            'summary' => $assessment->summary,
            'url' => route('community.assessment.show', ['course' => $assessment->course_id]),
        ];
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

    /** @return Collection<int, Lesson> */
    private function orderedLessons(Course $course): Collection
    {
        $course->load(['sections.lessons' => fn ($query) => $query->where('status', LessonStatus::Published)]);

        return $course->sections->flatMap->lessons->values();
    }
}
