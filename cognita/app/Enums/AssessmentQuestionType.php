<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Defines how a question in a lesson assessment is answered.
 *
 * The values are stored in the database and are accepted when questions are written.
 */
enum AssessmentQuestionType: string
{
    case MultipleChoice = 'multiple_choice';
    case Essay = 'essay';

    /** Returns the display label for this case. */
    public function label(): string
    {
        return match ($this) {
            self::MultipleChoice => 'Multiple choice',
            self::Essay => 'Essay',
        };
    }

    /** Returns all values that are accepted when questions are written. */
    public static function values(): array
    {
        return array_map(static fn (self $type): string => $type->value, self::cases());
    }
}
