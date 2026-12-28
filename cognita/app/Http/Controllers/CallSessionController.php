<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Contracts\RealtimeProvider;
use App\Models\CallSession;
use App\Models\Classroom;
use App\Models\User;
use App\Services\AttendanceTracker;
use App\Services\BoardSessions;
use App\Services\CallSeats;
use App\Services\ClassNotifier;
use App\Services\DrawPermissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Manages the scheduled and live call sessions for a classroom. Only the
 * instructor can schedule, start, end, or restart a session. Students join
 * sessions that the instructor has started.
 */
class CallSessionController extends Controller
{
    public function __construct(
        private readonly BoardSessions $sessions,
        private readonly AttendanceTracker $attendance,
        private readonly RealtimeProvider $realtime,
        private readonly CallSeats $seats,
        private readonly DrawPermissions $draw,
        private readonly ClassNotifier $notifier,
    ) {}

    /**
     * Schedules a class session for a classroom and optionally attaches
     * documents to it.
     *
     * Creates the session record in the database and syncs its materials when
     * document IDs are submitted. Returns the session as JSON for JSON
     * requests, or redirects back with a success flash message.
     *
     * @param  Request  $request  Request with optional title, description, lesson, start time, end time, and document IDs.
     * @param  Classroom  $classroom  Classroom that owns the session.
     * @return JsonResponse|RedirectResponse JSON responses contain a `data` key with the session payload from payload().
     */
    public function schedule(Request $request, Classroom $classroom): JsonResponse|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->authorize('schedule', [CallSession::class, $classroom]);

        /** @var array{title?: string|null, description?: string|null, starts_at: string, ends_at?: string|null, document_ids?: list<int>} $data */
        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'lesson_id' => ['nullable', 'integer', Rule::exists('lessons', 'id')],
            'document_ids' => ['sometimes', 'array'],
            'document_ids.*' => ['integer', Rule::exists('class_documents', 'id')->where('classroom_id', $classroom->getKey())],
        ]);

        $startsAt = Carbon::parse($data['starts_at']);
        $endsAt = isset($data['ends_at']) && $data['ends_at'] !== null
            ? Carbon::parse($data['ends_at'])
            : null;

        $session = $this->sessions->schedule(
            $classroom,
            $user,
            $data['title'] ?? null,
            $startsAt,
            $endsAt,
            $data['description'] ?? null,
            isset($data['lesson_id']) ? (int) $data['lesson_id'] : null,
        );

        if (array_key_exists('document_ids', $data)) {
            $session->materials()->sync($data['document_ids']);
        }

        $this->notifier->sessionScheduled($session, $classroom);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'data' => $this->payload($session),
            ]);
        }

        return back()->with('success', 'The session is scheduled. Students can wait in the room from '.$startsAt->format('D j M, H:i').'.');
    }

    /**
     * Starts the scheduled session for a classroom now.
     *
     * Updates the session record in the database. Returns the session as JSON
     * with `live` set to true for JSON requests, or redirects back with a
     * success flash message.
     *
     * @param  Request  $request  Current request.
     * @param  Classroom  $classroom  Classroom that owns the session.
     * @return JsonResponse|RedirectResponse JSON responses contain a `data` key with the session payload plus `live`.
     */
    public function start(Request $request, Classroom $classroom): JsonResponse|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->authorize('start', [CallSession::class, $classroom]);

        /** @var array{session_id?: int|null} $data */
        $data = $request->validate([
            'session_id' => ['nullable', 'integer'],
        ]);

        $target = null;

        if (($data['session_id'] ?? null) !== null) {
            $target = $classroom->callSessions()->whereKey($data['session_id'])->first();

            if ($target === null) {
                throw ValidationException::withMessages([
                    'session_id' => 'That session does not belong to this class.',
                ]);
            }
        }

        $session = $this->sessions->start($classroom, $user, $target);

        $this->notifier->sessionStarted($session, $classroom);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'data' => [
                    ...$this->payload($session),
                    'live' => true,
                ],
            ]);
        }

        return back()->with('success', 'The session has started. The room is now open.');
    }

    /**
     * Opens or refreshes the live session for the caller and returns the
     * current session state.
     *
     * For the host this opens the session if needed. For a student this
     * refreshes the live session, claims a call seat, and attaches or returns
     * the student's attendance record. Writes session, seat, and attendance data
     * as applicable.
     *
     * @param  Request  $request  Current request.
     * @param  Classroom  $classroom  Classroom that owns the session.
     * @return JsonResponse JSON body contains `data` with `session`, `live`, `state`, `starts_at`, `title`, `board`, and `attendance`.
     */
    public function touch(Request $request, Classroom $classroom): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->authorize('joinCall', $classroom);

        $role = (int) $classroom->instructor_id === (int) $user->getKey() ? 'host' : 'participant';

        $session = $role === 'host'
            ? $this->sessions->open($classroom, $user)
            : $this->sessions->touch($this->sessions->live($classroom));

        if ($session !== null) {
            $this->seats->claim($classroom, $user, $request->session()->getId());
        }

        $attendance = $session !== null && $role === 'participant'
            ? $this->attendance->payload($this->attendance->attach($classroom, $user, $session))
            : null;

        $current = $session ?? $this->sessions->nextScheduled($classroom);

        // Heartbeats arrive every few seconds. When the client already
        // holds this board session, answer with light board settings
        // instead of re-loading documents and strokes on every poll.
        $known = $request->input('session');
        $light = $session !== null && is_string($known) && $known !== '' && hash_equals($session->token, $known);

        return response()->json([
            'data' => [
                'session' => $session?->token,
                'live' => $session !== null,
                'state' => $this->sessions->stateGiven($classroom, $session, $session === null ? $current : null),
                'starts_at' => $current?->starts_at?->toIso8601String(),
                'title' => $current?->title,
                'board' => $session === null ? null : $classroom->boardOrCreate()->state($session, withDocuments: ! $light, withStrokes: ! $light),
                'attendance' => $attendance,
            ],
        ]);
    }

    /**
     * Releases the caller call seat when they leave the call page.
     *
     * The class session is not ended. Writes the seat release in the call seat
     * store.
     *
     * @param  Request  $request  Current request.
     * @param  Classroom  $classroom  Classroom that owns the session.
     * @return JsonResponse JSON body contains `data` with `live`.
     */
    public function leave(Request $request, Classroom $classroom): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->authorize('joinCall', $classroom);
        $this->seats->release($classroom, $user, $request->session()->getId());

        return response()->json([
            'data' => [
                'live' => $this->sessions->live($classroom) !== null,
            ],
        ]);
    }

    /**
     * Ends the live class session for a classroom.
     *
     * Closes the session and open attendance records in the database, clears
     * call seats and drawing permissions, and asks the realtime provider to
     * end the room. Errors from the realtime provider are reported and do not
     * change the response.
     *
     * @param  Request  $request  Current request.
     * @param  Classroom  $classroom  Classroom that owns the session.
     * @return JsonResponse JSON body contains `data` with `live` false and `ended_at`.
     */
    public function end(Request $request, Classroom $classroom): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->authorize('end', [CallSession::class, $classroom]);

        $this->sessions->endAll($classroom);
        $this->attendance->closeOpenForClassroom($classroom);
        $this->seats->clearClassroom($classroom);
        $this->draw->clear((int) $classroom->getKey());

        if ($this->realtime->configured()) {
            try {
                $this->realtime->endRoom($classroom, $request);
            } catch (Throwable $error) {
                // The session and attendance records are already closed.
                // Report the error and continue.
                report($error);
            }
        }

        return response()->json([
            'data' => [
                'live' => false,
                'ended_at' => now()->toIso8601String(),
            ],
        ]);
    }

    /**
     * Starts a new live session token for the classroom without ending the
     * current call for participants.
     *
     * Updates the session record in the database. Participants stay connected
     * and receive the new board state in the response.
     *
     * @param  Request  $request  Current request.
     * @param  Classroom  $classroom  Classroom that owns the session.
     * @return JsonResponse JSON body contains `data` with `session`, `live`, `board`, and `attendance`.
     */
    public function restart(Request $request, Classroom $classroom): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->authorize('restart', [CallSession::class, $classroom]);

        $session = $this->sessions->restart($classroom, $user);

        return response()->json([
            'data' => [
                'session' => $session->token,
                'live' => true,
                'board' => $classroom->boardOrCreate()->state($session),
                'attendance' => null,
            ],
        ]);
    }

    /**
     * Formats one call session for a JSON response.
     *
     * @param  CallSession  $session  Session to format.
     * @return array{id: int, title: string|null, description: string|null, lesson_id: int|null, state: string, starts_at: string|null, ends_at: string|null, materials: list<array{id: int, name: string, pages: int, size: int, url: string}>}
     */
    private function payload(CallSession $session): array
    {
        return [
            'id' => (int) $session->getKey(),
            'title' => $session->title,
            'description' => $session->description,
            'lesson_id' => $session->lesson_id === null ? null : (int) $session->lesson_id,
            'state' => $session->state(),
            'starts_at' => $session->starts_at?->toIso8601String(),
            'ends_at' => $session->ends_at?->toIso8601String(),
            'materials' => $session->materials->map->materialReference()->values()->all(),
        ];
    }
}
