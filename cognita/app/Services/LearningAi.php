<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Determines whether the learning AI provider is configured and usable.
 *
 * A provider normally requires an API key. Local drivers require a URL instead. When no provider is configured, the tutor and the assessment generator use their local fallback implementations.
 */
class LearningAi
{
    /** Returns whether the learning AI is enabled and a usable provider is configured. Reads configuration only. */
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

    /** Returns the configured provider name. If no provider is named in study services configuration, returns the default AI provider. Returns null if no provider is configured. */
    public function provider(): ?string
    {
        $provider = config('services.study.provider');

        if (is_string($provider) && trim($provider) !== '') {
            return trim($provider);
        }

        $default = config('ai.default');

        return is_string($default) && trim($default) !== '' ? trim($default) : null;
    }

    /** Returns the configured model name. Returns null if no model is named, in which case the provider default model is used. */
    public function model(): ?string
    {
        $model = config('services.study.model');

        return is_string($model) && trim($model) !== '' ? trim($model) : null;
    }

    /** Returns the configured timeout for AI provider requests, in seconds. */
    public function timeout(): int
    {
        return max(5, (int) config('services.study.timeout', 30));
    }
}
