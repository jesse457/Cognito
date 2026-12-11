<?php

declare(strict_types=1);

namespace App\Enums;

/** Defines how a lesson is presented to the student. */
enum LessonType: string
{
    case Video = 'video';
    case Article = 'article';
    case Quiz = 'quiz';

    /** Returns the display label for this case. */
    public function label(): string
    {
        return match ($this) {
            self::Video => 'Video',
            self::Article => 'Article',
            self::Quiz => 'Quiz',
        };
    }

    /** Returns the icon name for this lesson type. */
    public function icon(): string
    {
        return match ($this) {
            self::Video => 'video-camera',
            self::Article => 'article',
            self::Quiz => 'exam',
        };
    }

    /** Returns all values that are accepted by lesson forms. */
    public static function values(): array
    {
        return array_map(static fn (self $type): string => $type->value, self::cases());
    }
}
