<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use Generator;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Builds assistant responses for the role assistant controllers. Requests
 * that accept text/event-stream receive streamed events. Other requests
 * receive the buffered answer as JSON.
 */
trait RespondsWithAssistantStream
{
    /**
     * Returns an assistant answer as a streamed response or as buffered JSON.
     *
     * When the client accepts text/event-stream, each event from the stream is
     * sent as a server-sent event. Otherwise the callable answer is returned
     * as JSON. No database records are written by this method.
     *
     * @param  Generator<int, array<string, mixed>>  $stream  Stream of JSON-ready assistant events.
     * @param  callable(): array{answer: string, source: string, context: array<string, mixed>, notice: string|null}  $answer  Callable that returns the buffered answer.
     * @param  string  $accept  Accept header of the current request.
     * @return JsonResponse|StreamedResponse JSON responses contain a `data` key with `answer`, `source`, `context`, and `notice`.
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
