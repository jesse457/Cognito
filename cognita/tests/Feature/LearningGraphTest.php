<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AssessmentStatus;
use App\Enums\KnowledgeStatus;
use App\Enums\LessonProgressStatus;
use App\Enums\LessonStatus;
use App\Enums\LessonType;
use App\Models\Classroom;
use App\Models\Course;
use App\Models\CourseAssessment;
use App\Models\Enrollment;
use App\Models\KnowledgeEdge;
use App\Models\KnowledgeNode;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Section;
use App\Models\StudentKnowledgeState;
use App\Models\User;
use App\Services\KnowledgeGraph;
use App\Services\LessonCompletion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The knowledge graph, automatic completion and the AI-written final test. */
class LearningGraphTest extends TestCase
{
    use RefreshDatabase;

    private function courseAndStudent(): array
    {
        $course = Course::factory()->create([
            'title' => 'Physics Foundations',
            'description' => 'Motion, forces and momentum.',
        ]);

        $classroom = Classroom::factory()->forCourse($course)->create();
        $student = User::factory()->student()->create();

        Enrollment::factory()->create([
            'classroom_id' => $classroom->getKey(),
            'student_id' => $student->getKey(),
        ]);

        return [$course, $student];
    }

    private function lesson(Course $course, string $title, int $position, int $sectionNumber = 1): Lesson
    {
        $section = Section::query()->firstOrCreate(
            ['course_id' => $course->getKey(), 'title' => 'Section '.$sectionNumber],
            ['description' => null, 'position' => $sectionNumber],
        );

        return $section->lessons()->create([
            'title' => $title,
            'type' => LessonType::Article,
            'status' => LessonStatus::Published,
            'content' => $title.' is explained here with several sentences. '.
                'It matters because it connects the rest of the course together. '.
                'A student should be able to describe it in their own words.',
            'duration_minutes' => 1,
            'position' => $position,
        ]);
    }

    public function test_published_lessons_become_a_graph_of_nodes_and_edges(): void
    {
        $course = Course::factory()->create();
        $first = $this->lesson($course, 'Momentum', 1);
        $second = $this->lesson($course, 'Force', 2);
        $third = $this->lesson($course, 'Energy', 1, 2);

        $draftSection = Section::query()->create([
            'course_id' => $course->getKey(),
            'title' => 'Hidden',
            'position' => 3,
        ]);
        $draftSection->lessons()->create([
            'title' => 'Draft concept',
            'type' => LessonType::Article,
            'status' => LessonStatus::Draft,
            'content' => 'Not ready.',
            'position' => 1,
        ]);

        app(KnowledgeGraph::class)->syncCourse($course);

        $this->assertSame(3, KnowledgeNode::query()->where('course_id', $course->getKey())->count());
        $this->assertSame(2, KnowledgeEdge::query()->where('course_id', $course->getKey())->count());

        $this->assertDatabaseHas('knowledge_edges', [
            'course_id' => $course->getKey(),
            'source_id' => KnowledgeNode::query()->where('lesson_id', $first->getKey())->value('id'),
            'target_id' => KnowledgeNode::query()->where('lesson_id', $second->getKey())->value('id'),
            'relation' => 'follows',
        ]);

        $this->assertDatabaseHas('knowledge_edges', [
            'course_id' => $course->getKey(),
            'source_id' => KnowledgeNode::query()->where('lesson_id', $second->getKey())->value('id'),
            'target_id' => KnowledgeNode::query()->where('lesson_id', $third->getKey())->value('id'),
            'relation' => 'builds_on',
        ]);

        $this->assertDatabaseMissing('knowledge_nodes', ['title' => 'Draft concept']);
    }

    public function test_watching_a_lesson_for_long_enough_completes_it_and_records_mastery(): void
    {
        [$course, $student] = $this->courseAndStudent();
        $lesson = $this->lesson($course, 'Momentum', 1);

        $required = app(LessonCompletion::class)->requiredSeconds($lesson);

        $response = $this->actingAs($student)->postJson(
            route('student.lessons.progress', ['lesson' => $lesson->getKey()]),
            [
                'status' => LessonProgressStatus::InProgress->value,
                'watched_seconds' => $required + 5,
            ],
        );

        $response->assertOk()
            ->assertJsonPath('data.completed', true)
            ->assertJsonPath('data.auto_completed', true)
            ->assertJsonPath('data.course_completed', true);

        $progress = LessonProgress::query()
            ->where('user_id', $student->getKey())
            ->where('lesson_id', $lesson->getKey())
            ->firstOrFail();

        $this->assertTrue($progress->isCompleted());
        $this->assertNotNull($progress->completed_at);

        $state = StudentKnowledgeState::query()
            ->where('user_id', $student->getKey())
            ->firstOrFail();

        $this->assertGreaterThanOrEqual(40, (int) $state->mastery);
        $this->assertContains($state->status, [KnowledgeStatus::Learning, KnowledgeStatus::Mastered]);
    }

    public function test_finishing_a_course_writes_a_test_and_submitting_it_updates_the_graph(): void
    {
        [$course, $student] = $this->courseAndStudent();
        $lesson = $this->lesson($course, 'Momentum', 1);

        $completion = $this->actingAs($student)->postJson(
            route('student.lessons.progress', ['lesson' => $lesson->getKey()]),
            [
                'status' => LessonProgressStatus::Completed->value,
                'watched_seconds' => 120,
            ],
        );

        $completion->assertOk()->assertJsonPath('data.course_completed', true);
        $this->assertNotNull($completion->json('data.assessment_url'));

        $assessment = CourseAssessment::query()
            ->where('user_id', $student->getKey())
            ->where('course_id', $course->getKey())
            ->firstOrFail();

        $this->assertSame(AssessmentStatus::Ready, $assessment->status);
        $this->assertGreaterThanOrEqual(3, $assessment->total_questions);

        $questions = $assessment->questions;

        $this->actingAs($student)
            ->get(route('student.assessment.show', ['course' => $course->getKey()]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Student/Assessment')
                ->where('assessment.ready', true)
                ->has('assessment.questions', count($questions))
                ->missing('assessment.questions.0.correct_index')
            );

        $answers = [];

        foreach ($questions as $index => $question) {
            $correct = (int) $question['correct_index'];
            $answers[$question['id']] = $index === 0 ? ($correct + 1) % count($question['options']) : $correct;
        }

        $this->actingAs($student)
            ->post(route('student.assessment.submit', ['course' => $course->getKey()]), [
                'answers' => $answers,
            ])
            ->assertRedirect();

        $assessment->refresh();

        $this->assertSame(AssessmentStatus::Completed, $assessment->status);
        $this->assertSame(count($questions) - 1, (int) $assessment->score);
        $this->assertCount(1, $assessment->weaknesses);
        $this->assertCount(1, $assessment->strengths);
        $this->assertSame(count($questions), $assessment->answers()->count());

        $state = StudentKnowledgeState::query()
            ->where('user_id', $student->getKey())
            ->firstOrFail();

        $this->assertSame(KnowledgeStatus::Learning, $state->status);
    }

    public function test_the_tutor_answers_locally_when_no_provider_is_configured(): void
    {
        [$course, $student] = $this->courseAndStudent();
        $lesson = $this->lesson($course, 'Momentum', 1);

        app(KnowledgeGraph::class)->syncCourse($course);

        $node = KnowledgeNode::query()->where('lesson_id', $lesson->getKey())->firstOrFail();

        StudentKnowledgeState::query()->create([
            'user_id' => $student->getKey(),
            'knowledge_node_id' => $node->getKey(),
            'mastery' => 30,
            'status' => KnowledgeStatus::Weak,
            'evidence_count' => 1,
        ]);

        $response = $this->actingAs($student)->postJson(
            route('student.lessons.tutor', ['lesson' => $lesson->getKey()]),
            ['question' => 'What is momentum?'],
        );

        $response->assertOk()
            ->assertJsonPath('data.source', 'local')
            ->assertJsonPath('data.context.current.title', 'Momentum');

        $this->assertStringContainsString(
            'Momentum',
            (string) $response->json('data.answer'),
        );
    }
}
