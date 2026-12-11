<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Payments
    |--------------------------------------------------------------------------
    |
    | Stripe Checkout collects card payments on the Cognita Stripe account.
    | The platform fee percent is set in this file. The instructor share
    | remains in the instructor platform balance until a withdrawal sends
    | it to the instructor Stripe account.
    |
    */

    'stripe' => [
        'secret' => env('STRIPE_SECRET_KEY'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        'base_url' => env('STRIPE_BASE_URL', 'https://api.stripe.com'),
        'country' => env('STRIPE_COUNTRY', 'US'),
    ],

    'platform_fee_percent' => (float) env('PAYMENTS_PLATFORM_FEE_PERCENT', 5),

];
