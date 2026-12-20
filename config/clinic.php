<?php

use Illuminate\Support\Env;

/*
|--------------------------------------------------------------------------
| Clinic application configuration
|--------------------------------------------------------------------------
|
| Every value here comes from a REQUIRED environment variable. None has a default: the
| `env` snapshot below is validated by App\Infrastructure\Config\EnvSchema when the app
| boots (HTTP and console), and the process refuses to start if anything is missing or
| invalid. The snapshot lives in config so it survives `php artisan config:cache`.
|
| Read these values only through App\Infrastructure\Config\AppConfig.
*/

// Raw strings: env() would turn "null"/"false" into PHP values before validation.
$raw = fn (string $name): ?string => Env::getRepository()->get($name);

return [
    'env' => [
        'APP_ENV' => $raw('APP_ENV'),
        'APP_DEBUG' => $raw('APP_DEBUG'),
        'LOG_LEVEL' => $raw('LOG_LEVEL'),
        'LOG_CHANNEL' => $raw('LOG_CHANNEL'),
        'CORS_ALLOWED_ORIGINS' => $raw('CORS_ALLOWED_ORIGINS'),
        'TRUSTED_PROXIES' => $raw('TRUSTED_PROXIES'),
        'DB_URL' => $raw('DB_URL'),
        'REDIS_URL' => $raw('REDIS_URL'),
        'QUEUE_REDIS_URL' => $raw('QUEUE_REDIS_URL'),
        'HEALTH_CHECK_TIMEOUT_MS' => $raw('HEALTH_CHECK_TIMEOUT_MS'),
        'AUTH_ACCESS_TOKEN_SECRET' => $raw('AUTH_ACCESS_TOKEN_SECRET'),
        'AUTH_ACCESS_TOKEN_TTL_SECONDS' => $raw('AUTH_ACCESS_TOKEN_TTL_SECONDS'),
        'AUTH_REFRESH_TOKEN_TTL_SECONDS' => $raw('AUTH_REFRESH_TOKEN_TTL_SECONDS'),
        'PASSWORD_HASH_MEMORY_KIB' => $raw('PASSWORD_HASH_MEMORY_KIB'),
        'PASSWORD_HASH_TIME_COST' => $raw('PASSWORD_HASH_TIME_COST'),
        'PASSWORD_HASH_PARALLELISM' => $raw('PASSWORD_HASH_PARALLELISM'),
        'RATE_LIMIT_AUTH_MAX_ATTEMPTS' => $raw('RATE_LIMIT_AUTH_MAX_ATTEMPTS'),
        'RATE_LIMIT_AUTH_WINDOW_SECONDS' => $raw('RATE_LIMIT_AUTH_WINDOW_SECONDS'),
        'IDEMPOTENCY_TTL_SECONDS' => $raw('IDEMPOTENCY_TTL_SECONDS'),
        'CURSOR_SIGNING_SECRET' => $raw('CURSOR_SIGNING_SECRET'),
    ],
];
