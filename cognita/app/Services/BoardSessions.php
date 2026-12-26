<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\LiveSessionStatus;
use App\Models\CallSession;
use App\Models\Classroom;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Manages the live session and board state for a classroom.
 *
 * This service determines which room a classroom is in at a given time. Only the instructor opens a room. A student who arrives before the instructor waits in the waiting room of the announced session and does not open a room. A session that has ended, or whose window closed without opening, cannot be rejoined. Losing a network connection, leaving the page or reconnecting does not close a live session. Restarting the board creates a new session token within the same call session. Attendance uses the session row to keep one attendance record per student for the lesson.
 */
class BoardSessions
{
    /** Creates the service with the drawing permissions service and the live board store. */
    public function __construct(
        private readonly DrawPermissions $permissions,
        private readonly LiveBoardStore $boardStore,
    ) {}

    /** Returns the live session for the classroom, or null if the instructor has not opened a room. This method reads from the database. */
    public function live(Classroom $classroom): ?CallSession
    {
        return $classroom->callSessions()
            ->where('status', LiveSessionStatus::Live)
            ->whereNull('ended_at')
            ->latest('id')
            ->first();
    }

    /**
     * Returns the ids of the given classrooms that currently have a live room. The check is performed in one database query. The rule is the same rule used by {@see self::live()}.
     *
     * @param  iterable<int>  $classroomIds
     * @return list<int> ids of the classrooms with an open room
     */
    public function liveAmong(iterable $classroomIds): array
    {
        $ids = collect($classroomIds)->map(static fn ($id): int => (int) $id)->all();

        if ($ids === []) {
            return [];
        }

        return CallSession::query()
            ->whereIn('classroom_id', $ids)
            ->where('status', LiveSessionStatus::Live)
            ->whereNull('ended_at')
            ->distinct()
            ->pluck('classroom_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * Returns the next session announced by the instructor for the classroom, whether or not it is due to start yet. A student who enters this session waits in the waiting room until the instructor starts it. This method reads from the database.
     */
    public function nextScheduled(Classroom $classroom): ?CallSession
    {
        return $classroom->callSessions()
            ->with('materials')
            ->where('status', LiveSessionStatus::Scheduled)
            ->where(static function ($query): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>', now());
            })
            ->orderBy('starts_at')
            ->orderBy('id')
            ->first();
    }

    /**
     * Returns the next announced session for each given classroom, keyed by classroom id. The check is performed in one database query. The rule is the same rule used by {@see self::nextScheduled()}.
     *
     * @param  iterable<int>  $classroomIds
     * @return Collection<int, CallSession> keyed by classroom id
     */
    public function nextScheduledAmong(iterable $classroomIds): Collection
    {
        $ids = collect($classroomIds)->map(static fn ($id): int => (int) $id)->all();

        if ($ids === []) {
            return collect();
        }

        return CallSession::query()
            ->with('materials')
            ->whereIn('classroom_id', $ids)
            ->where('status', LiveSessionStatus::Scheduled)
            ->where(static function ($query): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>', now());
            })
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get()
            ->unique('classroom_id')
            ->keyBy('classroom_id');
    }

    /**
     * Returns whether a session was announced, its window closed, and it was never started. This method reads from the database.
     */
    public function hasMissed(Classroom $classroom): bool
    {
        return $classroom->callSessions()
            ->where('status', LiveSessionStatus::Scheduled)
            ->whereNotNull('ends_at')
            ->where('ends_at', '<', now())
            ->exists();
    }

    /** Returns the most recent completed session for the classroom, or null if there is none. This method reads from the database. */
    public function lastEnded(Classroom $classroom): ?CallSession
    {
        return $classroom->callSessions()
            ->where('status', LiveSessionStatus::Completed)
            ->latest('id')
            ->first();
    }

    /**
     * Returns the state of the classroom room as shown to a student. Returns "live" if the instructor has the room open. Returns "waiting" if a session was announced and has not started yet. Returns "passed" if the session is over and cannot be rejoined. Returns "none" if the instructor has not announced a session. This method reads from the database.
     */
    public function stateFor(Classroom $classroom): string
    {
        $live = $this->live($classroom);

        if ($live !== null) {
            return 'live';
        }

        return $this->stateGiven($classroom, null, $this->nextScheduled($classroom));
    }

    /**
     * Returns the room state for a classroom when the live and scheduled sessions have already been resolved by the caller. This avoids repeating database queries during call heartbeats.
     */
    public function stateGiven(Classroom $classroom, ?CallSession $live, ?CallSession $scheduled): string
    {
        if ($live !== null) {
            return 'live';
        }

        if ($scheduled !== null) {
            return 'waiting';
        }

        if ($this->hasEndedOrMissed($classroom)) {
            return 'passed';
        }

        return 'none';
    }

    /** Returns whether any session for the classroom has ended or was missed, in one query. */
    public function hasEndedOrMissed(Classroom $classroom): bool
    {
        return $classroom->callSessions()
            ->where(static function ($query): void {
                $query->where('status', LiveSessionStatus::Completed)
                    ->orWhere(static function ($missed): void {
                        $missed->where('status', LiveSessionStatus::Scheduled)
                            ->whereNotNull('ends_at')
                            ->where('ends_at', '<', now());
                    });
            })
            ->exists();
    }

    /**
     * Creates a scheduled session for a classroom with a title, a start time and an end time. Only the instructor calls this method. Students can enter only sessions that have been created. This method writes the session to the database.
     */
    public function schedule(
        Classroom $classroom,
        User $host,
        ?string $title,
        Carbon $startsAt,
        ?Carbon $endsAt = null,
        ?string $description = null,
        ?int $lessonId = null,
    ): CallSession {
        return $classroom->callSessions()->create([
            'course_id' => $classroom->course_id,
            'lesson_id' => $lessonId,
            'title' => $title === null || trim($title) === '' ? null : trim($title),
            'description' => $description === null || trim($description) === '' ? null : trim($description),
            'starts_at' => $startsAt,
            'ends_at' => $endsAt ?? $startsAt->copy()->addHour(),
            'status' => LiveSessionStatus::Scheduled,
            'token' => Str::random(20),
            'opened_by' => $host->getKey(),
            'last_seen_at' => $startsAt,
        ]);
    }

    /**
     * Returns the live session for the classroom, or opens a new live session if there is none. Only a host calls this method. A student who arrives first waits for the room opened by the instructor. This method runs in a database transaction and may create or update a session.
     */
    public function open(Classroom $classroom, ?User $host = null): CallSession
    {
        // Room opening is serialized across concurrent requests so that two requests cannot each create a live session.
        return DB::transaction(fn (): CallSession => $this->openUnlocked($classroom, $host), 3);
    }

    /** Returns the live session or opens a new one. Must be called inside a transaction. Takes a classroom row lock, starts a due scheduled session if one exists, and otherwise creates a live session in the database. */
    private function openUnlocked(Classroom $classroom, ?User $host): CallSession
    {
        $this->lock($classroom);

        $session = $this->live($classroom);

        if ($session !== null) {
            return $this->touch($session) ?? $session;
        }

        // A scheduled session that is already due becomes the live session.
        $due = $this->nextScheduled($classroom);

        if ($due !== null && $due->starts_at !== null && $due->starts_at->isPast() && ! $due->hasPassed()) {
            return $this->startUnlocked($classroom, $host, $due);
        }

        return $classroom->callSessions()->create([
            'course_id' => $classroom->course_id,
            'status' => LiveSessionStatus::Live,
            'starts_at' => now(),
            'token' => Str::random(20),
            'opened_by' => $host?->getKey(),
            'last_seen_at' => now(),
        ]);
    }

    /**
     * Starts an announced session now, even if it is slightly early or slightly late. This is the action used by the instructor to begin the lesson. Students waiting for the session can then join the room. This method runs in a database transaction and updates the session in the database.
     */
    public function start(Classroom $classroom, ?User $host = null, ?CallSession $session = null): CallSession
    {
        return DB::transaction(fn (): CallSession => $this->startUnlocked($classroom, $host, $session), 3);
    }

    /**
     * Starts a session without opening a transaction. Must be called inside a transaction. Takes a classroom row lock and updates the session status in the database, or opens a new live session when the class has never had a session.
     *
     * @throws ValidationException when the requested session has already ended, or when the class only has ended or missed sessions
     */
    private function startUnlocked(Classroom $classroom, ?User $host, ?CallSession $session): CallSession
    {
        $this->lock($classroom);

        $live = $this->live($classroom);

        if ($live !== null) {
            return $this->touch($live) ?? $live;
        }

        if ($session !== null && $session->hasPassed()) {
            throw ValidationException::withMessages([
                'session' => 'This session has already ended and cannot be started.',
            ]);
        }

        $session ??= $this->nextScheduled($classroom);

        if ($session === null) {
            if ($this->hasEndedOrMissed($classroom)) {
                throw ValidationException::withMessages([
                    'session' => 'This session has already ended and cannot be started.',
                ]);
            }

            return $this->openUnlocked($classroom, $host);
        }

        if ($session->hasPassed()) {
            throw ValidationException::withMessages([
                'session' => 'This session has already ended and cannot be started.',
            ]);
        }

        if (! $session->status->canTransitionTo(LiveSessionStatus::Live)) {
            throw ValidationException::withMessages([
                'session' => 'This session cannot be started.',
            ]);
        }

        $session->forceFill([
            'status' => LiveSessionStatus::Live,
            'opened_by' => $host?->getKey() ?? $session->opened_by,
            'last_seen_at' => now(),
            'ended_at' => null,
        ])->save();

        return $session;
    }

    /** Takes a database row lock on the classroom. Room opening uses this lock to prevent concurrent requests from creating more than one live session. */
    private function lock(Classroom $classroom): void
    {
        Classroom::query()->whereKey($classroom->getKey())->lockForUpdate()->first();
    }

    /** Updates the last seen time of a live session in the database. Does not decide whether the session should still exist. Returns the updated session, or null if the given session is null or is not live. */
    public function touch(?CallSession $session): ?CallSession
    {
        if ($session === null || ! $session->isLive()) {
            return null;
        }

        $session->forceFill(['last_seen_at' => now()])->save();

        return $session;
    }

    /** Ends a live session. Called only when the instructor explicitly ends the class. Updates the session in the database, clears drawing permissions for the classroom in the cache, and deletes the stored board strokes for the session from the cache. */
    public function end(?CallSession $session): void
    {
        if ($session === null || ! $session->isLive()) {
            return;
        }

        $session->forceFill([
            'status' => LiveSessionStatus::Completed,
            'ended_at' => now(),
        ])->save();

        // Drawing permissions are cleared when the session ends. The next session starts without any student able to draw.
        $this->permissions->clear((int) $session->classroom_id);

        // Stored board strokes are deleted when the session ends. The next session starts with an empty board.
        $this->boardStore->clear((int) $session->classroom_id, $session->token);
    }

    /** Ends every open live session for the classroom. Updates the database and clears cache data through end() for each session. */
    public function endAll(Classroom $classroom): void
    {
        $classroom->callSessions()
            ->where('status', LiveSessionStatus::Live)
            ->whereNull('ended_at')
            ->get()
            ->each(fn (CallSession $session) => $this->end($session));
    }

    /**
     * Starts a new board room within the same call session by replacing the session token. Attendance and the call session are kept. The new token causes browsers to clear their board drawings. The board surface and selected document are kept. This method updates the session in the database and deletes stored board strokes for the previous token from the cache.
     */
    public function restart(Classroom $classroom, ?User $host = null): CallSession
    {
        $session = $this->live($classroom);

        if ($session === null) {
            return $this->open($classroom, $host);
        }

        $previousToken = $session->token;

        // The new token starts a new board in the same session. Stored strokes for the previous token are deleted.
        $this->boardStore->clear((int) $session->classroom_id, $previousToken);

        $session->forceFill([
            'token' => Str::random(20),
            'last_seen_at' => now(),
        ])->save();

        return $session;
    }

    /**
     * Returns the sessions for a classroom, newest first. Used by the instructor and by students waiting for a session. This method reads from the database.
     *
     * @return Collection<int, CallSession>
     */
    public function history(Classroom $classroom, int $limit = 12)
    {
        return $classroom->callSessions()
            ->with('materials')
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }
}
