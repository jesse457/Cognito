<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseMaterial;
use App\Models\Lesson;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The textbook course editor: one page where sections and their lessons
 * are written, with image uploads for embedding in lesson Markdown.
 */
class CourseEditorTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: Course, 1: Lesson} */
    private function ownedLesson(User $instructor): array
    {
        $course = Course::factory()->create(['instructor_id' => $instructor->getKey()]);
        $section = Section::query()->create([
            'course_id' => $course->getKey(),
            'title' => 'Week 1',
            'position' => 1,
        ]);
        $lesson = $section->lessons()->create([
            'title' => 'Momentum',
            'type' => 'article',
            'status' => 'published',
            'content' => "# Momentum\n\nMomentum is mass times velocity.\n\n| Quantity | Symbol |\n| --- | --- |\n| Momentum | p |\n",
            'position' => 1,
        ]);

        return [$course, $lesson];
    }

    public function test_the_editor_page_carries_the_full_textbook(): void
    {
        $instructor = User::factory()->instructor()->create();
        [$course, $lesson] = $this->ownedLesson($instructor);

        $this->actingAs($instructor)
            ->get(route('instructor.courses.edit', ['course' => $course->getKey()]))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Instructor/CourseEditor')
                ->where('course.title', $course->title)
                ->has('sections', 1)
                ->where('sections.0.title', 'Week 1')
                ->where('sections.0.lessons.0.id', $lesson->getKey())
                ->where('sections.0.lessons.0.content', $lesson->content)
                ->where('editor_image_template', '/instructor/courses/'.$course->getKey().'/lessons/{lesson}/editor-image'),
            );
    }

    public function test_another_instructor_cannot_open_the_editor(): void
    {
        $owner = User::factory()->instructor()->create();
        $other = User::factory()->instructor()->create();
        [$course] = $this->ownedLesson($owner);

        $this->actingAs($other)
            ->get(route('instructor.courses.edit', ['course' => $course->getKey()]))
            ->assertForbidden();
    }

    public function test_the_editor_accepts_an_image_upload_and_returns_its_url(): void
    {
        Storage::fake('local');
        config(['filesystems.media_disk' => 'local']);

        $instructor = User::factory()->instructor()->create();
        [$course, $lesson] = $this->ownedLesson($instructor);

        $response = $this->actingAs($instructor)->postJson(
            route('instructor.courses.lessons.editor-image', [
                'course' => $course->getKey(),
                'lesson' => $lesson->getKey(),
            ]),
            ['document' => UploadedFile::fake()->image('diagram.png')],
        );

        $response->assertOk();
        $this->assertStringContainsString('/course-materials/', (string) $response->json('data.url'));

        $material = CourseMaterial::query()->firstOrFail();
        $this->assertSame($lesson->getKey(), (int) $material->lesson_id);
        Storage::disk('local')->assertExists($material->path);
    }

    public function test_the_editor_rejects_non_image_uploads(): void
    {
        $instructor = User::factory()->instructor()->create();
        [$course, $lesson] = $this->ownedLesson($instructor);

        $this->actingAs($instructor)
            ->postJson(route('instructor.courses.lessons.editor-image', [
                'course' => $course->getKey(),
                'lesson' => $lesson->getKey(),
            ]), ['document' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('document');
    }

    public function test_course_creation_ignores_payment_fields(): void
    {
        $instructor = User::factory()->instructor()->create();

        $this->actingAs($instructor)
            ->post(route('instructor.courses.store'), [
                'title' => 'Free physics',
                'is_paid' => true,
                'price_cents' => 4900,
                'currency' => 'EUR',
                'payment_url' => 'https://pay.example.com/physics',
                'payment_instructions' => 'Send proof by email.',
            ])
            ->assertRedirect();

        $course = Course::query()->where('title', 'Free physics')->firstOrFail();

        $this->assertFalse($course->is_paid);
        $this->assertSame(0, (int) $course->price_cents);
        $this->assertNull($course->payment_url);
        $this->assertNull($course->payment_instructions);
    }

    public function test_section_questions_generate_reviewable_drafts(): void
    {
        $instructor = User::factory()->instructor()->create();
        [$course, $lesson] = $this->ownedLesson($instructor);
        $section = $lesson->section;

        $response = $this->actingAs($instructor)->postJson(
            route('instructor.sections.questions.generate', ['section' => $section->getKey()]),
            ['count' => 3],
        );

        $response->assertOk();
        $questions = $response->json('data.questions');
        $this->assertNotEmpty($questions);
        $this->assertArrayHasKey('prompt', $questions[0]);
    }

    public function test_reviewed_section_questions_save_as_a_section_check_lesson(): void
    {
        $instructor = User::factory()->instructor()->create();
        [$course, $lesson] = $this->ownedLesson($instructor);
        $section = $lesson->section;

        $this->actingAs($instructor)
            ->post(route('instructor.sections.questions.store', ['section' => $section->getKey()]), [
                'questions' => [[
                    'type' => 'multiple_choice',
                    'prompt' => 'What is momentum?',
                    'options' => ['Mass times velocity', 'Mass over time', 'Force times distance', 'Energy stored'],
                    'correct_index' => 0,
                    'concept' => 'Momentum',
                    'explanation' => 'p = mv.',
                ]],
            ])
            ->assertRedirect();

        $check = $section->lessons()->where('title', 'Section check')->firstOrFail();
        $this->assertSame('quiz', $check->type->value);
        $this->assertSame(1, $check->assessment->questions()->count());
        $this->assertSame('What is momentum?', $check->assessment->questions()->first()->prompt);
    }

    public function test_the_outline_reorder_persists_lesson_and_section_order(): void
    {
        $instructor = User::factory()->instructor()->create();
        [$course, $lesson] = $this->ownedLesson($instructor);
        $second = $lesson->section->lessons()->create([
            'title' => 'Second lesson', 'type' => 'article', 'status' => 'draft', 'position' => 2,
        ]);
        $section2 = Section::query()->create([
            'course_id' => $course->getKey(), 'title' => 'Week 2', 'position' => 2,
        ]);

        $this->actingAs($instructor)
            ->post(route('instructor.courses.reorder', ['course' => $course->getKey()]), [
                'sections' => [$section2->getKey(), $lesson->section->getKey()],
                'lessons' => [$lesson->section->getKey() => [$second->getKey(), $lesson->getKey()]],
            ])
            ->assertRedirect();

        $this->assertSame(1, (int) $second->fresh()->position);
        $this->assertSame(2, (int) $lesson->fresh()->position);
        $this->assertSame(1, (int) $section2->fresh()->position);
    }
}
