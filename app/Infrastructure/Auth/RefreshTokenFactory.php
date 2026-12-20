<?php

namespace App\Infrastructure\Auth;

use App\Support\Crypto\Base64Url;
use App\Support\Crypto\Digest;

/**
 * Refresh tokens are 256-bit random values sent as base64url and stored only as sha256 (FR-004).
 * A fast hash is enough because the input is high-entropy, unlike a password.
 */
final class RefreshTokenFactory
{
    public const TOKEN_BYTES = 32;

    /** @return array{plain: string, hashHex: string} */
    public function generate(): array
    {
        $plain = Base64Url::encode(random_bytes(self::TOKEN_BYTES));

        return ['plain' => $plain, 'hashHex' => $this->hashHex($plain)];
    }

    public function hashHex(string $plain): string
    {
        return Digest::sha256Hex($plain);
    }
}
