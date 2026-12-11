<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Contracts\RealtimeProvider;
use App\Models\Classroom;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * Handles instructor moderation actions for participants in a live class
 * call.
 */
class CallModerationController extends Controller
{
    public function __construct(
        private readonly RealtimeProvider $realtime,
    ) {}

    /**
     * Removes one participant from the live call at the instructor request.
     *
     * No database records are written. The realtime provider is asked to
     * remove the participant. Returns a JSON error message with status 502
     * when the call server request fails. Aborts with 403 when the instructor
     * tries to remove themselves.
     *
     * @param  Request  $request  Current request.
     * @param  Classroom  $classroom  Classroom that owns the call.
     * @param  string  $identity  Realtime participant identity to remove.
     * @return JsonResponse Success JSON contains `data` with `identity` and `removed`. Error JSON contains `message`.
     */
    public function remove(Request $request, Classroom $classroom, string $identity): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->authorize('moderateCall', $classroom);

        $studentId = $this->enrolledStudentId($classroom, $identity, 'removed');

        abort_if($studentId === (int) $user->getKey(), 403, 'You cannot remove yourself from the call.');

        try {
            $this->realtime->removeParticipant($classroom, $identity, $request);
        } catch (Throwable $error) {
            report($error);

            return response()->json([
                'message' => 'The participant could not be removed from the call. Please try again.',
            ], 502);
        }

        return response()->json([
            'data' => ['identity' => $identity, 'removed' => true],
        ]);
    }

    /**
     * Changes whether one student may use their microphone in the current
     * call.
     *
     * No database records are written. The permission is applied at the call
     * server for the current connection only. Returns a JSON error message
     * with status 502 when the call server request fails. Aborts with 403 when
     * the instructor tries to change their own permission.
     *
     * @param  Request  $request  Current request with a validated `can_talk` boolean.
     * @param  Classroom  $classroom  Classroom that owns the call.
     * @param  string  $identity  Realtime participant identity to update.
     * @return JsonResponse Success JSON contains `data` with `identity` and `can_talk`. Error JSON contains `message`.
     */
    public function permission(Request $request, Classroom $classroom, string $identity): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->authorize('moderateCall', $classroom);

        $validated = $request->validate([
            'can_talk' => ['required', 'boolean'],
        ]);

        $studentId = $this->enrolledStudentId($classroom, $identity, 'changed');

        abort_if($studentId === (int) $user->getKey(), 403, 'You cannot change your own microphone permission in the call.');

        $canTalk = (bool) $validated['can_talk'];

        try {
            $this->realtime->setMicrophonePermission($classroom, $identity, $canTalk, $request);
        } catch (Throwable $error) {
            report($error);

            return response()->json([
                'message' => 'The microphone permission could not be changed. Please try again.',
            ], 502);
        }

        return response()->json([
            'data' => ['identity' => $identity, 'can_talk' => $canTalk],
        ]);
    }

    /**
     * Returns the student ID encoded in a participant identity after checking
     * that the student is enrolled in the classroom.
     *
     * Aborts with 422 when the identity format is invalid and with 404 when
     * the student is not enrolled.
     *
     * @param  Classroom  $classroom  Classroom that owns the call.
     * @param  string  $identity  Realtime participant identity.
     * @param  string  $action  Action word used in the 422 error message.
     * @return int Student ID taken from the participant identity.
     */
    private function enrolledStudentId(Classroom $classroom, string $identity, string $action): int
    {
        abort_unless(
            preg_match('/^user-(\d+)-[a-z0-9]{6,16}$/', $identity, $matches) === 1,
            422,
            "That participant cannot be {$action}.",
        );

        $studentId = (int) $matches[1];

        abort_unless(
            $classroom->memberships()->where('student_id', $studentId)->exists(),
            404,
            'The participant is not enrolled in this class.',
        );

        return $studentId;
    }
}
