<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * The time of day in Malaysia (the app's timezone): which town the homepage
 * shows, and how the app greets people.
 */
final class DayPart
{
    /**
     * day, evening or night.
     */
    public static function current(?Carbon $at = null): string
    {
        $minutes = self::minutes($at);

        return match (true) {
            $minutes < 7 * 60, $minutes >= 19 * 60 + 30 => 'night',
            $minutes >= 17 * 60 + 30 => 'evening',
            default => 'day',
        };
    }

    public static function greeting(?Carbon $at = null): string
    {
        $minutes = self::minutes($at);

        return match (true) {
            $minutes >= 5 * 60 && $minutes < 12 * 60 => 'Good morning',
            $minutes >= 12 * 60 && $minutes < 18 * 60 => 'Good afternoon',
            default => 'Good evening',
        };
    }

    private static function minutes(?Carbon $at): int
    {
        $at ??= now();

        return $at->hour * 60 + $at->minute;
    }
}
