<?php

declare(strict_types=1);

namespace App\Enums;

/** How well a student knows one concept in their knowledge graph. */
enum KnowledgeStatus: string
{
    case Unseen = 'unseen';
    case Learning = 'learning';
    case Mastered = 'mastered';
    case Weak = 'weak';

    public function label(): string
    {
        return match ($this) {
            self::Unseen => 'Not studied yet',
            self::Learning => 'Building',
            self::Mastered => 'Mastered',
            self::Weak => 'Needs review',
        };
    }

    public function isMastered(): bool
    {
        return $this === self::Mastered;
    }

    public function isWeak(): bool
    {
        return $this === self::Weak;
    }

    /** Values accepted by graph forms and API payloads. */
    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }
}
