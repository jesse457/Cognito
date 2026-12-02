<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\LessonStatus;
use App\Enums\LessonType;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Section;
use App\Models\StudentWeakness;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Every lesson ends in an assessment.
 *
 * Passing it completes the lesson and unlocks the next one; every answer also
 * updates the weakness rows the tutor uses when the student asks for help.
 */
class LessonAssessmentTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: Course, 1: User, 2: list<Lesson>} */
    private function courseWithLessons(array $titles = ['Momentum']): array
    {
        $course = Course::factory()->create();
        $student = User::factory()->student()->create();

        Enrollment::factory()->create([
            'course_id' => $course->getKey(),
            'student_id' => $student->getKey(),
        ]);

        $section = Section::query()->create([
            'course_id' => $course->getKey(),
            'title' => 'Forces and motion',
            'position' => 1,
        ]);

        $lessons = [];

        foreach ($titles as $position => $title) {
            $lessons[] = $section->lessons()->create([
                'title' => $title,
                'type' => LessonType::Article,
                'status' => LessonStatus::Published,
                'content' => $title.' is explained here with several sentences. '.
                    'It matters because it connects the rest of the course together. '.
                    'A student should be able to describe it in their own words.',
                'duration_minutes' => 5,
                'position' => $position + 1,
            ]);
        }

        return [$course, $student, $lessons];
    }

    public function test_opening_a_lesson_writes_a_deterministic_assessment(): void
    {
        [$course, $student, [$lesson]] = $this->courseWithLessons();

        $this->actingAs($student)
            ->get(route('student.lessons.show', ['lesson' => $lesson]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('assessment.available', true)
                ->where('assessment.passed', false)
                ->where('assessment.total', 3)
                ->where('assessment.pass_percent', 70)
            );

        $this->assertDatabaseHas('lesson_assessments', [
            'lesson_id' => $lesson->getKey(),
            'course_id' => $course->getKey(),
            'title' => 'Momentum check',
            'source' => 'ai',
            'pass_percent' => 70,
        ]);

        $assessment = $lesson->assessment()->with('questions')->firstOrFail();

        $this->assertCount(3, $assessment->questions);
        $this->assertTrue($assessment->questions->every(
            fn ($question): bool => count($question->options) >= 2,
        ));
    }

    public function test_a_later_lesson_unlocks_only_after_the_first_assessment_is_passed(): void
    {
        [, $student, [$first, $second]] = $this->courseWithLessons(['Momentum', 'Force']);

        $this->actingAs($student)
            ->get(route('student.lessons.show', ['lesson' => $second]))
            ->assertForbidden();

        $this->actingAs($student)
            ->get(route('student.lessons.assessment.show', ['lesson' => $second]))
            ->assertForbidden();

        $this->actingAs($student)
            ->get(route('student.lessons.assessment.show', ['lesson' => $first]))
            ->assertOk();

        $assessment = $first->assessment()->with('questions')->firstOrFail();

        $wrong = $assessment->questions
            ->mapWithKeys(fn ($question): array => [
                (string) $question->getKey() => ((int) $question->correct_index + 1) % count($question->options),
            ])
            ->all();

        $this->actingAs($student)
            ->post(route('student.lessons.assessment.submit', ['lesson' => $first]), [
                'answers' => $wrong,
            ])
            ->assertRedirect(route('student.lessons.assessment.show', ['lesson' => $first]));

        $progress = LessonProgress::query()
            ->where('user_id', $student->getKey())
            ->where('lesson_id', $first->getKey())
            ->firstOrFail();

        $this->assertFalse($progress->isCompleted());

        $this->actingAs($student)
            ->get(route('student.lessons.show', ['lesson' => $second]))
            ->assertForbidden();

        $right = $assessment->questions
            ->mapWithKeys(fn ($question): array => [
                (string) $question->getKey() => (int) $question->correct_index,
            ])
            ->all();

        $this->actingAs($student)
            ->post(route('student.lessons.assessment.submit', ['lesson' => $first]), [
                'answers' => $right,
            ])
            ->assertRedirect(route('student.lessons.assessment.show', ['lesson' => $first]));

        $this->assertTrue($progress->fresh()->isCompleted());

        $this->actingAs($student)
            ->get(route('student.lessons.show', ['lesson' => $second]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('lesson.title', 'Force'));
    }

    public function test_every_assessment_answer_updates_the_students_weaknesses(): void
    {
        [$course, $student, [$lesson]] = $this->courseWithLessons();

        $this->actingAs($student)
            ->get(route('student.lessons.assessment.show', ['lesson' => $lesson]))
            ->assertOk();

        $assessment = $lesson->assessment()->with('questions')->firstOrFail();

        $wrong = $assessment->questions
            ->mapWithKeys(fn ($question): array => [
                (string) $question->getKey() => ((int) $question->correct_index + 1) % count($question->options),
            ])
            ->all();

        $this->actingAs($student)
            ->post(route('student.lessons.assessment.submit', ['lesson' => $lesson]), [
                'answers' => $wrong,
            ]);

        $weaknesses = StudentWeakness::query()
            ->where('user_id', $student->getKey())
            ->where('course_id', $course->getKey())
            ->get();

        $this->assertNotEmpty($weaknesses);
        $this->assertTrue($weaknesses->every(fn (StudentWeakness $weakness): bool => $weakness->mastery < 70));

        $right = $assessment->questions
            ->mapWithKeys(fn ($question): array => [
                (string) $question->getKey() => (int) $question->correct_index,
            ])
            ->all();

        $this->actingAs($student)
            ->post(route('student.lessons.assessment.submit', ['lesson' => $lesson]), [
                'answers' => $right,
            ]);

        $this->assertTrue(StudentWeakness::query()
            ->where('user_id', $student->getKey())
            ->where('course_id', $course->getKey())
            ->where('mastery', '>', 0)
            ->exists());
    }

    public function test_the_tutor_uses_the_lesson_and_the_weakness_history(): void
    {
        [, $student, [$lesson]] = $this->courseWithLessons();

        $this->actingAs($student)
            ->get(route('student.lessons.assessment.show', ['lesson' => $lesson]))
            ->assertOk();

        $assessment = $lesson->assessment()->with('questions')->firstOrFail();

        $wrong = $assessment->questions
            ->mapWithKeys(fn ($question): array => [
                (string) $question->getKey() => ((int) $question->correct_index + 1) % count($question->options),
            ])
            ->all();

        $this->actingAs($student)
            ->post(route('student.lessons.assessment.submit', ['lesson' => $lesson]), [
                'answers' => $wrong,
            ]);

        $response = $this->actingAs($student)
            ->postJson(route('student.lessons.tutor', ['lesson' => $lesson]), [
                'question' => 'What is momentum?',
            ]);

        $response->assertOk()
            ->assertJsonPath('data.source', 'local')
            ->assertJsonPath('data.context.current.title', 'Momentum');

        $this->assertStringContainsString('Momentum', (string) $response->json('data.answer'));
    }

    public function test_the_tutor_streams_its_answer(): void
    {
        [, $student, [$lesson]] = $this->courseWithLessons();

        $response = $this->actingAs($student)
            ->post(route('student.lessons.tutor', ['lesson' => $lesson]), [
                'question' => 'What is momentum?',
            ], [
                'Accept' => 'text/event-stream',
            ]);

        $response->assertOk()
            ->assertHeader('Content-Type', 'text/event-stream; charset=UTF-8');

        $body = $response->streamedContent();

        $this->assertStringContainsString('"type":"start"', $body);
        $this->assertStringContainsString('"type":"delta"', $body);
        $this->assertStringContainsString('"source":"local"', $body);
        $this->assertStringContainsString('Momentum', $body);
    }
}
