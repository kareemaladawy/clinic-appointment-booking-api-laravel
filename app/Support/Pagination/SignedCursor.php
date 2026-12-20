<?php

namespace App\Support\Pagination;

use App\Support\Crypto\Base64Url;
use App\Support\Crypto\Digest;
use JsonException;

/**
 * Opaque, tamper-evident keyset cursor (research B7):
 * base64url(json{k, id, f}) "." base64url(hmac-sha256(payload, secret)).
 * `f` binds the cursor to the list's filters and sort, so it cannot be replayed on another query.
 */
final class SignedCursor
{
    private const SEPARATOR = '.';

    public static function encode(KeysetPosition $position, string $filterHash, string $secret): string
    {
        $payload = Base64Url::encode(json_encode(
            ['k' => $position->sortValue, 'id' => $position->id, 'f' => $filterHash],
            JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        ));

        return $payload.self::SEPARATOR.Base64Url::encode(Digest::hmacSha256($payload, $secret));
    }

    /** Returns null when the cursor is malformed, forged, or was issued for different filters. */
    public static function decode(string $cursor, string $expectedFilterHash, string $secret): ?KeysetPosition
    {
        $parts = explode(self::SEPARATOR, $cursor);
        if (count($parts) !== 2) {
            return null;
        }
        [$payload, $signature] = $parts;
        $givenMac = Base64Url::decode($signature);
        if ($givenMac === null || ! hash_equals(Digest::hmacSha256($payload, $secret), $givenMac)) {
            return null;
        }
        $json = Base64Url::decode($payload);
        if ($json === null) {
            return null;
        }
        try {
            $data = json_decode($json, true, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
        if (! is_array($data) || ! is_string($data['k'] ?? null) || ! is_string($data['id'] ?? null)
            || ($data['f'] ?? null) !== $expectedFilterHash) {
            return null;
        }

        return new KeysetPosition($data['k'], $data['id']);
    }
}
