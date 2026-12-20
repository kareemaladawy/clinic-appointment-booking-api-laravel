<?php

namespace App\Infrastructure\Database;

use Illuminate\Support\Str;

/**
 * Primary keys are UUIDv7, supplied by the app (columns have no DEFAULT). They are
 * time-ordered, so B-tree inserts stay local, and they double as the unique keyset
 * tie-breaker for cursor pagination (research B4).
 */
final class Ids
{
    public static function new(): string
    {
        return (string) Str::uuid7();
    }
}
