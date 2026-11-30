<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\StripePayments;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Stripe's signed payment notifications.
 *
 * The webhook is the only place a card payment becomes real: Checkout returning
 * to the app is just a browser redirect, so the enrolment is marked paid here.
 */
class StripeWebhookController extends Controller
{
    public function __invoke(Request $request, StripePayments $stripe): Response
    {
        try {
            $stripe->webhook($request);
        } catch (Throwable $exception) {
            report($exception);

            return response('Invalid webhook.', 400);
        }

        return response()->noContent();
    }
}
