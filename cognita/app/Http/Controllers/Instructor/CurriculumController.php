<?php

declare(strict_types=1);

namespace App\Http\Controllers\Instructor;

use App\Enums\LessonStatus;
use App\Enums\LessonType;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreLessonRequest;
use App\Http\Requests\StoreSectionRequest;
use App\Http\Requests\UpdateLessonRequest;
use App\Http\Requests\UpdateSectionRequest;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Section;
use App\Services\LessonAssessmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Manages the sections and lessons that make up a course outline. It also
 * saves the order of sections and lessons.
 */
class CurriculumController extends Controller
{
    public function __construct(
        private LessonAssessmentService $assessments,
    ) {}

    /**
     * Shows the course outline with its sections, lessons, and materials.
     *
     * No database records are written.
     *
     * @param  Request  $request  Current request.
     * @param  Course  $course  Course whose outline is shown.
     * @return Response Inertia response rendering `Instructor/Curriculum` with the payload keys returned by editorProps().
     */
    public function show(Request $request, Course $course): Response
    {
        $this->authorize('manageCurriculum', $course);

        return Inertia::render('Instructor/Curriculum', $this->editorProps($course));
    }

    /**
     * Shows the course outline in the text editor.
     *
     * No database records are written.
     *
     * @param  Request  $request  Current request.
     * @param  Course  $course  Course whose outline is edited.
     * @return Response Inertia response rendering `Instructor/CourseEditor` with the payload keys returned by editorProps(), plus `editor_image_template`.
     */
    public function edit(Request $request, Course $course): Response
    {
        $this->authorize('manageCurriculum', $course);

        return Inertia::render('Instructor/CourseEditor', array_merge($this->editorProps($course), [
        ]));
    }

    /**
     * Builds the Inertia payload shared by the curriculum view and the text
     * editor.
     *
     * @param  Course  $course  Course whose outline is loaded.
     * @return array<string, mixed> Payload with `course`, `sections`, `materials`, `lessonTypes`, and `lessonStatuses` keys.
     */
    private function editorProps(Course $course): array
    {
        $course->load([
            'sections.lessons.materials',
            'sections.lessons.assessment',
            'materials.lesson:id,title',
        ]);

        return [
            'course' => [
                'id' => (int) $course->getKey(),
                'title' => $course->title,
                'description' => $course->description,
                'status' => $course->status?->value,
                'status_label' => $course->status?->label(),
                'is_private' => (bool) $course->is_private,
            ],
            'sections' => $course->sections
                ->map(fn (Section $section): array => [
                    'id' => (int) $section->getKey(),
                    'title' => $section->title,
                    'description' => $section->description,
                    'position' => (int) $section->position,
                    'lessons' => $section->lessons
                        ->map(fn (Lesson $lesson): array => [
                            'id' => (int) $lesson->getKey(),
                            'title' => $lesson->title,
                            'type' => $lesson->type->value,
                            'type_label' => $lesson->type->label(),
                            'status' => $lesson->status->value,
                            'status_label' => $lesson->status->label(),
                            'content' => $lesson->content,
                            'video_url' => $lesson->video_url,
                            'duration_minutes' => $lesson->duration_minutes,
                            'position' => (int) $lesson->position,
                            'materials_count' => $lesson->materials->count(),
                            'assessment' => $lesson->assessment === null ? null : [
                                'id' => (int) $lesson->assessment->getKey(),
                                'title' => $lesson->assessment->title,
                                'source' => $lesson->assessment->source,
                                'pass_percent' => (int) $lesson->assessment->pass_percent,
                                'questions_count' => $lesson->assessment->questions->count(),
                                'questions' => $lesson->assessment->questions
                                    ->map(static fn ($question): array => [
                                        'type' => $question->type->value,
                                        'prompt' => $question->prompt,
                                        'options' => $question->options ?? [],
                                        'correct_index' => $question->correct_index,
                                        'concept' => $question->concept,
                                        'explanation' => $question->explanation,
                                        'model_answer' => $question->model_answer,
                                        'key_points' => $question->key_points ?? [],
                                    ])
                                    ->values()
                                    ->all(),
                            ],
                        ])
                        ->values()
                        ->all(),
                ])
                ->values()
                ->all(),
            'materials' => $course->materials
                ->map(static fn ($material): array => [
                    'id' => (int) $material->getKey(),
                    'title' => $material->title,
                    'lesson_id' => $material->lesson_id === null ? null : (int) $material->lesson_id,
                    'lesson_title' => $material->lesson?->title,
                    'mime_type' => $material->mime_type,
                    'size_label' => $material->sizeLabel(),
                ])
                ->values()
                ->all(),
            'lessonTypes' => array_map(static fn (LessonType $type): array => [
                'value' => $type->value,
                'label' => $type->label(),
            ], LessonType::cases()),
            'lessonStatuses' => array_map(static fn (LessonStatus $status): array => [
                'value' => $status->value,
                'label' => $status->label(),
            ], LessonStatus::cases()),
        ];
    }

    /**
     * Saves the section order and the lesson order within each section, then
     * redirects back with a success flash message.
     *
     * Updates section and lesson positions in the database inside one
     * transaction.
     *
     * @param  Request  $request  Request with optional `sections` and `lessons` ordered ID lists.
     * @param  Course  $course  Course whose outline is reordered.
     * @return RedirectResponse Redirects back with a `success` flash message.
     */
    public function reorder(Request $request, Course $course): RedirectResponse
    {
        $this->authorize('manageCurriculum', $course);

        $data = $request->validate([
            'sections' => ['sometimes', 'array'],
            'sections.*' => ['integer', 'distinct', Rule::exists('sections', 'id')->where('course_id', $course->getKey())],
            'lessons' => ['sometimes', 'array'],
            'lessons.*' => ['array'],
            'lessons.*.*' => ['integer', 'distinct'],
        ]);

        DB::transaction(function () use ($course, $data): void {
            foreach (($data['sections'] ?? []) as $index => $sectionId) {
                Section::query()->whereKey($sectionId)->update(['position' => $index + 1]);
            }

            foreach (($data['lessons'] ?? []) as $sectionId => $lessonIds) {
                $section = $course->sections()->findOrFail((int) $sectionId);

                foreach (array_values($lessonIds) as $index => $lessonId) {
                    $section->lessons()->whereKey($lessonId)->update(['position' => $index + 1]);
                }
            }
        });

        return back()->with('success', 'The outline order was saved.');
    }

    /**
     * Adds a section to a course and redirects back with a success flash
     * message.
     *
     * Creates the section record in the database.
     *
     * @param  StoreSectionRequest  $request  Validated section title, description, and optional position.
     * @param  Course  $course  Course that receives the section.
     * @return RedirectResponse Redirects back with a `success` flash message.
     */
    public function storeSection(StoreSectionRequest $request, Course $course): RedirectResponse
    {
        $this->authorize('manageCurriculum', $course);

        /** @var array{title: string, description?: string|null, position?: int|null} $data */
        $data = $request->validated();

        $course->sections()->create([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'position' => $data['position'] ?? (int) $course->sections()->max('position') + 1,
        ]);

        return back()->with('success', 'The section was added.');
    }

    /**
     * Updates one section and redirects back with a success flash message.
     *
     * Writes the section record in the database.
     *
     * @param  UpdateSectionRequest  $request  Validated section fields.
     * @param  Section  $section  Section to update.
     * @return RedirectResponse Redirects back with a `success` flash message.
     */
    public function updateSection(UpdateSectionRequest $request, Section $section): RedirectResponse
    {
        $this->authorize('update', $section);

        /** @var array{title: string, description?: string|null, position?: int|null} $data */
        $data = $request->validated();

        $section->update([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'position' => $data['position'] ?? $section->position,
        ]);

        return back()->with('success', 'The section was updated.');
    }

    /**
     * Deletes one section and redirects back with a success flash message.
     *
     * Deletes the section record. Its lessons are removed with it.
     *
     * @param  Section  $section  Section to delete.
     * @return RedirectResponse Redirects back with a `success` flash message.
     */
    public function destroySection(Section $section): RedirectResponse
    {
        $this->authorize('delete', $section);

        $section->delete();

        return back()->with('success', 'The section and its lessons were removed.');
    }

    /**
     * Adds a lesson to a section and redirects back with a success flash
     * message.
     *
     * Creates the lesson record in the database. When the lesson is published,
     * its assessment is created or queued.
     *
     * @param  StoreLessonRequest  $request  Validated lesson fields.
     * @param  Section  $section  Section that receives the lesson.
     * @return RedirectResponse Redirects back with a `success` flash message.
     */
    public function storeLesson(StoreLessonRequest $request, Section $section): RedirectResponse
    {
        $this->authorize('create', [Lesson::class, $section]);

        /** @var array{title: string, type: string, status: string, content?: string|null, video_url?: string|null, duration_minutes?: int|null, position?: int|null} $data */
        $data = $request->validated();

        $lesson = $section->lessons()->create([
            'title' => $data['title'],
            'type' => LessonType::from($data['type']),
            'status' => LessonStatus::from($data['status']),
            'content' => $data['content'] ?? null,
            'video_url' => $data['video_url'] ?? null,
            'duration_minutes' => $data['duration_minutes'] ?? null,
            'position' => $data['position'] ?? (int) $section->lessons()->max('position') + 1,
        ]);

        if ($lesson->isPublished()) {
            $this->assessments->ensureFor($lesson);
        }

        return back()->with('success', 'The lesson was added.');
    }

    /**
     * Updates one lesson and redirects back with a success flash message.
     *
     * Writes the lesson record in the database. When the lesson is published,
     * its assessment is created or queued.
     *
     * @param  UpdateLessonRequest  $request  Validated lesson fields.
     * @param  Lesson  $lesson  Lesson to update.
     * @return RedirectResponse Redirects back with a `success` flash message.
     */
    public function updateLesson(UpdateLessonRequest $request, Lesson $lesson): RedirectResponse
    {
        $this->authorize('update', $lesson);

        /** @var array{title: string, type: string, status: string, content?: string|null, video_url?: string|null, duration_minutes?: int|null, position?: int|null} $data */
        $data = $request->validated();

        $lesson->update([
            'title' => $data['title'],
            'type' => LessonType::from($data['type']),
            'status' => LessonStatus::from($data['status']),
            'content' => $data['content'] ?? null,
            'video_url' => $data['video_url'] ?? null,
            'duration_minutes' => $data['duration_minutes'] ?? null,
            'position' => $data['position'] ?? $lesson->position,
        ]);

        if ($lesson->isPublished()) {
            $this->assessments->ensureFor($lesson);
        }

        return back()->with('success', 'The lesson was updated.');
    }

    /**
     * Deletes one lesson and redirects back with a success flash message.
     *
     * Deletes the lesson record in the database.
     *
     * @param  Lesson  $lesson  Lesson to delete.
     * @return RedirectResponse Redirects back with a `success` flash message.
     */
    public function destroyLesson(Lesson $lesson): RedirectResponse
    {
        $this->authorize('delete', $lesson);

        $lesson->delete();

        return back()->with('success', 'The lesson was removed.');
    }
}
