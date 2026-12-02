<?php

declare(strict_types=1);

namespace App\Enums;

/** How a question inside a lesson assessment is answered. */
enum AssessmentQuestionType: string
{
    case MultipleChoice = 'multiple_choice';
    case Essay = 'essay';

    public function label(): string
    {
        return match ($this) {
            self::MultipleChoice => 'Multiple choice',
            self::Essay => 'Essay',
        };
    }

    /** Values accepted when writing questions. */
    public static function values(): array
    {
        return array_map(static fn (self $type): string => $type->value, self::cases());
    }
}
