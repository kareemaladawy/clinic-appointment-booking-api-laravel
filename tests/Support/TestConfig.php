<?php

namespace Tests\Support;

use App\Infrastructure\Config\AppConfig;
use Illuminate\Config\Repository;

/** An AppConfig for unit tests, without booting Laravel. */
final class TestConfig
{
    public const ACCESS_SECRET = 'unit-access-secret-0123456789abcdef0123456789abcdef';

    public const CURSOR_SECRET = 'unit-cursor-secret-0123456789abcdef0123456789abcdef';

    /** @param array<string, string> $overrides */
    public static function make(array $overrides = []): AppConfig
    {
        return new AppConfig(new Repository(['clinic' => ['env' => $overrides + self::validEnv()]]));
    }

    /** @return array<string, string> */
    public static function validEnv(): array
    {
        return [
            'APP_ENV' => 'testing',
            'APP_DEBUG' => 'false',
            'LOG_LEVEL' => 'info',
            'LOG_CHANNEL' => 'null',
            'CORS_ALLOWED_ORIGINS' => 'http://localhost:5173,https://app.example.com',
            'TRUSTED_PROXIES' => 'none',
            'DB_URL' => 'postgres://u:p@localhost:5432/db',
            'REDIS_URL' => 'redis://localhost:6379/0',
            'QUEUE_REDIS_URL' => 'redis://localhost:6379/1',
            'HEALTH_CHECK_TIMEOUT_MS' => '800',
            'AUTH_ACCESS_TOKEN_SECRET' => self::ACCESS_SECRET,
            'AUTH_ACCESS_TOKEN_TTL_SECONDS' => '900',
            'AUTH_REFRESH_TOKEN_TTL_SECONDS' => '1209600',
            'PASSWORD_HASH_MEMORY_KIB' => '19456',
            'PASSWORD_HASH_TIME_COST' => '2',
            'PASSWORD_HASH_PARALLELISM' => '1',
            'RATE_LIMIT_AUTH_MAX_ATTEMPTS' => '10',
            'RATE_LIMIT_AUTH_WINDOW_SECONDS' => '60',
            'IDEMPOTENCY_TTL_SECONDS' => '86400',
            'CURSOR_SIGNING_SECRET' => self::CURSOR_SECRET,
        ];
    }
}
