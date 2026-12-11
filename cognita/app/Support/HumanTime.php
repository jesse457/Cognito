<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Formats dates and durations for dashboards.
 *
 * The helpers format a length of time or a moment in the past as readable text. For example, a duration can be returned as "12 min" and a recent time can be returned as "just now".
 *
 * This class does not use Eloquent models or the application container. It can therefore be unit tested with a fixed clock.
 */
final class HumanTime
{
    /** Formats a length of time in seconds. Returns values such as "0s", "45s", "12 min", "1 h 05 min" and "3 h". */
    public static function duration(int $seconds): string
    {
        $seconds = max(0, $seconds);

        if ($seconds < 60) {
            return $seconds.'s';
        }

        if ($seconds < 3600) {
            return intdiv($seconds, 60).' min';
        }

        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        if ($minutes === 0) {
            return $hours.' h';
        }

        return sprintf('%d h %02d min', $hours, $minutes);
    }

    /**
     * Returns how long ago the given time was. Returns values such as "just now", "12 min ago", "3 h ago", "yesterday" and "4 days ago". Times older than a week are returned as a date.
     */
    public static function ago(?CarbonInterface $at): string
    {
        if ($at === null) {
            return 'never';
        }

        $reference = Carbon::now();
        $delta = $reference->getTimestamp() - $at->getTimestamp();

        // A time slightly in the future is reported as "just now".
        if ($delta < 60) {
            return 'just now';
        }

        if ($delta < 3600) {
            return intdiv($delta, 60).' min ago';
        }

        if ($delta < 86_400) {
            return intdiv($delta, 3600).' h ago';
        }

        $days = (int) abs($at->copy()->startOfDay()->diffInDays($reference->copy()->startOfDay()));

        if ($days <= 1) {
            return 'yesterday';
        }

        if ($days < 7) {
            return $days.' days ago';
        }

        return $at->copy()->format('j M');
    }

    /** Returns the day label for the given time. Returns "Today", "Yesterday" or a date such as "Mon 3 Nov". */
    public static function day(?CarbonInterface $at): string
    {
        if ($at === null) {
            return 'Never';
        }

        $today = Carbon::now()->startOfDay();
        $day = Carbon::parse($at)->startOfDay();

        if ($day->equalTo($today)) {
            return 'Today';
        }

        if ($day->equalTo($today->copy()->subDay())) {
            return 'Yesterday';
        }

        return $at->copy()->format('D j M');
    }

    /**
     * Returns the label for a time that is in the future. Returns values such as "in 20 min", "Today · 15:00" and "Tomorrow · 09:00". Times further in the future are returned as a date and time.
     */
    public static function until(?CarbonInterface $at): string
    {
        if ($at === null) {
            return 'No time is scheduled.';
        }

        $now = Carbon::now();
        $delta = $at->getTimestamp() - $now->getTimestamp();

        if ($delta <= 0) {
            return self::dayAt($at);
        }

        if ($delta < 3600) {
            return 'in '.max(1, intdiv($delta, 60)).' min';
        }

        if ($at->isSameDay($now)) {
            return 'Today · '.$at->copy()->format('H:i');
        }

        if ($at->isSameDay($now->copy()->addDay())) {
            return 'Tomorrow · '.$at->copy()->format('H:i');
        }

        return $at->copy()->format('D j M · H:i');
    }

    /** Returns the label shown on the student dashboard for the last attended class. */
    public static function lastAttended(?string $date): string
    {
        if ($date === null) {
            return 'You have not joined a call yet.';
        }

        $day = self::day(Carbon::parse($date));

        return match ($day) {
            'Today' => 'You were in a call today.',
            'Yesterday' => 'You were last in class yesterday.',
            default => 'You were last in class on '.$day,
        };
    }

    /** Returns the label shown on the instructor dashboard for the most recent room for a class. */
    public static function lastOpened(bool $isLive, ?string $at): string
    {
        if ($isLive) {
            return 'The room is currently open.';
        }

        if ($at === null) {
            return 'The room has not been opened yet.';
        }

        return 'The room was last opened '.self::ago(Carbon::parse($at)).'.';
    }

    /** Returns the day and time label for an attendance row. For example, it can return "Today · 09:12". */
    public static function dayAt(?CarbonInterface $at): string
    {
        if ($at === null) {
            return 'Never';
        }

        return self::day($at).' · '.$at->copy()->format('H:i');
    }
}
