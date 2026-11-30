<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\AssessmentStatus;
use App\Models\Course;
use App\Models\CourseAssessment;
use App\Models\User;
use App\Services\CourseAssessmentService;
use App\Services\KnowledgeGraph;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The final test of a course: the paper, the submission and the result.
 *
 * Correct answers never leave the server until the paper has been submitted,
 * so the assessment page can be opened without revealing its own answers.
 */
class CourseAssessmentController extends Controller
{
    public function __construct(
        private CourseAssessmentService $assessments,
        private KnowledgeGraph $graph,
    ) {}

    public function show(Request $request, Course $course): Response|RedirectResponse
    {
        $this->authorize('learn', $course);

        /** @var User $student */
        $student = $request->user();

        $assessment = $this->assessments->forStudent($student, $course);

        if ($assessment === null || $assessment->status === AssessmentStatus::Failed) {
            if (! $this->assessments->courseCompleted($student, $course)) {
                return redirect()
                    ->route('community.courses.show', ['course' => $course->getKey()])
                    ->with('error', 'Finish every lesson before taking the final assessment.');
            }

            $assessment = $this->assessments->ensureFor($student, $course);
        }

        $course->loadMissing('instructor:id,name');

        return Inertia::render('Student/Assessment', [
            'course' => [
                'id' => (int) $course->getKey(),
                'title' => $course->title,
                'description' => $course->description,
                'instructor' => $course->instructor?->name,
                'url' => route('community.courses.show', ['course' => $course->getKey()]),
            ],
            'assessment' => $this->present($assessment),
            'knowledge' => $this->graph->overviewFor($student, $course),
        ]);
    }

    public function submit(Request $request, Course $course): RedirectResponse
    {
        $this->authorize('learn', $course);

        /** @var User $student */
        $student = $request->user();

        $assessment = $this->assessments->forStudent($student, $course);

        abort_if($assessment === null, 404);
        abort_unless($assessment->isReady(), 403, 'This assessment has already been submitted.');

        /** @var array{answers: array<string|int, int|null>} $data */
        $data = $request->validate([
            'answers' => ['required', 'array'],
            'answers.*' => ['nullable', 'integer', 'min:0', 'max:9'],
        ]);

        $this->assessments->submit($student, $assessment, $data['answers']);

        return redirect()
            ->route('community.assessment.show', ['course' => $course->getKey()])
            ->with('success', 'Assessment submitted. Your knowledge map has been updated.');
    }

    public function retake(Request $request, Course $course): RedirectResponse
    {
        $this->authorize('learn', $course);

        /** @var User $student */
        $student = $request->user();

        abort_unless(
            $this->assessments->courseCompleted($student, $course),
            403,
            'Finish every lesson before retaking the final assessment.',
        );

        $assessment = $this->assessments->forStudent($student, $course);

        if ($assessment !== null && ! $assessment->isCompleted()) {
            return back()->with('error', 'That assessment has not been completed yet.');
        }

        $this->assessments->generate($student, $course, $assessment);

        return redirect()
            ->route('community.assessment.show', ['course' => $course->getKey()])
            ->with('success', 'A fresh assessment is ready.');
    }

    /** @return array<string, mixed> */
    private function present(CourseAssessment $assessment): array
    {
        $assessment->loadMissing('answers');

        $completed = $assessment->isCompleted();

        $questions = collect($assessment->questions ?? [])
            ->values()
            ->map(function (array $question, int $index) use ($assessment, $completed): array {
                $row = [
                    'id' => (string) ($question['id'] ?? $index + 1),
                    'prompt' => (string) ($question['prompt'] ?? ''),
                    'options' => array_values($question['options'] ?? []),
                    'concept' => $question['concept'] ?? null,
                    'lesson_id' => $question['lesson_id'] ?? null,
                    'lesson_title' => $question['lesson_title'] ?? null,
                ];

                if ($completed) {
                    $answer = $assessment->answerFor($index);

                    $row['correct_index'] = (int) ($question['correct_index'] ?? 0);
                    $row['explanation'] = $question['explanation'] ?? null;
                    $row['chosen_index'] = $answer?->answer_index;
                    $row['correct'] = (bool) ($answer?->is_correct ?? false);
                }

                return $row;
            })
            ->all();

        return [
            'id' => (int) $assessment->getKey(),
            'status' => $assessment->status->value,
            'status_label' => $assessment->status->label(),
            'ready' => $assessment->isReady(),
            'completed' => $completed,
            'passed' => $assessment->passed(),
            'score' => $assessment->score,
            'percent' => $assessment->percent,
            'total' => $assessment->total_questions,
            'summary' => $assessment->summary,
            'weaknesses' => $assessment->weaknesses ?? [],
            'strengths' => $assessment->strengths ?? [],
            'questions' => $questions,
            'generated_at' => $assessment->generated_at?->toIso8601String(),
            'completed_at' => $assessment->completed_at?->toIso8601String(),
            'submit_url' => route('community.assessment.submit', ['course' => $assessment->course_id]),
            'retake_url' => route('community.assessment.retake', ['course' => $assessment->course_id]),
            'course_url' => route('community.courses.show', ['course' => $assessment->course_id]),
        ];
    }
}
