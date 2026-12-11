<?php

declare(strict_types=1);

namespace App\Services;

use App\Ai\Agents\AdminAssistantAgent;
use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\LiveSessionStatus;
use App\Enums\PaymentStatus;
use App\Enums\PayoutStatus;
use App\Enums\TransactionStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\CallSession;
use App\Models\Classroom;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\PaymentTransaction;
use App\Models\Payout;
use App\Models\User;
use App\Services\Concerns\AssistantPrompts;
use Generator;
use Throwable;

/**
 * Provides the administrator assistant.
 *
 * The assistant answers questions from a snapshot of platform aggregate counts and totals. The snapshot is recomputed for each question. It contains no credentials and no individual user records. The assistant does not modify data.
 */
class AdminAssistant
{
    use AssistantPrompts;

    /** Creates the assistant with the learning AI service. */
    public function __construct(private LearningAi $ai) {}

    /**
     * Answers an administrator question. Uses the AI provider if it is enabled and available. Otherwise, returns a local answer built from the current snapshot. Reads aggregate data from the database.
     *
     * @param  list<array{role: string, text: string}>  $history
     * @return array{answer: string, source: 'ai'|'local', context: array<string, mixed>, notice: string|null}
     */
    public function answer(string $question, array $history = []): array
    {
        return $this->resolveFor($question, $history);
    }

    /**
     * Streams an answer to an administrator question as a sequence of events. The events have the types start, delta, notice and done.
     *
     * @param  list<array{role: string, text: string}>  $history
     * @return Generator<int, array<string, mixed>>
     */
    public function stream(string $question, array $history = []): Generator
    {
        yield ['type' => 'start'];

        $result = $this->resolveFor($question, $history);

        foreach (str_split($result['answer'], 160) as $chunk) {
            yield ['type' => 'delta', 'text' => $chunk];
        }

        if ($result['notice'] !== null) {
            yield ['type' => 'notice', 'message' => $result['notice']];
        }

        yield ['type' => 'done', 'source' => $result['source'], 'context' => $result['context']];
    }

    /**
     * Returns the current platform aggregate counts and totals. The result is used in the model prompt and on the page. This method reads from the database.
     *
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        // One grouped query is used for each dimension instead of one count query for each group.
        $usersByRole = User::query()->selectRaw('role, count(*) as aggregate')->groupBy('role')->pluck('aggregate', 'role');
        $usersByStatus = User::query()->selectRaw('status, count(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');
        $coursesByStatus = Course::query()->selectRaw('status, count(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');
        $enrollmentsByStatus = Enrollment::query()->selectRaw('status, count(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');
        $paymentsByStatus = PaymentTransaction::query()->selectRaw('status, count(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');
        $payoutsByStatus = Payout::query()->selectRaw('status, count(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');
        $sessionsByStatus = CallSession::query()->selectRaw('status, count(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');

        $bucket = static fn ($grouped, string $key): int => (int) ($grouped[$key] ?? 0);

        return [
            'users' => [
                'total' => (int) $usersByRole->sum(),
                'students' => $bucket($usersByRole, UserRole::Student->value),
                'instructors' => $bucket($usersByRole, UserRole::Instructor->value),
                'admins' => $bucket($usersByRole, UserRole::Admin->value),
                'suspended' => $bucket($usersByStatus, UserStatus::Suspended->value),
                'new_last_7_days' => (int) User::query()->where('created_at', '>=', now()->subDays(7))->count(),
            ],
            'courses' => [
                'total' => (int) $coursesByStatus->sum(),
                'published' => $bucket($coursesByStatus, CourseStatus::Published->value),
                'draft' => $bucket($coursesByStatus, CourseStatus::Draft->value),
                'archived' => $bucket($coursesByStatus, CourseStatus::Archived->value),
                'paid' => (int) Course::query()->where('is_paid', true)->count(),
            ],
            'classrooms' => (int) Classroom::query()->count(),
            'enrollments' => [
                'total' => (int) $enrollmentsByStatus->sum(),
                'active' => $bucket($enrollmentsByStatus, EnrollmentStatus::Active->value),
                'completed' => $bucket($enrollmentsByStatus, EnrollmentStatus::Completed->value),
                'awaiting_payment_confirmation' => (int) Enrollment::query()->where('payment_status', PaymentStatus::Pending)->count(),
            ],
            'payments' => [
                'succeeded_cents' => (int) PaymentTransaction::query()->where('status', TransactionStatus::Succeeded)->sum('amount_cents'),
                'pending' => $bucket($paymentsByStatus, TransactionStatus::Pending->value),
                'failed' => $bucket($paymentsByStatus, TransactionStatus::Failed->value),
            ],
            'payouts' => [
                'pending' => $bucket($payoutsByStatus, PayoutStatus::Pending->value),
                'in_transit' => $bucket($payoutsByStatus, PayoutStatus::InTransit->value),
                'paid' => $bucket($payoutsByStatus, PayoutStatus::Paid->value),
                'failed' => $bucket($payoutsByStatus, PayoutStatus::Failed->value),
            ],
            'sessions' => [
                'total' => (int) $sessionsByStatus->sum(),
                'live_now' => $bucket($sessionsByStatus, LiveSessionStatus::Live->value),
                'scheduled' => $bucket($sessionsByStatus, LiveSessionStatus::Scheduled->value),
            ],
        ];
    }

    /**
     * Resolves an answer for an administrator question. Calls the AI provider over HTTP if it is enabled. If the provider is unavailable or returns no answer, returns a local answer from the snapshot.
     *
     * @param  list<array{role: string, text: string}>  $history
     * @return array{answer: string, source: 'ai'|'local', context: array<string, mixed>, notice: string|null}
     */
    private function resolveFor(string $question, array $history = []): array
    {
        $snapshot = $this->snapshot();
        $context = ['snapshot' => $snapshot];

        $answer = null;
        $notice = null;

        if ($this->ai->enabled()) {
            try {
                $response = (new AdminAssistantAgent(
                    snapshot: $this->formatSnapshot($snapshot),
                    conversation: $this->conversationText($history),
                ))->prompt(
                    $question,
                    provider: $this->ai->provider(),
                    model: $this->ai->model(),
                    timeout: $this->timeout(),
                );

                if (trim((string) $response) !== '') {
                    $answer = trim((string) $response);
                }
            } catch (Throwable $exception) {
                report($exception);
                $notice = $this->offlineNotice();
            }
        }

        if ($answer === null) {
            $answer = $this->fallbackAnswer($question, $snapshot);

            if ($this->ai->enabled() && $notice === null) {
                $notice = $this->offlineNotice();
            }

            return ['answer' => $answer, 'source' => 'local', 'context' => $context, 'notice' => $notice];
        }

        return ['answer' => $answer, 'source' => 'ai', 'context' => $context, 'notice' => $notice];
    }

    /**
     * Returns a local answer for an administrator question from the snapshot, without calling the AI provider.
     *
     * @param  array<string, mixed>  $snapshot
     */
    private function fallbackAnswer(string $question, array $snapshot): string
    {
        $text = mb_strtolower($question);

        return match (true) {
            (bool) preg_match('/user|account|student|instructor|admin|role|sign.?up/', $text) => $this->section(
                'Accounts',
                $snapshot['users'],
                'Open **People** in the console for the account list.',
            ),
            (bool) preg_match('/course/', $text) => $this->section(
                'Courses',
                $snapshot['courses'],
                'Open **Courses** in the console to browse the catalogue.',
            ),
            (bool) preg_match('/class|live|session/', $text) => implode("\n\n", [
                '**Classes and sessions**',
                '- Classrooms: '.$snapshot['classrooms'],
                '- Sessions total: '.$snapshot['sessions']['total'].' ('.$snapshot['sessions']['live_now'].' live now, '.$snapshot['sessions']['scheduled'].' scheduled)',
                'Open **Classes** in the console for the classroom list.',
            ]),
            (bool) preg_match('/pay|revenue|payout|money|earn/', $text) => implode("\n\n", [
                '**Payments and payouts**',
                '- Successful payments collected: '.$this->money((int) $snapshot['payments']['succeeded_cents']),
                '- Payment transactions pending: '.$snapshot['payments']['pending'].', failed: '.$snapshot['payments']['failed'],
                '- Enrolments awaiting instructor confirmation: '.$snapshot['enrollments']['awaiting_payment_confirmation'],
                '- Payouts pending: '.$snapshot['payouts']['pending'].', in transit: '.$snapshot['payouts']['in_transit'].', paid: '.$snapshot['payouts']['paid'].', failed: '.$snapshot['payouts']['failed'],
                'Record-level detail lives on each instructor\'s Payouts screen and the course rosters.',
            ]),
            (bool) preg_match('/enrol/', $text) => $this->section(
                'Enrolments',
                $snapshot['enrollments'],
                'Enrolment detail lives on each course roster.',
            ),
            default => '**Platform overview** (computed just now)'."\n\n"
                .'- Users: '.$snapshot['users']['total'].' ('.$snapshot['users']['students'].' students, '.$snapshot['users']['instructors'].' instructors, '.$snapshot['users']['admins'].' admins; '.$snapshot['users']['suspended'].' suspended)'
                ."\n".'- Courses: '.$snapshot['courses']['total'].' ('.$snapshot['courses']['published'].' published, '.$snapshot['courses']['draft'].' drafts)'
                ."\n".'- Classrooms: '.$snapshot['classrooms'].' · Live sessions now: '.$snapshot['sessions']['live_now']
                ."\n".'- Payments collected: '.$this->money((int) $snapshot['payments']['succeeded_cents'])
                ."\n\nAsk about users, courses, payments, payouts or sessions for the detailed breakdown.",
        };
    }

    /**
     * Formats one snapshot section as a heading, a list of values and a pointer to the relevant console screen.
     *
     * @param  array<string, mixed>  $values
     */
    private function section(string $title, array $values, string $pointer): string
    {
        $lines = ['**'.$title.'**'];

        foreach ($values as $key => $value) {
            $lines[] = '- '.str_replace('_', ' ', $key).': '.$value;
        }

        $lines[] = $pointer;

        return implode("\n", $lines);
    }

    /** Formats an amount in cents for display, with the amount in minor units in parentheses. */
    private function money(int $cents): string
    {
        return number_format($cents / 100, 2).' (minor units: '.$cents.')';
    }

    /**
     * Formats the snapshot as text for the model prompt.
     *
     * @param  array<string, mixed>  $snapshot
     */
    private function formatSnapshot(array $snapshot): string
    {
        $lines = [];

        foreach ($snapshot as $section => $values) {
            if (is_array($values)) {
                $pairs = [];

                foreach ($values as $key => $value) {
                    $pairs[] = str_replace('_', ' ', $key).' = '.$value;
                }

                $lines[] = $section.': '.implode('; ', $pairs);
            } else {
                $lines[] = $section.': '.$values;
            }
        }

        return implode("\n", $lines);
    }

    /** Returns the configured timeout for AI provider requests, in seconds. */
    private function timeout(): int
    {
        return max(5, (int) config('services.study.tutor.timeout', 30));
    }
}
