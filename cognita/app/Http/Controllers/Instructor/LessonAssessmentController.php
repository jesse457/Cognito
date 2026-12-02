<?php

declare(strict_types=1);

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Models\Lesson;
use App\Services\LessonAssessmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Generate the assessment attached to one lesson. */
class LessonAssessmentController extends Controller
{
    public function __construct(
        private LessonAssessmentService $assessments,
    ) {}

    public function store(Request $request, Lesson $lesson): RedirectResponse
    {
        $this->authorize('update', $lesson);

        $this->assessments->queueGeneration($lesson, refresh: true);

        return back()->with('success', 'Lesson assessment generation queued.');
    }
}
