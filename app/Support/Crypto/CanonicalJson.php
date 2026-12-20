<?php

namespace App\Support\Crypto;

/**
 * JSON with object keys sorted recursively, so equal data always serializes to the same
 * bytes (used for request fingerprints and cursor filter hashes).
 */
final class CanonicalJson
{
    /** @param array<array-key, mixed> $value */
    public static function encode(array $value): string
    {
        return json_encode(self::sort($value), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private static function sort(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return array_map(self::sort(...), $value);
    }
}
