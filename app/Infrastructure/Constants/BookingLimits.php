<?php

namespace App\Infrastructure\Constants;

use App\Support\Time\Duration;

/** Scheduling rules that are product constants, not configuration (FR-017, FR-021). */
final class BookingLimits
{
    public static function slotMinDurationSeconds(): int
    {
        return Duration::minutes(5);
    }

    public static function slotMaxDurationSeconds(): int
    {
        return Duration::hours(8);
    }

    public static function freeSlotMaxRangeSeconds(): int
    {
        return Duration::days(31);
    }
}
