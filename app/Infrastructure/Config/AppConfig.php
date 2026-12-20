<?php

namespace App\Infrastructure\Config;

use Illuminate\Contracts\Config\Repository;

/**
 * Typed access to the validated environment. This is the only class that reads
 * config('clinic.env'); everything else injects it.
 */
final class AppConfig
{
    public function __construct(private readonly Repository $config) {}

    public function isProduction(): bool
    {
        return $this->string('APP_ENV') === 'production';
    }

    /** @return list<string> */
    public function corsAllowedOrigins(): array
    {
        return array_map('trim', explode(',', $this->string('CORS_ALLOWED_ORIGINS')));
    }

    /** @return list<string>|string [] = trust no proxy, '*' = trust all */
    public function trustedProxies(): array|string
    {
        $value = $this->string('TRUSTED_PROXIES');

        return match ($value) {
            EnvSchema::TRUSTED_PROXIES_NONE => [],
            EnvSchema::TRUSTED_PROXIES_ALL => EnvSchema::TRUSTED_PROXIES_ALL,
            default => array_map('trim', explode(',', $value)),
        };
    }

    public function healthCheckTimeoutMs(): int
    {
        return $this->int('HEALTH_CHECK_TIMEOUT_MS');
    }

    public function accessTokenSecret(): string
    {
        return $this->string('AUTH_ACCESS_TOKEN_SECRET');
    }

    public function accessTokenTtlSeconds(): int
    {
        return $this->int('AUTH_ACCESS_TOKEN_TTL_SECONDS');
    }

    public function refreshTokenTtlSeconds(): int
    {
        return $this->int('AUTH_REFRESH_TOKEN_TTL_SECONDS');
    }

    public function passwordHashMemoryKib(): int
    {
        return $this->int('PASSWORD_HASH_MEMORY_KIB');
    }

    public function passwordHashTimeCost(): int
    {
        return $this->int('PASSWORD_HASH_TIME_COST');
    }

    public function passwordHashParallelism(): int
    {
        return $this->int('PASSWORD_HASH_PARALLELISM');
    }

    public function rateLimitAuthMaxAttempts(): int
    {
        return $this->int('RATE_LIMIT_AUTH_MAX_ATTEMPTS');
    }

    public function rateLimitAuthWindowSeconds(): int
    {
        return $this->int('RATE_LIMIT_AUTH_WINDOW_SECONDS');
    }

    public function idempotencyTtlSeconds(): int
    {
        return $this->int('IDEMPOTENCY_TTL_SECONDS');
    }

    public function cursorSigningSecret(): string
    {
        return $this->string('CURSOR_SIGNING_SECRET');
    }

    private function string(string $variable): string
    {
        return (string) $this->config->get('clinic.env.'.$variable);
    }

    private function int(string $variable): int
    {
        return (int) $this->config->get('clinic.env.'.$variable);
    }
}
