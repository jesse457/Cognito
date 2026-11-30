<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Community moderation
    |--------------------------------------------------------------------------
    |
    | Every new post and answer is classified by the Laravel AI SDK. A post at
    | or above the threshold is hidden from the community at once and placed in
    | the administrator's queue. With no provider key configured moderation is
    | skipped; a provider outage never blocks a learner.
    |
    */

    'enabled' => (bool) env('MODERATION_ENABLED', true),

    'provider' => env('MODERATION_PROVIDER'),

    'model' => env('MODERATION_MODEL'),

    'timeout' => (int) env('MODERATION_TIMEOUT', 8),

    // The model's "unsafe" probability, 0-100. At or above this score the post
    // and its photos are hidden immediately.
    'threshold' => (int) env('MODERATION_THRESHOLD', 50),

];
