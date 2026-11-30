<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Support\HumanTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** One moderation verdict in the shape the admin queue renders. */
class ModerationFlagResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $snapshot = $this->snapshot ?? [];
        $target = $this->moderatable;

        return [
            'id' => (int) $this->getKey(),
            'kind' => $this->kind(),
            'risk' => (int) $this->risk,
            'decision' => $this->decision,
            'status' => $this->status,
            'labels' => $this->labels ?? [],
            'reasons' => $this->reasons ?? [],
            'engine' => $this->engine,
            'provider' => $this->provider,
            'snapshot' => [
                'title' => (string) ($snapshot['title'] ?? 'Removed content'),
                'excerpt' => (string) ($snapshot['excerpt'] ?? ''),
                'author' => (string) ($snapshot['author'] ?? 'Former member'),
                'group' => $snapshot['group'] ?? null,
                'question_title' => $snapshot['question_title'] ?? null,
                'photos' => (int) ($snapshot['photos'] ?? 0),
            ],
            'content_hidden' => $target !== null && $target->hidden_at !== null,
            'content_missing' => $target === null,
            'created_at' => HumanTime::ago($this->created_at),
            'reviewed_at' => $this->reviewed_at?->toDateString(),
            'reviewer' => $this->reviewer?->name,
            'review_note' => $this->review_note,
        ];
    }
}
