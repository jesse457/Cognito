<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Writes one structured log entry for each controller action after the
 * response is produced.
 */
class LogAction
{
    /**
     * Runs the next handler and writes one structured log entry for the
     * action.
     *
     * Writes a log record only. Errors thrown by the next handler are logged
     * and rethrown. Responses that carry an exception are logged with that
     * exception details.
     *
     * @param  Request  $request  Current request.
     * @param  Closure(Request): (Response)  $next  Next handler in the middleware pipeline.
     * @return Response Response returned by the next handler.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $startedAt = hrtime(true);

        try {
            $response = $next($request);
        } catch (Throwable $exception) {
            $this->writeLog($request, 500, $startedAt, $exception);

            throw $exception;
        }

        // Responses may carry the thrown exception. Read it so failed
        // actions are logged with error details.
        $exception = $response->exception ?? null;

        $this->writeLog(
            $request,
            $response->getStatusCode(),
            $startedAt,
            $exception instanceof Throwable ? $exception : null,
        );

        return $response;
    }

    private function writeLog(Request $request, int $status, int $startedAt, ?Throwable $exception = null): void
    {
        $route = $request->route();
        $action = $route?->getActionName();

        $context = [
            'action' => $action === 'Closure' ? $route?->getName() : $action,
            'route' => $route?->getName(),
            'method' => $request->method(),
            'path' => $request->path(),
            'status' => $status,
            'duration_ms' => round((hrtime(true) - $startedAt) / 1_000_000, 2),
            'user_id' => $request->user()?->getAuthIdentifier(),
            'ip' => $request->ip(),
        ];

        if ($exception !== null) {
            $context['exception'] = $exception::class;
            $context['message'] = $exception->getMessage();
        }

        match (true) {
            $status >= 500 => Log::error('http.action', $context),
            $status >= 400 => Log::warning('http.action', $context),
            default => Log::info('http.action', $context),
        };
    }
}
