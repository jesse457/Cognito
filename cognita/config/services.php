<?php

use App\Services\LiveKitProvider;

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'livekit' => [
        /*
         * Where the browser is told to connect.
         *
         * "auto" is the default and the reason a laptop, a phone on the same
         * Wi-Fi and a tunnelled visitor all work without editing anything: the
         * host comes from the address the page was opened on, so a device that
         * can load the app can always reach the call server next to it. Set
         * url_mode=fixed (plus an explicit url) only when the browser must be
         * sent somewhere the page host cannot describe, such as a hosted
         * LiveKit Cloud project.
         */
        'url' => env('LIVEKIT_URL'),
        'url_mode' => env('LIVEKIT_URL_MODE', 'auto'),

        // Port the browser dials over ws://. With a TLS front the page is https
        // and the signal travels as wss:// on the page's own port instead.
        'port' => (int) env('LIVEKIT_PORT', 7880),
        'secure_port' => (int) env('LIVEKIT_SECURE_PORT', 0),

        // Port the local TLS front listens on, for telling a phone that reached
        // the app over plain HTTP where to go for a working microphone.
        'tls_port' => (int) env('LIVEKIT_TLS_PORT', 0),

        // TURN (UDP) answers an unauthenticated STUN binding request, so the
        // health check can prove the media path end to end.
        'turn_port' => (int) env('LIVEKIT_TURN_PORT', 3478),

        'api_key' => env('LIVEKIT_API_KEY'),
        'api_secret' => env('LIVEKIT_API_SECRET'),
        'token_ttl' => (int) env('LIVEKIT_TOKEN_TTL', 3600),
        'room_prefix' => env('LIVEKIT_ROOM_PREFIX', 'cognita-class'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Realtime provider
    |--------------------------------------------------------------------------
    |
    | The group call is served by whichever provider class is named here.
    | Everything the app needs from that class is declared in
    | App\Contracts\RealtimeProvider, so replacing LiveKit with another SFU is
    | a new adapter plus one line.
    |
    | The browser makes the same choice from the `driver` prop: each driver has
    | a client adapter in resources/js/realtime.
    |
    |   livekit  - the bundled adapter, served by .dev/livekit.sh in development
    |   local    - browser-only fallback: board over BroadcastChannel, no voice
    |
    */
    'realtime' => [
        'driver' => env('REALTIME_DRIVER', 'livekit'),

        'drivers' => [
            'livekit' => LiveKitProvider::class,
        ],
    ],

    'study' => [
        /*
        |--------------------------------------------------------------------------
        | Study AI
        |--------------------------------------------------------------------------
        |
        | The tutor and the per-lesson assessments both use the Laravel AI SDK.
        | Leave the provider blank to use the SDK's default text provider. When no
        | provider key is configured the app falls back to deterministic local
        | questions and answers, so lessons and tests still work offline.
        |
        */

        'enabled' => env('STUDY_AI_ENABLED', true),

        'provider' => env('STUDY_AI_PROVIDER'),

        'model' => env('STUDY_AI_MODEL'),

        'timeout' => (int) env('STUDY_AI_TIMEOUT', 30),

        // Provider-specific request options, keyed by AI provider name. The
        // default keeps NVIDIA NIM's reasoning models in answer mode instead of
        // spending the token budget on hidden chain-of-thought.
        'provider_options' => [
            'openai-compatible' => json_decode((string) env('STUDY_AI_OPENAI_COMPATIBLE_OPTIONS', '[]'), true) ?: [],
        ],

        'assessment' => [
            // How many multiple-choice questions a standard lesson assessment asks.
            'questions_per_lesson' => (int) env('STUDY_ASSESSMENT_QUESTIONS_PER_LESSON', 5),

            // A lesson that takes a large share of the course also gets an essay.
            'major_lesson' => [
                'min_words' => (int) env('STUDY_ASSESSMENT_MAJOR_MIN_WORDS', 350),
                'average_multiple' => (float) env('STUDY_ASSESSMENT_MAJOR_AVERAGE_MULTIPLE', 1.5),
                'course_share' => (float) env('STUDY_ASSESSMENT_MAJOR_COURSE_SHARE', 0.2),
                'quiz_questions' => (int) env('STUDY_ASSESSMENT_MAJOR_QUIZ_QUESTIONS', 4),
                'essay_questions' => (int) env('STUDY_ASSESSMENT_MAJOR_ESSAY_QUESTIONS', 1),
            ],

            // Local essay grading is used when the AI provider is unavailable.
            'essay' => [
                'min_words' => (int) env('STUDY_ASSESSMENT_ESSAY_MIN_WORDS', 20),
                'keyword_threshold' => (float) env('STUDY_ASSESSMENT_ESSAY_KEYWORD_THRESHOLD', 0.35),
            ],

            // How much of each lesson body is sent to the assessment model.
            'excerpt_characters' => (int) env('STUDY_ASSESSMENT_EXCERPT', 1600),

            // A score at or above this percentage is a pass.
            'pass_percent' => (int) env('STUDY_ASSESSMENT_PASS_PERCENT', 70),
        ],

        'auto_complete' => [
            // A video is complete once this share of its stated duration is watched.
            'video_ratio' => (float) env('STUDY_VIDEO_COMPLETE_RATIO', 0.9),

            // A quiz lesson uses the same idea against its estimated duration.
            'quiz_ratio' => (float) env('STUDY_QUIZ_COMPLETE_RATIO', 0.8),

            // No lesson completes instantly, even a very short one.
            'min_seconds' => (int) env('STUDY_MIN_COMPLETE_SECONDS', 20),

            'reading_words_per_minute' => (int) env('STUDY_READING_WPM', 200),

            'max_reading_seconds' => (int) env('STUDY_MAX_READING_SECONDS', 900),
        ],

        'tutor' => [
            // How many recent weak concepts are sent to the tutor model.
            'context_nodes' => (int) env('STUDY_TUTOR_CONTEXT_NODES', 6),

            // The tutor streams, so a long timeout only delays the fallback when
            // the provider is unreachable. Override per deployment if needed.
            'timeout' => (int) env('STUDY_TUTOR_TIMEOUT', 30),

            // How many retrieved lesson passages are sent to the model.
            'context_passages' => (int) env('STUDY_TUTOR_CONTEXT_PASSAGES', 3),

            // Attached files larger than this are listed but not read into text.
            'resource_bytes' => (int) env('STUDY_TUTOR_RESOURCE_BYTES', 2_000_000),
        ],

        /*
        |--------------------------------------------------------------------------
        | Role assistants (student, instructor, admin)
        |--------------------------------------------------------------------------
        |
        | The three workspace assistants share one retrieval budget. Passage
        | ranking is keyword overlap over lesson bodies and attached files;
        | the passage count is what the model (or the offline fallback) sees.
        |
        */
        'assistant' => [
            // Lessons searched per question, across all in-scope courses.
            'max_lessons' => (int) env('ASSISTANT_MAX_LESSONS', 60),

            // Passages handed to the model after ranking.
            'context_passages' => (int) env('ASSISTANT_CONTEXT_PASSAGES', 6),
        ],
    ],

    'calls' => [
        /*
        |--------------------------------------------------------------------------
        | Live call seats
        |--------------------------------------------------------------------------
        |
        | A browser session gets one seat per class while it is in the call. The
        | seat is refreshed by the heartbeat and released on leave; a crashed
        | browser is allowed to be replaced after the stale grace period. Tests
        | that do not model persistent browser cookies can turn enforcement off.
        |
        */
        'enforce_seats' => env('CALL_SEATS_ENFORCE', true),
        'stale_seat_seconds' => (int) env('CALL_SEAT_STALE_SECONDS', 45),
    ],
];
