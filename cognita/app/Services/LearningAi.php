<?php

declare(strict_types=1);

namespace App\Services;

/**
 * The one place that decides whether the learning AI can run.
 *
 * A provider needs a key, except for local drivers where a URL is enough.
 * When nothing is configured the tutor and the assessment generator fall back
 * to their deterministic local implementations instead of failing a lesson.
 */
class LearningAi
{
    public function enabled(): bool
    {
        if (! (bool) config('services.study.enabled', true)) {
            return false;
        }

        $provider = $this->provider();

        if ($provider === null) {
            return false;
        }

        if (filled(config("ai.providers.{$provider}.key"))) {
            return true;
        }

        $driver = (string) config("ai.providers.{$provider}.driver", '');

        return in_array($driver, ['ollama', 'openai-compatible'], true)
            && filled(config("ai.providers.{$provider}.url"));
    }

    /** The named provider, or the SDK's default text provider. */
    public function provider(): ?string
    {
        $provider = config('services.study.provider');

        if (is_string($provider) && trim($provider) !== '') {
            return trim($provider);
        }

        $default = config('ai.default');

        return is_string($default) && trim($default) !== '' ? trim($default) : null;
    }

    /** The named model; null lets the provider pick its default. */
    public function model(): ?string
    {
        $model = config('services.study.model');

        return is_string($model) && trim($model) !== '' ? trim($model) : null;
    }

    public function timeout(): int
    {
        return max(5, (int) config('services.study.timeout', 30));
    }
}
