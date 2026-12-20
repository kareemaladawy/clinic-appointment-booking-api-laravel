<?php

namespace App\Infrastructure\Config;

/**
 * Boot-time schema for every required environment variable (no defaults, fail fast).
 *
 * validate() returns one {variable, expected} entry per problem and never echoes the
 * received value, because some variables are secrets.
 */
final class EnvSchema
{
    public const APP_ENVIRONMENTS = ['local', 'testing', 'production'];

    public const BOOLEANS = ['true', 'false', '1', '0'];

    public const LOG_LEVELS = ['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency'];

    public const LOG_CHANNELS = ['stdout', 'stderr', 'file', 'null'];

    public const TRUSTED_PROXIES_NONE = 'none';

    public const TRUSTED_PROXIES_ALL = '*';

    private const SECRET_MIN_LENGTH = 32;

    private const SECRET_MAX_LENGTH = 512;

    private const ORIGIN_PATTERN = '#^https?://[A-Za-z0-9.-]+(:\d{1,5})?$#';

    private const POSTGRES_URL_PATTERN = '#^postgres(ql)?://[^\s]+$#';

    private const REDIS_URL_PATTERN = '#^rediss?://[^\s]+$#';

    /**
     * @param  array<string, mixed>  $env
     * @return list<array{variable: string, expected: string}>
     */
    public static function validate(array $env): array
    {
        $errors = [];
        foreach (self::rules() as $variable => [$check, $expected]) {
            $value = $env[$variable] ?? null;
            $string = is_bool($value) ? ($value ? 'true' : 'false') : (is_scalar($value) ? (string) $value : null);
            if ($string === null || $string === '' || ! $check($string, $env)) {
                $errors[] = ['variable' => $variable, 'expected' => $expected];
            }
        }

        return $errors;
    }

    /**
     * @return array<string, array{0: callable(string, array<string, mixed>): bool, 1: string}>
     */
    private static function rules(): array
    {
        return [
            'APP_ENV' => [self::oneOf(self::APP_ENVIRONMENTS), 'one of '.implode(', ', self::APP_ENVIRONMENTS)],
            'APP_DEBUG' => [self::oneOf(self::BOOLEANS), 'true or false'],
            'LOG_LEVEL' => [self::oneOf(self::LOG_LEVELS), 'one of '.implode(', ', self::LOG_LEVELS)],
            'LOG_CHANNEL' => [self::oneOf(self::LOG_CHANNELS), 'one of '.implode(', ', self::LOG_CHANNELS)],
            'CORS_ALLOWED_ORIGINS' => [self::originList(...), 'comma-separated origins (scheme://host[:port]), at least 1'],
            'TRUSTED_PROXIES' => [self::trustedProxies(...), "'none', '*' or comma-separated IPs/CIDRs"],
            'DB_URL' => [self::matches(self::POSTGRES_URL_PATTERN), 'postgres:// URL'],
            'REDIS_URL' => [self::matches(self::REDIS_URL_PATTERN), 'redis:// or rediss:// URL'],
            'QUEUE_REDIS_URL' => [self::matches(self::REDIS_URL_PATTERN), 'redis:// or rediss:// URL'],
            'HEALTH_CHECK_TIMEOUT_MS' => [self::intBetween(50, 900), 'integer between 50 and 900'],
            'AUTH_ACCESS_TOKEN_SECRET' => [self::lengthBetween(self::SECRET_MIN_LENGTH, self::SECRET_MAX_LENGTH), 'string of 32 to 512 characters'],
            'AUTH_ACCESS_TOKEN_TTL_SECONDS' => [self::intBetween(60, 3600), 'integer between 60 and 3600'],
            'AUTH_REFRESH_TOKEN_TTL_SECONDS' => [self::intBetween(3600, 7776000), 'integer between 3600 and 7776000'],
            'PASSWORD_HASH_MEMORY_KIB' => [self::intBetween(19456, 262144), 'integer between 19456 and 262144'],
            'PASSWORD_HASH_TIME_COST' => [self::intBetween(2, 10), 'integer between 2 and 10'],
            'PASSWORD_HASH_PARALLELISM' => [self::intBetween(1, 4), 'integer between 1 and 4'],
            'RATE_LIMIT_AUTH_MAX_ATTEMPTS' => [self::intBetween(1, 1000), 'integer between 1 and 1000'],
            'RATE_LIMIT_AUTH_WINDOW_SECONDS' => [self::intBetween(1, 3600), 'integer between 1 and 3600'],
            'IDEMPOTENCY_TTL_SECONDS' => [self::intBetween(60, 604800), 'integer between 60 and 604800'],
            'CURSOR_SIGNING_SECRET' => [
                fn (string $v, array $env): bool => self::lengthBetween(self::SECRET_MIN_LENGTH, self::SECRET_MAX_LENGTH)($v, $env)
                    && $v !== ($env['AUTH_ACCESS_TOKEN_SECRET'] ?? null),
                'string of 32 to 512 characters, different from AUTH_ACCESS_TOKEN_SECRET',
            ],
        ];
    }

    /** @param list<string> $allowed */
    private static function oneOf(array $allowed): callable
    {
        return fn (string $v): bool => in_array(strtolower($v), $allowed, true);
    }

    private static function matches(string $pattern): callable
    {
        return fn (string $v): bool => preg_match($pattern, $v) === 1;
    }

    private static function intBetween(int $min, int $max): callable
    {
        return function (string $v) use ($min, $max): bool {
            if (preg_match('/^-?\d+$/', $v) !== 1) {
                return false;
            }
            $n = (int) $v;

            return $n >= $min && $n <= $max;
        };
    }

    private static function lengthBetween(int $min, int $max): callable
    {
        return fn (string $v): bool => strlen($v) >= $min && strlen($v) <= $max;
    }

    private static function originList(string $v): bool
    {
        foreach (array_map('trim', explode(',', $v)) as $origin) {
            if (preg_match(self::ORIGIN_PATTERN, $origin) !== 1) {
                return false;
            }
        }

        return true;
    }

    private static function trustedProxies(string $v): bool
    {
        if ($v === self::TRUSTED_PROXIES_NONE || $v === self::TRUSTED_PROXIES_ALL) {
            return true;
        }
        foreach (array_map('trim', explode(',', $v)) as $entry) {
            [$ip, $mask] = array_pad(explode('/', $entry, 2), 2, null);
            if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
                return false;
            }
            if ($mask !== null && preg_match('/^\d{1,3}$/', $mask) !== 1) {
                return false;
            }
        }

        return true;
    }
}
