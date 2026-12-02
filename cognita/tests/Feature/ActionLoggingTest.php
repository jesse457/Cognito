<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Controllers\WelcomeController;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class ActionLoggingTest extends TestCase
{
    public function test_controller_actions_are_logged_with_actor_outcome_and_duration(): void
    {
        Log::spy();

        $this->get('/')->assertOk();

        Log::shouldHaveReceived('info')
            ->once()
            ->withArgs(fn (string $message, array $context): bool => $message === 'http.action'
                && $context['action'] === WelcomeController::class
                && $context['route'] === 'welcome'
                && $context['method'] === 'GET'
                && $context['path'] === '/'
                && $context['status'] === 200
                && $context['user_id'] === null
                && is_float($context['duration_ms']));
    }

    public function test_failed_actions_are_logged_as_errors(): void
    {
        Route::get('/boom', fn () => throw new RuntimeException('boom'));

        Log::spy();

        $this->get('/boom')->assertInternalServerError();

        Log::shouldHaveReceived('error')
            ->withArgs(fn (string $message, array $context): bool => $message === 'http.action'
                && ($context['status'] ?? null) === 500
                && ($context['exception'] ?? null) === RuntimeException::class
                && ($context['message'] ?? null) === 'boom');
    }
}
