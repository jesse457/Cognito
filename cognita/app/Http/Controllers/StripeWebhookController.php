<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\StripePayments;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Receives signed Stripe payment notifications. A card payment is
 * confirmed here when Stripe sends the webhook event.
 */
class StripeWebhookController extends Controller
{
    /**
     * Handles one signed Stripe webhook notification.
     *
     * The Stripe service verifies the signature and updates payment records in
     * the database. Returns status 204 with no content on success. Returns
     * status 400 when the webhook cannot be processed.
     *
     * @param  Request  $request  Webhook request with Stripe signature headers.
     * @param  StripePayments  $stripe  Service that verifies and applies the webhook event.
     */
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
