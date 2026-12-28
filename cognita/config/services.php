<?php

use App\Services\LiveKitProvider;

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file stores credentials for third party services such as Resend,
    | Postmark, and AWS. Packages read service credentials from this file.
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

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],

    'livekit' => [
        /*
         * These values set the LiveKit URL that the browser uses to connect.
         * In auto mode, the host is taken from the page URL that the user
         * opened. Set url_mode to fixed and set an explicit url when the
         * browser must connect to a different host, such as a hosted LiveKit
         * Cloud project.
         */
        'url' => env('LIVEKIT_URL'),
        'url_mode' => env('LIVEKIT_URL_MODE', 'auto'),

        // This value sets the port the browser uses for the ws:// connection.
        // When the page uses HTTPS through a TLS front, the connection uses
        // wss:// on the page port.
        'port' => (int) env('LIVEKIT_PORT', 7880),
        'secure_port' => (int) env('LIVEKIT_SECURE_PORT', 0),

        // This value sets the port used by the local TLS front. It is used
        // to direct a phone that opened the app over plain HTTP to the HTTPS
        // address for microphone access.
        'tls_port' => (int) env('LIVEKIT_TLS_PORT', 0),

        // This value sets the TURN port over UDP. The health check sends an
        // unauthenticated STUN binding request to this port to test the
        // media path.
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
    | This setting selects the realtime provider class for group calls.
    | The provider class must implement App\Contracts\RealtimeProvider.
    | The browser reads the same driver value and loads the matching client
    | adapter from resources/js/realtime. The livekit driver uses the bundled
    | adapter. The local driver uses a browser only fallback with the board
    | over BroadcastChannel and no voice.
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
        | The tutor and the per lesson assessments use the Laravel AI SDK.
        | Leave the provider value blank to use the default SDK text provider.
        | When no provider key is configured, the app uses local deterministic
        | questions and answers. Lessons and tests work offline in this mode.
        |
        */

        'enabled' => env('STUDY_AI_ENABLED', true),

        'provider' => env('STUDY_AI_PROVIDER'),

        'model' => env('STUDY_AI_MODEL'),

        'timeout' => (int) env('STUDY_AI_TIMEOUT', 30),

        // These values set provider specific request options by AI provider
        // name. The default value sets options for the openai-compatible
        // provider.
        'provider_options' => [
            'openai-compatible' => json_decode((string) env('STUDY_AI_OPENAI_COMPATIBLE_OPTIONS', '[]'), true) ?: [],
        ],

        'assessment' => [
            // This value sets how many multiple-choice questions a standard
            // lesson assessment asks.
            'questions_per_lesson' => (int) env('STUDY_ASSESSMENT_QUESTIONS_PER_LESSON', 5),

            // A lesson meets the major lesson limits when it reaches the
            // minimum word count and course share below. Major lessons also
            // receive an essay question.
            'major_lesson' => [
                'min_words' => (int) env('STUDY_ASSESSMENT_MAJOR_MIN_WORDS', 350),
                'average_multiple' => (float) env('STUDY_ASSESSMENT_MAJOR_AVERAGE_MULTIPLE', 1.5),
                'course_share' => (float) env('STUDY_ASSESSMENT_MAJOR_COURSE_SHARE', 0.2),
                'quiz_questions' => (int) env('STUDY_ASSESSMENT_MAJOR_QUIZ_QUESTIONS', 4),
                'essay_questions' => (int) env('STUDY_ASSESSMENT_MAJOR_ESSAY_QUESTIONS', 1),
            ],

            // These values set the minimum essay length and the keyword
            // threshold for local essay grading. Local essay grading is used
            // when the AI provider is unavailable.
            'essay' => [
                'min_words' => (int) env('STUDY_ASSESSMENT_ESSAY_MIN_WORDS', 20),
                'keyword_threshold' => (float) env('STUDY_ASSESSMENT_ESSAY_KEYWORD_THRESHOLD', 0.35),
            ],

            // This value sets how much of each lesson body is sent to the
            // assessment model.
            'excerpt_characters' => (int) env('STUDY_ASSESSMENT_EXCERPT', 1600),

            // A score at or above this percentage is a pass.
            'pass_percent' => (int) env('STUDY_ASSESSMENT_PASS_PERCENT', 70),
        ],

        'auto_complete' => [
            // A video is complete once this share of its stated duration is watched.
            'video_ratio' => (float) env('STUDY_VIDEO_COMPLETE_RATIO', 0.9),

            // This value sets the share of the estimated duration that a
            // student must spend on a quiz lesson for completion.
            'quiz_ratio' => (float) env('STUDY_QUIZ_COMPLETE_RATIO', 0.8),

            // This value sets the minimum seconds a lesson must be open
            // before it can be completed.
            'min_seconds' => (int) env('STUDY_MIN_COMPLETE_SECONDS', 20),

            'reading_words_per_minute' => (int) env('STUDY_READING_WPM', 200),

            'max_reading_seconds' => (int) env('STUDY_MAX_READING_SECONDS', 900),
        ],

        'tutor' => [
            // This value sets how many recent weak concepts are sent to the
            // tutor model.
            'context_nodes' => (int) env('STUDY_TUTOR_CONTEXT_NODES', 6),

            // This value sets the tutor request timeout in seconds. The tutor
            // streams responses, so a long timeout delays the fallback
            // response when the provider is unreachable.
            'timeout' => (int) env('STUDY_TUTOR_TIMEOUT', 30),

            // This value sets how many retrieved lesson passages are sent to
            // the tutor model.
            'context_passages' => (int) env('STUDY_TUTOR_CONTEXT_PASSAGES', 3),

            // Files larger than this size are listed in the tutor context
            // but are not read as text.
            'resource_bytes' => (int) env('STUDY_TUTOR_RESOURCE_BYTES', 2_000_000),
        ],

        /*
        |--------------------------------------------------------------------------
        | Role assistants (student, instructor, admin)
        |--------------------------------------------------------------------------
        |
        | These values set the shared search limits for the student,
        | instructor, and admin assistants. Passages are ranked by keyword
        | overlap over lesson bodies and attached files.
        |
        */
        'assistant' => [
            // This value sets how many lessons are searched for each
            // assistant question, across the courses in scope.
            'max_lessons' => (int) env('ASSISTANT_MAX_LESSONS', 60),

            // This value sets how many ranked passages are sent to the
            // model.
            'context_passages' => (int) env('ASSISTANT_CONTEXT_PASSAGES', 6),
        ],
    ],

    'calls' => [
        /*
        |--------------------------------------------------------------------------
        | Live call seats
        |--------------------------------------------------------------------------
        |
        | These values control live call seats. A browser session has one
        | seat per class during a call. The heartbeat refreshes the seat, and
        | leaving the call releases the seat. A stale seat can be replaced
        | after the stale period. Tests without persistent browser cookies
        | can disable seat enforcement.
        |
        */
        'enforce_seats' => env('CALL_SEATS_ENFORCE', true),
        'stale_seat_seconds' => (int) env('CALL_SEAT_STALE_SECONDS', 45),
    ],
];
