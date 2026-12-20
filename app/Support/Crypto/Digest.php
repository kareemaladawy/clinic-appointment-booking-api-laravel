<?php

namespace App\Support\Crypto;

final class Digest
{
    private const SHA256 = 'sha256';

    public const SHA256_BYTES = 32;

    public static function sha256Hex(string $value): string
    {
        return hash(self::SHA256, $value);
    }

    public static function hmacSha256(string $value, string $secret): string
    {
        return hash_hmac(self::SHA256, $value, $secret, true);
    }

    /** @param array<array-key, mixed> $value */
    public static function canonicalJsonSha256Hex(array $value): string
    {
        return self::sha256Hex(CanonicalJson::encode($value));
    }
}
