<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Knowledge-aware study AI
    |--------------------------------------------------------------------------
    |
    | The tutor and the final course assessment both use the Laravel AI SDK.
    | Leave the provider blank to use the SDK's default text provider. When no
    | provider key is configured the app falls back to a deterministic local
    | study guide, so lessons and tests still work offline and in tests.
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
        // The AI is asked for this many questions; the fallback also uses it
        // as an upper bound, so a one-lesson course still gets a real test.
        'questions' => (int) env('STUDY_ASSESSMENT_QUESTIONS', 8),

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
        // How many relevant concepts from the graph are sent to the model.
        'context_nodes' => (int) env('STUDY_TUTOR_CONTEXT_NODES', 6),
    ],

];
