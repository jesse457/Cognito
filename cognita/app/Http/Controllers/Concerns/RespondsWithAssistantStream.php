<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use App\Services\StudyAssistant;
use Generator;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The one response shape every role assistant uses.
 *
 * Browsers that ask for text/event-stream get the start/delta/notice/done
 * protocol ({@see StudyAssistant}); everyone else gets the
 * buffered answer as JSON.
 */
trait RespondsWithAssistantStream
{
    /**
     * @param  Generator<int, array<string, mixed>>  $stream
     * @param  callable(): array{answer: string, source: string, context: array<string, mixed>, notice: string|null}  $answer
     */
    protected function assistantResponse(Generator $stream, callable $answer, string $accept = ''): JsonResponse|StreamedResponse
    {
        if (str_contains($accept, 'text/event-stream')) {
            return response()->stream(function () use ($stream): void {
                foreach ($stream as $event) {
                    $payload = json_encode($event, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

                    if ($payload === false) {
                        continue;
                    }

                    echo 'data: '.$payload."\n\n";

                    if (ob_get_level() > 0) {
                        ob_flush();
                    }

                    flush();
                }
            }, headers: [
                'Content-Type' => 'text/event-stream',
                'Cache-Control' => 'no-cache, no-transform',
                'X-Accel-Buffering' => 'no',
            ]);
        }

        return response()->json(['data' => $answer()]);
    }
}
