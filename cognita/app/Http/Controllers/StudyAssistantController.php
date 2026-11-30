<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Lesson;
use App\Models\User;
use App\Services\StudyAssistant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The lesson tutor: one question, answered with the student's own graph. */
class StudyAssistantController extends Controller
{
    public function store(Request $request, Lesson $lesson, StudyAssistant $assistant): JsonResponse
    {
        $this->authorize('view', $lesson);

        /** @var array{question: string} $data */
        $data = $request->validate([
            'question' => ['required', 'string', 'min:2', 'max:1000'],
        ]);

        $course = $lesson->section?->course;

        abort_if($course === null, 404);

        /** @var User $student */
        $student = $request->user();

        return response()->json([
            'data' => $assistant->answer($student, $course, $lesson, $data['question']),
        ]);
    }
}
