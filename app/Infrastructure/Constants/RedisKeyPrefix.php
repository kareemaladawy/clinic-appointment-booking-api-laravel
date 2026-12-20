<?php

namespace App\Infrastructure\Constants;

/** Top-level Redis namespaces. Build keys with App\Infrastructure\Cache\CacheKeyBuilder. */
final class RedisKeyPrefix
{
    public const IDEMPOTENCY = 'idem';

    public const RATE_LIMIT = 'rl';

    public const AUTH = 'auth';
}
