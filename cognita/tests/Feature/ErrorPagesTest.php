<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/__test/error/{status}', function (string $status) {
            abort((int) $status);
        })->whereNumber('status');
    }

    public function test_error_pages_show_the_status_and_a_message(): void
    {
        $cases = [
            401 => 'Your session has ended',
            403 => 'You do not have access',
            404 => 'Page not found',
            419 => 'Page expired',
            429 => 'Slow down for a moment',
            500 => 'Something went wrong',
            503 => 'Cognita is taking a short break',
        ];

        config(['app.debug' => false]);

        foreach ($cases as $status => $title) {
            $this->get("/__test/error/{$status}")
                ->assertStatus($status)
                ->assertSee($title)
                ->assertSeeText("Error code: {$status}");
        }
    }
}
