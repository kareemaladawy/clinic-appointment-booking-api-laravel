<?php

namespace App\Infrastructure\Logging;

/**
 * Values that must never reach the logs (logging contract, "Redaction"). Matched
 * case-insensitively at the top level and one level deep. Add new sensitive keys here.
 */
final class Redaction
{
    public const PLACEHOLDER = '[REDACTED]';

    public const SENSITIVE_KEYS = [
        'authorization',
        'cookie',
        'set-cookie',
        'password',
        'newpassword',
        'currentpassword',
        'password_hash',
        'passwordhash',
        'token',
        'accesstoken',
        'refreshtoken',
        'token_hash',
        'tokenhash',
        'secret',
        'apikey',
        'email',
        'phone',
    ];

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    public static function apply(array $data, int $depth = 0): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::SENSITIVE_KEYS, true)) {
                $data[$key] = self::PLACEHOLDER;
            } elseif (is_array($value) && $depth < 1) {
                $data[$key] = self::apply($value, $depth + 1);
            }
        }

        return $data;
    }
}
