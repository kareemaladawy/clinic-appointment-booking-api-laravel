<?php

namespace App\Support\Time;

use DateTimeInterface;

/** Half-open time periods [start, end): periods that only touch do not overlap. */
final class Period
{
    public static function overlaps(
        DateTimeInterface $aStart,
        DateTimeInterface $aEnd,
        DateTimeInterface $bStart,
        DateTimeInterface $bEnd,
    ): bool {
        return $aStart < $bEnd && $bStart < $aEnd;
    }

    public static function lengthSeconds(DateTimeInterface $start, DateTimeInterface $end): int
    {
        return $end->getTimestamp() - $start->getTimestamp();
    }
}
