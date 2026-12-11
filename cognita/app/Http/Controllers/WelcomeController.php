<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

/**
 * Shows the public welcome page. Signed-in visitors are redirected by the
 * frontend to their role home page.
 */
class WelcomeController extends Controller
{
    /**
     * Shows the public welcome page.
     *
     * No database records are written.
     *
     * @return Response Inertia response rendering `Welcome` with no payload keys.
     */
    public function __invoke(): Response
    {
        return Inertia::render('Welcome');
    }
}
