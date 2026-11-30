<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\KnowledgeStatus;
use App\Enums\LessonStatus;
use App\Models\Course;
use App\Models\KnowledgeEdge;
use App\Models\KnowledgeNode;
use App\Models\Lesson;
use App\Models\StudentKnowledgeState;
use App\Models\User;
use App\Support\LessonText;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Builds and reads a course's concept graph and each student's position in it.
 *
 * The graph is deliberately curriculum-shaped: every published lesson becomes
 * a concept node, and the lessons that follow each other become edges. That
 * gives the AI a stable, explainable map of what the student has met, what
 * they have mastered and what is still fragile — without inventing concepts
 * that the course does not actually teach.
 */
class KnowledgeGraph
{
    /** Create or refresh the nodes and edges for one course. */
    public function syncCourse(Course $course): void
    {
        $course->loadMissing([
            'sections.lessons' => fn ($query) => $query->where('status', LessonStatus::Published),
        ]);

        $existing = KnowledgeNode::query()
            ->where('course_id', $course->getKey())
            ->get()
            ->keyBy('lesson_id');

        /** @var array<int, KnowledgeNode> $synced */
        $synced = [];
        $position = 0;

        foreach ($course->sections->flatMap->lessons as $lesson) {
            $position++;

            $attributes = [
                'course_id' => (int) $course->getKey(),
                'lesson_id' => (int) $lesson->getKey(),
                'title' => $lesson->title,
                'summary' => LessonText::summary($lesson->content, $lesson->title),
                'keywords' => LessonText::keywords($lesson->title.' '.($lesson->content ?? ''), 10),
                'kind' => 'lesson',
                'position' => $position,
            ];

            $node = $existing->get($lesson->getKey());

            if ($node === null) {
                $node = KnowledgeNode::query()->create($attributes);
            } else {
                $node->fill($attributes)->save();
            }

            $synced[(int) $lesson->getKey()] = $node;
        }

        /** @var list<int> $edgeIds */
        $edgeIds = [];
        $previousSectionLast = null;

        foreach ($course->sections as $section) {
            $sectionPrevious = null;

            foreach ($section->lessons as $lesson) {
                $node = $synced[(int) $lesson->getKey()] ?? null;

                if ($node === null) {
                    continue;
                }

                if ($sectionPrevious !== null) {
                    $edgeIds[] = $this->edge($course, $sectionPrevious, $node, 'follows', 1.0)->getKey();
                } elseif ($previousSectionLast !== null) {
                    $edgeIds[] = $this->edge($course, $previousSectionLast, $node, 'builds_on', 0.8)->getKey();
                }

                $sectionPrevious = $node;
            }

            $previousSectionLast = $sectionPrevious ?? $previousSectionLast;
        }

        // Reordering or removing lessons must not leave a stale path behind.
        KnowledgeEdge::query()
            ->where('course_id', $course->getKey())
            ->when($edgeIds !== [], fn ($query) => $query->whereNotIn('id', $edgeIds))
            ->delete();
    }

    /** The node that represents one lesson, building the graph when needed. */
    public function nodeFor(Lesson $lesson): ?KnowledgeNode
    {
        $node = KnowledgeNode::query()->where('lesson_id', $lesson->getKey())->first();

        if ($node !== null) {
            return $node;
        }

        $course = $lesson->section?->course;

        if ($course === null) {
            return null;
        }

        $this->syncCourse($course);

        return KnowledgeNode::query()->where('lesson_id', $lesson->getKey())->first();
    }

    /** Record that a student worked through a lesson. */
    public function recordLessonCompleted(User $student, Lesson $lesson): void
    {
        $node = $this->nodeFor($lesson);

        if ($node === null) {
            return;
        }

        $state = StudentKnowledgeState::query()->firstOrNew([
            'user_id' => (int) $student->getKey(),
            'knowledge_node_id' => (int) $node->getKey(),
        ]);

        $mastery = min(100, max(40, (int) ($state->mastery ?? 0)) + 15);

        $state->fill([
            'mastery' => $mastery,
            'status' => $mastery >= 80 ? KnowledgeStatus::Mastered : KnowledgeStatus::Learning,
            'evidence_count' => (int) ($state->evidence_count ?? 0) + 1,
            'last_seen_at' => now(),
        ])->save();
    }

    /**
     * Apply the result of a final assessment to the student's graph.
     *
     * @param  array<int, array{correct: int, wrong: int}>  $results  Keyed by node id.
     */
    public function recordAssessment(User $student, Course $course, array $results): void
    {
        if ($results === []) {
            return;
        }

        DB::transaction(function () use ($student, $results): void {
            $states = StudentKnowledgeState::query()
                ->where('user_id', $student->getKey())
                ->whereIn('knowledge_node_id', array_keys($results))
                ->get()
                ->keyBy('knowledge_node_id');

            foreach ($results as $nodeId => $result) {
                $correct = max(0, (int) ($result['correct'] ?? 0));
                $wrong = max(0, (int) ($result['wrong'] ?? 0));

                if ($correct + $wrong === 0) {
                    continue;
                }

                $state = $states->get($nodeId) ?? new StudentKnowledgeState([
                    'user_id' => (int) $student->getKey(),
                    'knowledge_node_id' => (int) $nodeId,
                ]);

                $mastery = max(0, min(100, (int) ($state->mastery ?? 0) + $correct * 12 - $wrong * 15));

                $state->fill([
                    'mastery' => $mastery,
                    'status' => $this->statusFor($mastery),
                    'evidence_count' => (int) ($state->evidence_count ?? 0) + $correct + $wrong,
                    'last_seen_at' => now(),
                    'last_assessed_at' => now(),
                ])->save();
            }
        });
    }

    /**
     * The graph as the course and lesson pages show it.
     *
     * @return array<string, mixed>
     */
    public function overviewFor(User $student, Course $course, ?Lesson $currentLesson = null): array
    {
        $this->syncCourse($course);

        $nodes = KnowledgeNode::query()
            ->where('course_id', $course->getKey())
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        $states = StudentKnowledgeState::query()
            ->where('user_id', $student->getKey())
            ->whereIn('knowledge_node_id', $nodes->pluck('id'))
            ->get()
            ->keyBy('knowledge_node_id');

        $rows = $nodes
            ->map(fn (KnowledgeNode $node): array => $this->row($node, $states->get($node->getKey())))
            ->values();

        $current = $currentLesson === null
            ? null
            : $rows->firstWhere('lesson_id', (int) $currentLesson->getKey());

        return [
            'counts' => [
                'mastered' => $rows->where('status', KnowledgeStatus::Mastered->value)->count(),
                'learning' => $rows->where('status', KnowledgeStatus::Learning->value)->count(),
                'weak' => $rows->where('status', KnowledgeStatus::Weak->value)->count(),
                'unseen' => $rows->where('status', KnowledgeStatus::Unseen->value)->count(),
                'total' => $rows->count(),
            ],
            'nodes' => $rows->all(),
            'mastered' => $rows->where('status', KnowledgeStatus::Mastered->value)->values()->all(),
            'learning' => $rows->where('status', KnowledgeStatus::Learning->value)->values()->all(),
            'weak' => $rows->where('status', KnowledgeStatus::Weak->value)->values()->all(),
            'current' => $current,
        ];
    }

    /**
     * The slice of the graph that is relevant to one question.
     *
     * The current lesson and the student's weak concepts are always included;
     * the rest is ranked by how much of the question's vocabulary the concept
     * actually contains, so the model gets a short, honest context window.
     *
     * @return array<string, mixed>
     */
    public function contextFor(User $student, Course $course, ?Lesson $lesson, string $question): array
    {
        $overview = $this->overviewFor($student, $course, $lesson);
        $rows = collect($overview['nodes']);

        $relevant = $rows
            ->sortByDesc(fn (array $row): float => $this->relevance($row, $question, $lesson))
            ->take(max(1, (int) config('study.tutor.context_nodes', 6)))
            ->values();

        $current = $overview['current'];

        if (is_array($current) && ! $relevant->contains(fn (array $row): bool => $row['id'] === $current['id'])) {
            $relevant->prepend($current);
        }

        foreach (collect($overview['weak'])->take(3) as $weak) {
            if (! $relevant->contains(fn (array $row): bool => $row['id'] === $weak['id'])) {
                $relevant->push($weak);
            }
        }

        return [
            'course' => [
                'id' => (int) $course->getKey(),
                'title' => $course->title,
            ],
            'lesson' => $current,
            'lesson_content' => $lesson === null
                ? null
                : Str::limit(LessonText::plain($lesson->content), 2400),
            'relevant' => $relevant->values()->all(),
            'mastered' => array_slice($overview['mastered'], 0, 5),
            'weak' => array_slice($overview['weak'], 0, 5),
            'learning' => array_slice($overview['learning'], 0, 5),
            'counts' => $overview['counts'],
        ];
    }

    /** @return array<string, mixed> */
    private function row(KnowledgeNode $node, ?StudentKnowledgeState $state): array
    {
        $status = $state?->status ?? KnowledgeStatus::Unseen;

        return [
            'id' => (int) $node->getKey(),
            'title' => $node->title,
            'summary' => $node->summary,
            'keywords' => $node->keywords ?? [],
            'status' => $status->value,
            'status_label' => $status->label(),
            'mastery' => (int) ($state?->mastery ?? 0),
            'lesson_id' => $node->lesson_id === null ? null : (int) $node->lesson_id,
            'lesson_title' => $node->title,
            'url' => $node->lesson_id === null
                ? null
                : route('community.lessons.show', ['lesson' => $node->lesson_id]),
        ];
    }

    private function edge(Course $course, KnowledgeNode $source, KnowledgeNode $target, string $relation, float $weight): KnowledgeEdge
    {
        return KnowledgeEdge::query()->updateOrCreate(
            [
                'source_id' => (int) $source->getKey(),
                'target_id' => (int) $target->getKey(),
                'relation' => $relation,
            ],
            [
                'course_id' => (int) $course->getKey(),
                'weight' => $weight,
            ],
        );
    }

    private function statusFor(int $mastery): KnowledgeStatus
    {
        if ($mastery >= 80) {
            return KnowledgeStatus::Mastered;
        }

        if ($mastery < 50) {
            return KnowledgeStatus::Weak;
        }

        return KnowledgeStatus::Learning;
    }

    /** @param array<string, mixed> $row */
    private function relevance(array $row, string $question, ?Lesson $lesson): float
    {
        $haystack = mb_strtolower(implode(' ', array_filter([
            $row['title'] ?? '',
            $row['summary'] ?? '',
            implode(' ', $row['keywords'] ?? []),
        ])));

        $score = (float) LessonText::relevance($question, $haystack);

        if ($lesson !== null && (int) ($row['lesson_id'] ?? 0) === (int) $lesson->getKey()) {
            $score += 12;
        }

        $score += match ($row['status'] ?? '') {
            KnowledgeStatus::Weak->value => 5,
            KnowledgeStatus::Learning->value => 3,
            KnowledgeStatus::Mastered->value => 1,
            default => 0,
        };

        return $score + ((int) ($row['mastery'] ?? 0)) / 100;
    }
}
