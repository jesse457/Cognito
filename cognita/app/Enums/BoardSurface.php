<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Defines which surface the board in a live class is showing.
 *
 * Only one surface can be active for a class at a time. The instructor switches the surface from the call screen.
 */
enum BoardSurface: string
{
    case Canvas = 'canvas';
    case Pdf = 'pdf';

    /** Returns the display label for this case. */
    public function label(): string
    {
        return match ($this) {
            self::Canvas => 'Canvas',
            self::Pdf => 'PDF',
        };
    }

    /** Returns whether this surface uses a document. */
    public function usesDocument(): bool
    {
        return $this === self::Pdf;
    }

    /** Returns all values that are accepted by the update request. */
    public static function values(): array
    {
        return array_map(static fn (self $surface): string => $surface->value, self::cases());
    }
}
