<?php

namespace App\Infrastructure\RateLimit;

/** Rate-limited auth endpoints (FR-008). LOGIN is also keyed by email (research B9). */
enum RateLimitPolicy: string
{
    case Login = 'login';
    case Register = 'register';
    case Refresh = 'refresh';

    public function keysByEmail(): bool
    {
        return $this === self::Login;
    }
}
