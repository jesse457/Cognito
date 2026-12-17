<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Contracts\RealtimeProvider;
use App\Enums\AssignmentSubmissionStatus;
use App\Models\Assignment;
use App\Models\CallSession;
use App\Models\Classroom;
use App\Models\User;
use App\Services\AttendanceTracker;
use App\Services\BoardSessions;
use App\Services\CallSeats;
use App\Services\CoursePayments;
use App\Services\DrawPermissions;
use App\Services\LiveKitProvider;
use App\Support\MediaResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The live group call for a class.
 *
 * The page is rendered for the class instructor and for students who joined
 * with the class key. The token endpoint mints a short-lived, voice-scoped grant
 * for the same caller; the page requests it after the Join button is pressed so
 * the microphone prompt stays tied to a user gesture.
 *
 * Nothing here knows which realtime product serves the call: the provider is
 * resolved from config/services.php and the page is handed its driver name, so
 * the browser can pick the adapter that matches.
 */
class LiveCallController extends Controller
{
    public function __construct(
        private readonly BoardSessions $sessions,
        private readonly RealtimeProvider $realtime,
        private readonly AttendanceTracker $attendance,
        private readonly CallSeats $seats,
        private readonly DrawPermissions $draw,
        private readonly CoursePayments $payments,
    ) {}

    /**
     * Shows the live call page for a classroom, including the board, payment
     * state, students, and realtime connection details.
     *
     * Creates the board record when the classroom has none. No session is
     * started by this method. The call token is requested separately after the
     * user joins.
     *
     * @param  Request  $request  Current request.
     * @param  Classroom  $classroom  Classroom that owns the call.
     * @return Response Inertia response rendering `LiveCall/Room` with payload keys `classroom`, `role`, `session`, `payment`, `viewerId`, `viewerName`, `students`, `assignments`, `board`, `canEditBoard`, `canManageBoard`, `room`, `realtime`, `canSeeAttendance`.
     */
    public function show(Request $request, Classroom $classroom): Response
    {
        /** @var User $user */
        $user = $request->user();

        // The page is available to the instructor and to enrolled students,
        // including students who have not paid for a paid course. They can see
        // the price and notify the instructor. The room token still requires
        // the joinCall policy.
        $this->authorize('viewCall', $classroom);

        $role = $this->role($user, $classroom);

        $payment = $this->payments->stateForClassroom(
            $classroom,
            $role === 'participant' ? $user : null,
        );
        $payment['can_access'] = $role === 'host' || $payment['can_access'];

        $board = $classroom->boardOrCreate();
        $session = $this->sessions->live($classroom);
        $state = $board->state($session);
        $canManageBoard = $role === 'host';
        $viewerCanDraw = in_array((int) $user->getKey(), $state['allowedDrawerIds'], true);

        // Session states: live means the instructor has the room open.
        // waiting means a session was announced but has not started.
        // passed means the session has ended. none means no session was announced.
        $announced = $session ?? $this->sessions->nextScheduled($classroom);
        $sessionState = $this->sessions->stateGiven(
            $classroom,
            $session,
            $session === null ? $announced : null,
        );

        // Loaded once and reused for the school-ID prop and the viewer's
        // display name below, instead of querying the membership twice.
        $membership = $role === 'participant' ? $classroom->membershipFor($user) : null;

        return Inertia::render('LiveCall/Room', [
            'classroom' => [
                'id' => (int) $classroom->getKey(),
                'name' => $classroom->name,
                'join_code' => $classroom->join_code,
                'course' => $classroom->course?->title,
                'instructor' => $classroom->instructor?->name,
                'requires_school_id' => $classroom->requiresSchoolId(),
                'school_id_label' => $classroom->schoolIdLabel(),
            ],
            'schoolId' => $membership?->school_id,
            'role' => $role,
            'session' => [
                'state' => $sessionState,
                'id' => $announced === null ? null : (int) $announced->getKey(),
                'title' => $announced?->title,
                'description' => $announced?->description,
                'starts_at' => $announced?->starts_at?->toIso8601String(),
                'ends_at' => $announced?->ends_at?->toIso8601String(),
                'host' => $classroom->instructor?->name,
            ],
            'payment' => $payment,
            'viewerId' => (int) $user->getKey(),
            'viewerName' => $role === 'participant'
                ? $classroom->displayNameFor($user, $membership?->school_id)
                : (string) $user->name,
            'students' => $this->students($classroom),
            'assignments' => $canManageBoard ? $this->assignments($classroom) : [],
            'board' => $state,
            'canEditBoard' => $canManageBoard || $viewerCanDraw,
            'canManageBoard' => $canManageBoard,
            'room' => $this->realtime->room($classroom),
            'realtime' => [
                'driver' => $this->realtime->driver(),
                'configured' => $this->realtime->configured(),
                'signalUrl' => $this->realtime->signalUrl($request),
                'secureUrl' => $this->realtime->secureUrl($request),
                'classroomId' => (int) $classroom->getKey(),
            ],
            'canSeeAttendance' => $canManageBoard,
        ]);
    }

    /**
     * Issues a realtime token for the caller to join the call and returns the
     * current board state as JSON.
     *
     * Claims a call seat. For the host this opens the session. For a student
     * this refreshes the live session and starts an attendance record. Aborts
     * with 403 when a student requests a token for a waiting, passed, or
     * missing session, with a message for that session state.
     *
     * @param  Request  $request  Current request with an optional `session` token value.
     * @param  Classroom  $classroom  Classroom that owns the call.
     * @return JsonResponse JSON body contains a `data` key with the realtime grant fields plus `session`, `board`, and `attendance`.
     */
    public function token(Request $request, Classroom $classroom): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->authorize('joinCall', $classroom);

        $role = $this->role($user, $classroom);

        // A student receives a token only for a session that is live.
        // Waiting and passed sessions do not provide a token.
        if ($role === 'participant') {
            if ($classroom->requiresSchoolId() && blank($classroom->membershipFor($user)?->school_id)) {
                abort(403, 'Your instructor requires a school ID before you can enter this session.');
            }

            $state = $this->sessions->stateFor($classroom);

            if ($state !== 'live') {
                abort(403, match ($state) {
                    'waiting' => 'The session has not started yet. Please wait for the instructor to open the room.',
                    'passed' => 'This session has ended and cannot be rejoined.',
                    default => 'The instructor has not announced a session yet. Please wait for a session to be scheduled.',
                });
            }
        }

        $session = $request->string('session')->toString();
        $session = preg_match(LiveKitProvider::SESSION_PATTERN, $session) === 1 ? $session : null;

        $grant = $this->realtime->grant($user, $classroom, $role, $session, $request);

        $this->seats->claim($classroom, $user, $request->session()->getId());

        // Joining opens the room for the host. For a student it joins the live
        // session. The response includes the current board state.
        $room = $role === 'host'
            ? $this->sessions->open($classroom, $user)
            : $this->sessions->touch($this->sessions->live($classroom));

        // The page props already carried the full board. When the client
        // still holds this board session, answer with light settings
        // instead of loading documents and strokes a second time.
        $knownBoardSession = $request->string('board_session')->toString();
        $light = $room !== null && $knownBoardSession !== '' && hash_equals($room->token, $knownBoardSession);

        return response()->json([
            'data' => [
                ...$grant,
                'session' => $room?->token,
                'board' => $classroom->boardOrCreate()->state($room, withDocuments: ! $light, withStrokes: ! $light),
                'attendance' => $role === 'participant' && $room !== null
                    ? $this->startAttendance($classroom, $user, $room)
                    : null,
            ],
        ]);
    }

    /**
     * Records the school identifier a student must provide before entering a
     * session when the instructor requires one.
     *
     * Saves the identifier on the student's classroom membership. Returns the
     * stored value as JSON, or redirects back with a success flash message.
     *
     * @param  Request  $request  Request with a `school_id` value.
     * @param  Classroom  $classroom  Classroom that owns the call.
     * @return JsonResponse|RedirectResponse JSON responses contain a `data` key with the stored `school_id`.
     */
    public function schoolId(Request $request, Classroom $classroom): JsonResponse|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->authorize('joinCall', $classroom);

        /** @var array{school_id: string} $data */
        $data = $request->validate([
            'school_id' => ['required', 'string', 'max:120'],
        ]);

        $membership = $classroom->membershipFor($user);

        if ($membership === null) {
            abort(403, 'Only students in this class can record a school ID.');
        }

        $membership->forceFill(['school_id' => trim($data['school_id'])])->save();

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'data' => ['school_id' => $membership->school_id],
            ]);
        }

        return back()->with('success', 'Your school ID was saved. You can join the session now.');
    }

    /**
     * Returns a connection diagnostic report for the caller address, which the
     * browser shows when joining the call fails.
     *
     * No database records are written.
     *
     * @param  Request  $request  Current request.
     * @param  Classroom  $classroom  Classroom that owns the call.
     * @return JsonResponse JSON body contains a `data` key with the diagnostic report from the realtime provider.
     */
    public function doctor(Request $request, Classroom $classroom): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->authorize('joinCall', $classroom);

        return response()->json([
            'data' => $this->realtime->diagnose(
                $request,
                route('call.show', ['classroom' => $classroom->getKey()], false),
            ),
        ]);
    }

    /**
     * Returns `host` when the user owns the classroom and `participant`
     * otherwise.
     *
     * @param  User  $user  User requesting the call.
     * @param  Classroom  $classroom  Classroom that owns the call.
     * @return string Either `host` or `participant`.
     */
    private function role(User $user, Classroom $classroom): string
    {
        return (int) $classroom->instructor_id === (int) $user->getKey() ? 'host' : 'participant';
    }

    /**
     * Lists the students in a classroom with their current drawing permission.
     * When the class collects school IDs, each student's display name carries
     * the recorded school ID (e.g. "Jane Doe (SCH-123)").
     *
     * @param  Classroom  $classroom  Classroom whose students are listed.
     * @return list<array{id: int, name: string, display_name: string, school_id: string|null, can_draw: bool}>
     */
    private function students(Classroom $classroom): array
    {
        $permissions = $this->draw->allowed((int) $classroom->getKey());
        $schoolIds = $classroom->memberships()
            ->get(['student_id', 'school_id'])
            ->keyBy('student_id');

        return $classroom->students()
            ->orderBy('users.name')
            ->get(['users.id', 'users.name'])
            ->map(static fn (User $student): array => [
                'id' => (int) $student->getKey(),
                'name' => (string) $student->name,
                'display_name' => $classroom->displayNameFor($student, $schoolIds->get((int) $student->getKey())?->school_id),
                'school_id' => $classroom->requiresSchoolId()
                    ? $schoolIds->get((int) $student->getKey())?->school_id
                    : null,
                'can_draw' => in_array((int) $student->getKey(), $permissions, true),
            ])
            ->values()
            ->all();
    }

    /**
     * Lists assignments for a classroom with submission counts.
     *
     * @param  Classroom  $classroom  Classroom whose assignments are listed.
     * @return list<array<string, mixed>>
     */
    private function assignments(Classroom $classroom): array
    {
        return $classroom->assignments()
            ->withCount([
                'submissions',
                'submissions as graded_count' => fn ($query) => $query->where('status', AssignmentSubmissionStatus::Graded),
            ])
            ->orderByRaw('due_at is null')
            ->orderBy('due_at')
            ->orderByDesc('id')
            ->get()
            ->map(static fn (Assignment $assignment): array => [
                'id' => (int) $assignment->getKey(),
                'title' => $assignment->title,
                'due_at' => $assignment->due_at?->toIso8601String(),
                'overdue' => $assignment->isOverdue(),
                'max_points' => (int) $assignment->max_points,
                'submissions_count' => (int) $assignment->submissions_count,
                'graded_count' => (int) $assignment->graded_count,
                'file_name' => $assignment->file_name,
                'mime_type' => $assignment->mime_type,
                'preview_kind' => MediaResponse::previewKind($assignment->mime_type, $assignment->file_name),
                'has_file' => $assignment->file_path !== null,
            ])
            ->values()
            ->all();
    }

    /**
     * Starts attendance for a student in a call session and returns its client
     * payload.
     *
     * @param  Classroom  $classroom  Classroom that owns the call.
     * @param  User  $user  Student joining the call.
     * @param  CallSession  $session  Live call session.
     * @return array{id: int, ping_url: string, leave_url: string}
     */
    private function startAttendance(Classroom $classroom, User $user, CallSession $session): array
    {
        return $this->attendance->payload($this->attendance->start($classroom, $user, $session));
    }
}
