<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StorePollRequest;
use App\Models\CallSession;
use App\Models\Classroom;
use App\Models\Poll;
use App\Models\PollResponse;
use App\Models\User;
use App\Services\BoardSessions;
use App\Support\HumanTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Live polls inside an open class session.
 *
 * The class owner creates a timed open-answer or multiple-choice poll; the
 * students in that call answer once and can change their answer until the timer
 * runs out. Results are aggregate and anonymous. A poll belongs to one call
 * session, so ending the lesson ends its polls as well.
 */
class PollController extends Controller
{
    public function __construct(
        private readonly BoardSessions $sessions,
    ) {}

    /**
     * Returns the polls of the current live session as JSON, with counts and
     * the viewer's own response.
     *
     * No database records are written. Returns an empty poll list when no
     * session is live.
     *
     * @param  Request  $request  Current request.
     * @param  Classroom  $classroom  Classroom that owns the session.
     * @return JsonResponse JSON body contains a `data` key with `polls`. Each poll has the payload from payload().
     */
    public function index(Request $request, Classroom $classroom): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->authorize('viewPolls', $classroom);

        $session = $this->sessions->live($classroom);

        if ($session === null) {
            return response()->json(['data' => ['polls' => []]]);
        }

        $polls = Poll::query()
            ->where('classroom_id', $classroom->getKey())
            ->where('call_session_id', $session->getKey())
            ->with([
                // Choice polls need option counts. The viewer's own response is also loaded.
                'options' => fn ($query) => $query->withCount('responses'),
                'responses' => fn ($query) => $query->where('user_id', $user->getKey()),
            ])
            ->withCount('responses')
            ->latest('id')
            ->limit(12)
            ->get();

        // Only open-answer polls need response bodies. Other polls use counts
        // only. Response bodies for open-answer polls are loaded in one query.
        $writtenAnswers = $this->writtenAnswers($polls);

        $host = (int) $classroom->instructor_id === (int) $user->getKey();

        return response()->json([
            'data' => [
                'polls' => $polls
                    ->map(fn (Poll $poll): array => $this->payload(
                        $poll,
                        $user,
                        $host,
                        $writtenAnswers->get((int) $poll->getKey()),
                    ))
                    ->values()
                    ->all(),
            ],
        ]);
    }

    /**
     * Creates a poll in the live session and returns it as JSON.
     *
     * Closes any poll that is still open, then creates the poll and its
     * options in the database inside one transaction. Throws a validation
     * exception on `poll` when no class session is live.
     *
     * @param  StorePollRequest  $request  Validated poll kind, question, duration, and options.
     * @param  Classroom  $classroom  Classroom that owns the session.
     * @return JsonResponse Status 201 with a `data` key containing the poll payload from payload().
     */
    public function store(StorePollRequest $request, Classroom $classroom): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->authorize('createPoll', $classroom);

        $session = $this->sessions->live($classroom);

        if ($session === null) {
            throw ValidationException::withMessages([
                'poll' => 'Please start the class before opening a poll.',
            ]);
        }

        /** @var array{kind: string, question: string, duration: int, options?: list<string>} $data */
        $data = $request->validated();

        $poll = DB::transaction(function () use ($classroom, $session, $user, $data): Poll {
            Poll::query()
                ->where('classroom_id', $classroom->getKey())
                ->where('call_session_id', $session->getKey())
                ->whereNull('closed_at')
                ->where('ends_at', '>', now())
                ->update(['closed_at' => now()]);

            $poll = Poll::query()->create([
                'classroom_id' => $classroom->getKey(),
                'call_session_id' => $session->getKey(),
                'created_by' => $user->getKey(),
                'kind' => $data['kind'],
                'question' => $data['question'],
                'ends_at' => now()->addSeconds((int) $data['duration']),
            ]);

            if ($poll->isChoice()) {
                foreach ($data['options'] ?? [] as $index => $label) {
                    $poll->options()->create([
                        'label' => $label,
                        'position' => $index,
                    ]);
                }
            }

            return $poll;
        });

        $poll->load(['options', 'responses']);

        return response()->json([
            'data' => $this->payload($poll, $user, true),
        ], 201);
    }

    /**
     * Records or changes the caller answer to the current poll and returns the
     * poll as JSON.
     *
     * Writes one response record for the user in the database. Throws a
     * validation exception when the poll is closed or when a choice poll
     * answer is not one of its options.
     *
     * @param  Request  $request  Validated `option_id` for choice polls or `body` for open-answer polls.
     * @param  Classroom  $classroom  Classroom that owns the poll.
     * @param  Poll  $poll  Poll being answered.
     * @return JsonResponse JSON body contains a `data` key with the poll payload from payload().
     */
    public function respond(Request $request, Classroom $classroom, Poll $poll): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->authorize('respondToPoll', $classroom);
        $this->assertPollInSession($classroom, $poll);
        $this->authorize('respond', $poll);

        if (! $poll->isOpen()) {
            throw ValidationException::withMessages([
                'poll' => 'This poll has closed and no longer accepts responses.',
            ]);
        }

        if ($poll->isChoice()) {
            /** @var array{option_id: int} $data */
            $data = $request->validate([
                'option_id' => ['required', 'integer'],
            ]);

            $option = $poll->options()->whereKey($data['option_id'])->first();

            if ($option === null) {
                throw ValidationException::withMessages([
                    'option_id' => 'Please choose one of the options in this poll.',
                ]);
            }

            PollResponse::query()->updateOrCreate(
                [
                    'poll_id' => $poll->getKey(),
                    'user_id' => $user->getKey(),
                ],
                [
                    'poll_option_id' => $option->getKey(),
                    'body' => null,
                ],
            );
        } else {
            /** @var array{body: string} $data */
            $data = $request->validate([
                'body' => ['required', 'string', 'max:500'],
            ]);

            PollResponse::query()->updateOrCreate(
                [
                    'poll_id' => $poll->getKey(),
                    'user_id' => $user->getKey(),
                ],
                [
                    'poll_option_id' => null,
                    'body' => $data['body'],
                ],
            );
        }

        $poll->load(['options', 'responses']);

        return response()->json([
            'data' => $this->payload($poll, $user, false),
        ]);
    }

    /**
     * Closes the current poll and returns it as JSON.
     *
     * Writes the close time in the database when the poll is still open.
     *
     * @param  Request  $request  Current request.
     * @param  Classroom  $classroom  Classroom that owns the poll.
     * @param  Poll  $poll  Poll to close.
     * @return JsonResponse JSON body contains a `data` key with the poll payload from payload().
     */
    public function close(Request $request, Classroom $classroom, Poll $poll): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->authorize('closePoll', $classroom);
        $this->assertPollInSession($classroom, $poll);
        $this->authorize('close', $poll);

        if ($poll->closed_at === null) {
            $poll->forceFill(['closed_at' => now()])->save();
        }

        $poll->load(['options', 'responses']);

        return response()->json([
            'data' => $this->payload($poll, $user, true),
        ]);
    }

    /**
     * Returns the live session and checks that the poll belongs to this
     * classroom and session.
     *
     * Aborts with 404 when no session is live or when the poll belongs to
     * another classroom or session.
     *
     * @param  Classroom  $classroom  Classroom that owns the session.
     * @param  Poll  $poll  Poll to check.
     * @return CallSession The live session for the classroom.
     */
    private function assertPollInSession(Classroom $classroom, Poll $poll): CallSession
    {
        $session = $this->sessions->live($classroom);

        abort_if($session === null, 404, 'There is no live class session.');
        abort_unless((int) $poll->classroom_id === (int) $classroom->getKey(), 404);
        abort_unless((int) $poll->call_session_id === (int) $session->getKey(), 404);

        return $session;
    }

    /**
     * Returns the written answers of the open-answer polls in the collection,
     * grouped by poll.
     *
     * @param  Collection<int, Poll>  $polls  Polls to load answers for.
     * @return Collection<int, Collection<int, PollResponse>> Responses keyed by poll ID.
     */
    private function writtenAnswers(Collection $polls): Collection
    {
        $ids = $polls
            ->reject(static fn (Poll $poll): bool => $poll->isChoice())
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if ($ids === []) {
            return collect();
        }

        return PollResponse::query()
            ->whereIn('poll_id', $ids)
            ->whereNotNull('body')
            ->orderBy('id')
            ->get(['id', 'poll_id', 'user_id', 'body'])
            ->groupBy(static fn (PollResponse $response): int => (int) $response->poll_id);
    }

    /**
     * Formats one poll for a JSON response, with option counts, written
     * answers, and the viewer's own response.
     *
     * @param  Poll  $poll  Poll to format.
     * @param  User  $viewer  User viewing the poll.
     * @param  bool  $host  Whether the viewer is the class instructor.
     * @param  Collection<int, PollResponse>|null  $answers  Written answers for open-answer polls, when preloaded.
     * @return array<string, mixed> Poll fields: id, question, kind, options, responses, my_response, total_responses, is_open, can_respond, can_close, ends_at, closed_at, seconds_remaining, and created_at.
     */
    private function payload(Poll $poll, User $viewer, bool $host, ?Collection $answers = null): array
    {
        $myResponse = $poll->responses->firstWhere('user_id', (int) $viewer->getKey());
        $open = $poll->isOpen();
        $counts = $poll->options->mapWithKeys(static function ($option) use ($poll): array {
            $count = $option->getAttribute('responses_count');

            return [
                (int) $option->getKey() => (int) ($count
                    ?? $poll->responses->where('poll_option_id', $option->getKey())->count()),
            ];
        });

        return [
            'id' => (int) $poll->getKey(),
            'question' => $poll->question,
            'kind' => $poll->kind,
            'options' => $poll->isChoice()
                ? $poll->options
                    ->map(static fn ($option): array => [
                        'id' => (int) $option->getKey(),
                        'label' => $option->label,
                        'count' => (int) ($counts[$option->getKey()] ?? 0),
                    ])
                    ->values()
                    ->all()
                : [],
            'responses' => $poll->isChoice()
                ? []
                : ($answers ?? $poll->responses)
                    ->pluck('body')
                    ->filter(static fn ($body): bool => is_string($body) && trim($body) !== '')
                    ->values()
                    ->all(),
            'my_response' => $myResponse === null
                ? null
                : [
                    'option_id' => $myResponse->poll_option_id,
                    'body' => $myResponse->body,
                ],
            'total_responses' => (int) ($poll->responses_count ?? $poll->responses->count()),
            'is_open' => $open,
            'can_respond' => ! $host && $open,
            'can_close' => $host && $open,
            'ends_at' => $poll->ends_at->toIso8601String(),
            'closed_at' => $poll->closed_at?->toIso8601String(),
            'seconds_remaining' => $poll->secondsRemaining(),
            'created_at' => HumanTime::ago($poll->created_at),
        ];
    }
}
