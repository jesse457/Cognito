<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Ai\Agents\LessonAssessmentAgent;
use App\Ai\Agents\StudentTutorAgent;
use App\Enums\AssessmentQuestionType;
use App\Enums\LessonStatus;
use App\Enums\LessonType;
use App\Models\AssessmentAttempt;
use App\Models\Course;
use App\Models\CourseMaterial;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Section;
use App\Models\StudentWeakness;
use App\Models\User;
use App\Services\LessonAssessmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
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

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.study.enabled' => false]);
    }

    /** @return array{0: Course, 1: User, 2: list<Lesson>} */
    private function courseWithLessons(array $titles = ['Momentum'], array $contents = []): array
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
                'content' => $contents[$position] ?? $title.' is explained here with several sentences. '.
                    'It matters because it connects the rest of the course together. '.
                    'A student should be able to describe it in their own words.',
                'duration_minutes' => 5,
                'position' => $position + 1,
            ]);
        }

        return [$course, $student, $lessons];
    }

    public function test_opening_a_lesson_queues_a_deterministic_assessment(): void
    {
        [$course, $student, [$lesson]] = $this->courseWithLessons();

        $this->actingAs($student)
            ->get(route('student.lessons.show', ['lesson' => $lesson]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('assessment.available', false)
                ->where('assessment.preparing', true)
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

        $this->assertCount(5, $assessment->questions);
        $this->assertTrue($assessment->questions->every(
            fn ($question): bool => count($question->options) >= 2,
        ));

        $this->actingAs($student)
            ->get(route('student.lessons.show', ['lesson' => $lesson]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('assessment.available', true)
                ->where('assessment.preparing', false)
                ->where('assessment.passed', false)
                ->where('assessment.total', 5)
            );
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

    public function test_a_major_lesson_gets_an_essay_and_smaller_lessons_get_more_quizzes(): void
    {
        $long = trim(str_repeat(
            'Momentum is the product of mass and velocity. A larger mass or velocity means more momentum. ',
            40,
        ));

        [, , [$majorLesson, $smallLesson]] = $this->courseWithLessons(
            ['Momentum in depth', 'Force basics'],
            [$long, null],
        );

        $assessments = app(LessonAssessmentService::class);

        $major = $assessments->generate($majorLesson)->load('questions');
        $small = $assessments->generate($smallLesson)->load('questions');

        $this->assertCount(4, $major->questions->filter(
            fn ($question): bool => $question->type === AssessmentQuestionType::MultipleChoice,
        ));
        $this->assertCount(1, $major->questions->filter(
            fn ($question): bool => $question->isEssay(),
        ));
        $this->assertNotEmpty(
            $major->questions->first(fn ($question): bool => $question->isEssay())?->model_answer,
        );

        $this->assertCount(5, $small->questions);
        $this->assertCount(0, $small->questions->filter(
            fn ($question): bool => $question->isEssay(),
        ));
        $this->assertTrue($small->questions->every(
            fn ($question): bool => $question->type === AssessmentQuestionType::MultipleChoice,
        ));
    }

    public function test_correct_answers_stay_hidden_until_the_student_passes(): void
    {
        [, $student, [$lesson]] = $this->courseWithLessons();

        $assessment = app(LessonAssessmentService::class)->generate($lesson)->load('questions');

        $wrong = $assessment->questions
            ->mapWithKeys(fn ($question): array => [
                (string) $question->getKey() => ((int) $question->correct_index + 1) % count($question->options),
            ])
            ->all();

        $this->actingAs($student)
            ->post(route('student.lessons.assessment.submit', ['lesson' => $lesson]), [
                'answers' => $wrong,
            ])
            ->assertRedirect(route('student.lessons.assessment.show', ['lesson' => $lesson]));

        $this->actingAs($student)
            ->get(route('student.lessons.assessment.show', ['lesson' => $lesson]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('assessment.attempt.answer_key_visible', false)
                ->missing('assessment.questions.0.correct_index')
                ->missing('assessment.questions.0.explanation')
            );

        $right = $assessment->questions
            ->mapWithKeys(fn ($question): array => [
                (string) $question->getKey() => (int) $question->correct_index,
            ])
            ->all();

        $this->actingAs($student)
            ->post(route('student.lessons.assessment.submit', ['lesson' => $lesson]), [
                'answers' => $right,
            ]);

        $this->actingAs($student)
            ->get(route('student.lessons.assessment.show', ['lesson' => $lesson]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('assessment.attempt.answer_key_visible', true)
                ->has('assessment.questions.0.correct_index')
                ->has('assessment.questions.0.explanation')
            );
    }

    public function test_a_major_lesson_essay_is_graded_and_revealed_after_passing(): void
    {
        $long = trim(str_repeat(
            'Momentum is the product of mass and velocity. A larger mass or velocity means more momentum. ',
            40,
        ));

        [, $student, [$lesson]] = $this->courseWithLessons(['Momentum in depth'], [$long]);

        $assessment = app(LessonAssessmentService::class)->generate($lesson)->load('questions');
        $essay = $assessment->questions->firstWhere('type', AssessmentQuestionType::Essay);

        $this->assertNotNull($essay);

        $answers = $assessment->questions
            ->mapWithKeys(fn ($question): array => [
                (string) $question->getKey() => $question->isEssay()
                    ? (string) $essay->model_answer
                    : (int) $question->correct_index,
            ])
            ->all();

        $this->actingAs($student)
            ->post(route('student.lessons.assessment.submit', ['lesson' => $lesson]), [
                'answers' => $answers,
            ])
            ->assertRedirect(route('student.lessons.assessment.show', ['lesson' => $lesson]));

        $attempt = AssessmentAttempt::query()
            ->where('user_id', $student->getKey())
            ->where('lesson_assessment_id', $assessment->getKey())
            ->firstOrFail();

        $this->assertTrue($attempt->passed);
        $this->assertSame(5, $attempt->score);
        $this->assertTrue((bool) $attempt->feedback[(string) $essay->getKey()]['correct']);

        $this->actingAs($student)
            ->get(route('student.lessons.assessment.show', ['lesson' => $lesson]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('assessment.attempt.answer_key_visible', true)
                ->has('assessment.questions.4.model_answer')
                ->has('assessment.questions.4.feedback')
            );
    }

    public function test_the_ai_generated_essay_is_stored_on_a_major_lesson(): void
    {
        $long = trim(str_repeat(
            'Momentum is the product of mass and velocity. A larger mass or velocity means more momentum. ',
            40,
        ));

        [, , [$lesson]] = $this->courseWithLessons(['Momentum in depth'], [$long]);

        config([
            'services.study.enabled' => true,
            'services.study.provider' => 'openai',
            'ai.providers.openai.key' => 'test-key',
        ]);

        $questions = [];

        for ($index = 1; $index <= 4; $index++) {
            $questions[] = [
                'type' => 'multiple_choice',
                'prompt' => 'Question '.$index,
                'options' => ['A'.$index, 'B'.$index, 'C'.$index, 'D'.$index],
                'correct_index' => 0,
                'concept' => 'Concept '.$index,
                'explanation' => 'Because '.$index,
                'model_answer' => null,
                'key_points' => null,
            ];
        }

        $questions[] = [
            'type' => 'essay',
            'prompt' => 'Explain momentum in your own words.',
            'options' => [],
            'correct_index' => null,
            'concept' => 'Momentum',
            'explanation' => null,
            'model_answer' => 'Momentum is mass multiplied by velocity.',
            'key_points' => ['mass', 'velocity'],
        ];

        LessonAssessmentAgent::fake([['questions' => $questions]]);

        $assessment = app(LessonAssessmentService::class)->generate($lesson)->load('questions');
        $essay = $assessment->questions->firstWhere('type', AssessmentQuestionType::Essay);

        $this->assertCount(5, $assessment->questions);
        $this->assertSame('Question 1', $assessment->questions->first()->prompt);
        $this->assertNotNull($essay);
        $this->assertSame('Momentum is mass multiplied by velocity.', $essay->model_answer);

        LessonAssessmentAgent::assertPrompted(
            fn ($prompt): bool => str_contains((string) $prompt->agent->instructions(), 'essay question'),
        );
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

    public function test_the_tutor_retrieves_relevant_lesson_material(): void
    {
        Storage::fake('local');
        config(['filesystems.media_disk' => 'local']);

        [, $student, [$lesson]] = $this->courseWithLessons(
            ['Loops'],
            ['Loops repeat a block of code until a condition changes.'],
        );

        $contents = 'Use repeat until when the loop should stop as soon as the condition becomes true. '
            .'The condition is checked after the body runs.';

        Storage::disk('local')->put('materials/repeat-until.txt', $contents);

        CourseMaterial::query()->create([
            'course_id' => $lesson->section->course_id,
            'lesson_id' => $lesson->getKey(),
            'title' => 'Repeat-until cheat sheet',
            'path' => 'materials/repeat-until.txt',
            'disk' => 'local',
            'mime_type' => 'text/plain',
            'size' => strlen($contents),
        ]);

        $response = $this->actingAs($student)
            ->postJson(route('student.lessons.tutor', ['lesson' => $lesson]), [
                'question' => 'When does a repeat until loop stop?',
            ]);

        $response->assertOk()
            ->assertJsonPath('data.source', 'local');

        $this->assertContains('Repeat-until cheat sheet', $response->json('data.context.resources'));
        $this->assertStringContainsString('condition is checked', (string) $response->json('data.answer'));
    }

    public function test_the_tutor_uses_history_for_a_follow_up(): void
    {
        [, $student, [$lesson]] = $this->courseWithLessons(
            ['Momentum'],
            ['Momentum is mass multiplied by velocity. It changes when a force acts over time.'],
        );

        $first = $this->actingAs($student)
            ->postJson(route('student.lessons.tutor', ['lesson' => $lesson]), [
                'question' => 'What is momentum?',
            ])
            ->assertOk()
            ->json('data.answer');

        $second = $this->actingAs($student)
            ->postJson(route('student.lessons.tutor', ['lesson' => $lesson]), [
                'question' => 'Another example',
                'history' => [
                    ['role' => 'student', 'text' => 'What is momentum?'],
                    ['role' => 'tutor', 'text' => (string) $first],
                ],
            ])
            ->assertOk();

        $answer = (string) $second->json('data.answer');

        $this->assertStringContainsString('Following up on "What is momentum?"', $answer);
        $this->assertNotSame($first, $answer);
    }

    public function test_the_tutor_sends_history_and_retrieved_resources_to_the_ai(): void
    {
        Storage::fake('local');
        config([
            'filesystems.media_disk' => 'local',
            'services.study.enabled' => true,
            'services.study.provider' => 'openai',
            'ai.providers.openai.key' => 'test-key',
        ]);

        [, $student, [$lesson]] = $this->courseWithLessons(
            ['Momentum'],
            ['Momentum is mass multiplied by velocity.'],
        );

        $contents = 'The repeat-until condition is checked after the loop body runs.';

        Storage::disk('local')->put('materials/condition.txt', $contents);

        CourseMaterial::query()->create([
            'course_id' => $lesson->section->course_id,
            'lesson_id' => $lesson->getKey(),
            'title' => 'Condition notes',
            'path' => 'materials/condition.txt',
            'disk' => 'local',
            'mime_type' => 'text/plain',
            'size' => strlen($contents),
        ]);

        StudentTutorAgent::fake(['A clearer answer.']);

        $response = $this->actingAs($student)
            ->postJson(route('student.lessons.tutor', ['lesson' => $lesson]), [
                'question' => 'Explain it simpler',
                'history' => [
                    ['role' => 'student', 'text' => 'What is momentum?'],
                    ['role' => 'tutor', 'text' => 'Momentum is mass times velocity.'],
                ],
            ]);

        $response->assertOk()
            ->assertJsonPath('data.source', 'ai')
            ->assertJsonPath('data.answer', 'A clearer answer.');

        StudentTutorAgent::assertPrompted(
            fn ($prompt): bool => str_contains($prompt->agent->conversation, 'What is momentum?')
                && str_contains($prompt->agent->learningContext, 'Condition notes')
                && str_contains($prompt->agent->learningContext, 'checked after the loop body runs'),
        );
    }

    public function test_the_tutor_tells_the_student_when_it_falls_back_to_the_lesson(): void
    {
        config([
            'services.study.enabled' => true,
            'services.study.provider' => 'openai',
            'ai.providers.openai.key' => 'test-key',
        ]);

        [, $student, [$lesson]] = $this->courseWithLessons();

        $response = $this->actingAs($student)
            ->post(route('student.lessons.tutor', ['lesson' => $lesson]), [
                'question' => 'What is momentum?',
            ], [
                'Accept' => 'text/event-stream',
            ]);

        $response->assertOk();

        $body = $response->streamedContent();

        $this->assertStringContainsString('"type":"notice"', $body);
        $this->assertStringContainsString('AI tutor is unavailable', $body);
        $this->assertStringContainsString('"source":"local"', $body);
    }
}
