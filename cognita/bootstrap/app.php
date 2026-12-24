<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LogAction;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Spatie\Permission\Middleware\RoleMiddleware;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\HttpResponseException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withBroadcasting(
        channels: __DIR__.'/../routes/channels.php',
        attributes: ['middleware' => ['web']],
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // This middleware records every controller action with its actor,
        // outcome, and duration.
        $middleware->append(LogAction::class);

        $middleware->alias([
            // This alias registers the Spatie role middleware. It is used as
            // role:admin or role:student|instructor.
            'role' => RoleMiddleware::class,
        ]);

        // This middleware shares the signed-in user and flash messages with
        // every Inertia page.
        $middleware->web(append: [HandleInertiaRequests::class]);

        // Payment webhook routes are exempt from CSRF token validation.
        // Requests to these routes are authenticated by the provider
        // signature.
        $middleware->validateCsrfTokens(except: ['webhooks/*']);

        // Forwarded headers are trusted only from the local proxy and the
        // private network ranges listed here. The local HTTPS forwarder
        // serves the app to phones on the local network. Without this
        // setting, the app would read the first plain HTTP hop and generate
        // http asset and WebSocket URLs on an HTTPS page.
        $middleware->trustProxies(at: [
            '127.0.0.1',
            '::1',
            '10.0.0.0/8',
            '172.16.0.0/12',
            '192.168.0.0/16',
        ], headers: Request::HEADER_X_FORWARDED_FOR
            | Request::HEADER_X_FORWARDED_HOST
            | Request::HEADER_X_FORWARDED_PORT
            | Request::HEADER_X_FORWARDED_PROTO
            | Request::HEADER_X_FORWARDED_PREFIX);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->expectsJson(),
        );

        // The strokes field is not flashed back on validation errors. The
        // call page fetches board data as JSON.
        $exceptions->dontFlash(['strokes']);

        // Server errors do not show system details to non admin users.
        // Unless debug mode is on or the signed-in user is an administrator,
        // a 5xx response contains only a generic message and the branded
        // error page. The framework still writes the real exception to the
        // log.
        $exceptions->renderable(function (Throwable $exception, Request $request) {
            // These exceptions are part of normal request handling and have
            // framework responses: authentication redirects/401s, validation
            // redirects/422s, and explicit HTTP responses.
            if ($exception instanceof AuthenticationException
                || $exception instanceof ValidationException
                || $exception instanceof HttpResponseException) {
                return null;
            }

            $status = $exception instanceof HttpExceptionInterface
                ? $exception->getStatusCode()
                : 500;

            if ($status < 500) {
                return null;
            }

            $user = $request->user();

            if (config('app.debug') || ($user !== null && $user->isAdmin())) {
                return null;
            }

            $message = 'Something went wrong on our side. Please try again in a moment. If the problem keeps happening, contact support.';

            if ($request->header('X-Inertia') !== null) {
                return Inertia::render('Error', [
                    'status' => $status,
                    'title' => $status === 503 ? 'Cognita is taking a short break' : 'Something went wrong',
                    'message' => $message,
                ])->toResponse($request)->setStatusCode($status);
            }

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], $status);
            }
            if (view()->exists("errors.{$status}")) {
                return response()->view("errors.{$status}", [], $status);
            }

            return response()->view('errors.minimal', [
                'code' => $status,
                'title' => 'Something went wrong',
                'message' => $message,
            ], $status);
        });
    })->create();
