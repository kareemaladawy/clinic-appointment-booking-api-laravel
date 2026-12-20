<?php

namespace App\Support\Time;

/**
 * Duration helpers. All durations are whole seconds; convert with toMilliseconds() at the edge.
 * Use these instead of inline arithmetic such as `15 * 60`.
 */
final class Duration
{
    public const SECONDS_PER_MINUTE = 60;

    public const MINUTES_PER_HOUR = 60;

    public const HOURS_PER_DAY = 24;

    public const MILLISECONDS_PER_SECOND = 1000;

    public static function seconds(int $n): int
    {
        return $n;
    }

    public static function minutes(int $n): int
    {
        return $n * self::SECONDS_PER_MINUTE;
    }

    public static function hours(int $n): int
    {
        return self::minutes($n * self::MINUTES_PER_HOUR);
    }

    public static function days(int $n): int
    {
        return self::hours($n * self::HOURS_PER_DAY);
    }

    public static function toMilliseconds(int $seconds): int
    {
        return $seconds * self::MILLISECONDS_PER_SECOND;
    }

    /** Rounds up, so a remaining 1 ms still reports 1 s (used for Retry-After). */
    public static function millisecondsToSecondsCeil(int $milliseconds): int
    {
        return (int) ceil($milliseconds / self::MILLISECONDS_PER_SECOND);
    }

    public static function elapsedMilliseconds(float $startedAtSeconds, float $nowSeconds): int
    {
        return (int) round(($nowSeconds - $startedAtSeconds) * self::MILLISECONDS_PER_SECOND);
    }
}
