<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Lesson;
use App\Services\LessonAssessmentService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Generates a lesson assessment in the queue.
 *
 * Opening a lesson queues this job and renders the page immediately. The lesson page reloads the assessment section until the assessment is ready, so a slow AI provider does not delay navigation. The job is unique per lesson, preventing duplicate generations when the page polls for the assessment.
 */
class GenerateLessonAssessment implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 180;

    public int $uniqueFor = 600;

    /** Creates a job to generate the assessment for a lesson. Set refresh to true to replace an existing assessment. */
    public function __construct(
        public Lesson $lesson,
        public bool $refresh = false,
    ) {}

    /** Returns the uniqueness key for this job. The key is the lesson id, so only one job per lesson runs at a time. */
    public function uniqueId(): string
    {
        return (string) $this->lesson->getKey();
    }

    /** Handles the job. Generates a new assessment if refresh is true. Otherwise, ensures that an assessment exists for the lesson. Readers and writers may hit the database through the assessment service. */
    public function handle(LessonAssessmentService $assessments): void
    {
        $lesson = $this->lesson->fresh();

        if ($lesson === null) {
            return;
        }

        if ($this->refresh) {
            $assessments->generate($lesson);

            return;
        }

        $assessments->ensureFor($lesson);
    }
}
