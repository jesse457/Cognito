<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Lesson;
use App\Services\LessonAssessmentService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Writes the check for one lesson away from the student's request.
 *
 * Opening a lesson queues this job and renders immediately. The lesson page
 * reloads the assessment card until the paper is ready, so a slow AI provider
 * never holds up navigation. The job is unique per lesson to keep a page that
 * polls every few seconds from stacking duplicate generations.
 */
class GenerateLessonAssessment implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 180;

    public int $uniqueFor = 600;

    public function __construct(
        public Lesson $lesson,
        public bool $refresh = false,
    ) {}

    public function uniqueId(): string
    {
        return (string) $this->lesson->getKey();
    }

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
