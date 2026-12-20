<?php

namespace App\Infrastructure\Cache;

/**
 * The one way to build Redis keys: prefix:part:part. Parts are URL-encoded so a caller-supplied
 * value (an email, an idempotency key) can never inject a ':' and collide with another key.
 */
final class CacheKeyBuilder
{
    private const SEPARATOR = ':';

    public static function key(string $prefix, string ...$parts): string
    {
        return implode(self::SEPARATOR, [$prefix, ...array_map('rawurlencode', $parts)]);
    }
}
