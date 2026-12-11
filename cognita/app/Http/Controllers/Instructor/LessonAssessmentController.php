<?php

declare(strict_types=1);

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Models\Lesson;
use App\Services\LessonAssessmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Queues generation of the assessment attached to one lesson.
 */
class LessonAssessmentController extends Controller
{
    public function __construct(
        private LessonAssessmentService $assessments,
    ) {}

    /**
     * Queues generation of a new assessment for one lesson and redirects back
     * with a success flash message.
     *
     * Queues assessment generation as a background job.
     *
     * @param  Request  $request  Current request.
     * @param  Lesson  $lesson  Lesson whose assessment is generated.
     * @return RedirectResponse Redirects back with a `success` flash message.
     */
    public function store(Request $request, Lesson $lesson): RedirectResponse
    {
        $this->authorize('update', $lesson);

        $this->assessments->queueGeneration($lesson, refresh: true);

        return back()->with('success', 'Generation of the lesson assessment has been queued.');
    }
}
