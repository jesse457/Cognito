<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Payments
    |--------------------------------------------------------------------------
    |
    | Stripe Checkout collects every card payment on the Cognita account. The
    | platform fee is recorded here, and the instructor's share stays in their
    | platform balance until a withdrawal transfers it to their Stripe account.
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
