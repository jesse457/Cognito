<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

/**
 * Base controller for all HTTP controllers in the application. It provides
 * the AuthorizesRequests trait.
 */
abstract class Controller
{
    use AuthorizesRequests;
}
