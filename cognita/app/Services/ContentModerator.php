<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Answer;
use App\Models\ModerationFlag;
use App\Models\PostMedia;
use App\Models\Question;
use App\Support\MediaDisk;
use Illuminate\Support\Str;
use Laravel\Ai\Classification;
use Laravel\Ai\Classification\Boolean;
use Laravel\Ai\Classification\Choice;
use Laravel\Ai\Files\Image;
use Laravel\Ai\Files\StoredImage;
use Laravel\Ai\Responses\Data\BooleanAnswer;
use Laravel\Ai\Responses\Data\ChoiceAnswer;
use Throwable;

/**
 * Asks the configured AI model whether a community post is safe to show.
 *
 * One classification call judges both the text and every attached image. A
 * post at or above the hide threshold is hidden immediately, media included,
 * and left in the admin queue. A provider outage never blocks a learner: the
 * post stays visible and the error is reported.
 */
class ContentModerator
{
    public function moderate(Question|Answer $post): ?ModerationFlag
    {
        if (! $this->enabled()) {
            return null;
        }

        $post->loadMissing('media');

        if ($post instanceof Question) {
            $post->loadMissing(['user:id,name', 'group:id,name']);
        } else {
            $post->loadMissing(['user:id,name', 'question:id,title']);
        }

        try {
            $response = Classification::of($this->textFor($post), $this->attachmentsFor($post))
                ->timeout(max(1, (int) config('moderation.timeout', 8)))
                ->question('unsafe', new Boolean(
                    'Is this learner post unsafe for a community learning site?',
                    [
                        'true' => 'It contains threats, harassment, hate, sexual content, spam or a scam.',
                        'false' => 'It is an ordinary learning question, answer or friendly discussion.',
                    ],
                ))
                ->question('category', new Choice(
                    'Which category best describes this post?',
                    [
                        'none' => 'Safe learning discussion.',
                        'harassment' => 'Insults, bullying or targeted harassment.',
                        'hate' => 'Hateful or dehumanising language.',
                        'violence' => 'Threats or encouragement of violence.',
                        'sexual' => 'Sexual content involving or aimed at learners.',
                        'spam' => 'Advertising, scams or repeated junk.',
                    ],
                ))
                ->classify($this->provider(), $this->model());
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }

        $unsafe = $response->answer('unsafe');
        $category = $response->answer('category');

        $probability = $unsafe instanceof BooleanAnswer ? $unsafe->probability : 0.0;
        $choice = $category instanceof ChoiceAnswer ? $category->choice : 'none';
        $risk = (int) max(0, min(100, round($probability * 100)));
        $hidden = $risk >= $this->threshold();

        if ($hidden) {
            $post->forceFill(['hidden_at' => now()])->save();
            $post->media()->update(['hidden_at' => now()]);
        }

        $labels = array_values(array_filter([
            $choice === 'none' ? null : $choice,
            $hidden ? 'unsafe' : null,
        ]));

        return ModerationFlag::query()->create([
            'moderatable_type' => $post::class,
            'moderatable_id' => $post->getKey(),
            'risk' => $risk,
            'decision' => $hidden ? ModerationFlag::DECISION_HIDE : ModerationFlag::DECISION_ALLOW,
            'status' => $hidden ? ModerationFlag::STATUS_PENDING : ModerationFlag::STATUS_CLEAN,
            'labels' => $labels,
            'reasons' => [$this->reason($risk, $choice, $hidden)],
            'snapshot' => $this->snapshotFor($post),
            'engine' => 'ai',
            'provider' => $response->meta->model ?? $this->model() ?? $this->provider(),
        ]);
    }

    /** The classification provider named in config, or the SDK default. */
    private function provider(): ?string
    {
        $provider = config('moderation.provider');

        return filled($provider) ? (string) $provider : null;
    }

    /** The model named in config; null lets the provider pick its default. */
    private function model(): ?string
    {
        $model = config('moderation.model');

        return filled($model) ? (string) $model : null;
    }

    /**
     * A provider needs a key, except for local drivers where a URL is enough.
     */
    private function enabled(): bool
    {
        if (! (bool) config('moderation.enabled', true)) {
            return false;
        }

        $provider = $this->provider() ?? (string) config('ai.default_for_classification', 'typesafe');
        $driver = (string) config("ai.providers.{$provider}.driver", '');

        if (filled(config("ai.providers.{$provider}.key"))) {
            return true;
        }

        return in_array($driver, ['ollama', 'openai-compatible'], true)
            && filled(config("ai.providers.{$provider}.url"));
    }

    private function textFor(Question|Answer $post): string
    {
        if ($post instanceof Question) {
            return trim(implode("\n", array_filter([
                $post->title,
                $post->body,
                implode(' ', $post->tags ?? []),
            ])));
        }

        return $post->body;
    }

    /** @return array<int, StoredImage> */
    private function attachmentsFor(Question|Answer $post): array
    {
        return $post->media
            ->filter(static fn (PostMedia $media): bool => str_starts_with($media->mime, 'image/'))
            ->map(static fn (PostMedia $media): StoredImage => Image::fromStorage(
                $media->path,
                $media->disk ?? MediaDisk::name(),
            ))
            ->values()
            ->all();
    }

    /** @return array<string, mixed> */
    private function snapshotFor(Question|Answer $post): array
    {
        $author = $post->user?->name ?? 'Former member';

        if ($post instanceof Question) {
            return [
                'kind' => 'question',
                'title' => $post->title,
                'excerpt' => $this->excerpt($post->body),
                'author' => $author,
                'author_id' => (int) $post->user_id,
                'group' => $post->group?->name,
                'photos' => $post->media->count(),
            ];
        }

        return [
            'kind' => 'answer',
            'title' => 'Answer by '.$author,
            'excerpt' => $this->excerpt($post->body),
            'author' => $author,
            'author_id' => (int) $post->user_id,
            'question_id' => (int) $post->question_id,
            'question_title' => $post->question?->title,
            'photos' => $post->media->count(),
        ];
    }

    private function reason(int $risk, string $choice, bool $hidden): string
    {
        $category = $choice === 'none' ? '' : ' ('.$choice.')';

        return $hidden
            ? "The moderation model rated this {$risk}% unsafe{$category}."
            : "The moderation model rated this {$risk}% unsafe{$category}; below the {$this->threshold()}% hide threshold.";
    }

    private function excerpt(string $body): string
    {
        $flat = preg_replace('/\s+/', ' ', $body) ?? $body;

        return Str::limit($flat, 320);
    }

    private function threshold(): int
    {
        return max(1, min(100, (int) config('moderation.threshold', 50)));
    }
}
