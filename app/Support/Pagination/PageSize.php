<?php

namespace App\Support\Pagination;

final class PageSize
{
    /** Missing => default; above the maximum => clamped (never rejected). Minimum is validated upstream. */
    public static function resolve(?int $requested, int $default, int $max): int
    {
        if ($requested === null) {
            return $default;
        }

        return max(1, min($requested, $max));
    }
}
