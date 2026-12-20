<?php

namespace App\Infrastructure\Constants;

/** Names of infrastructure connections and their non-security tuning values. */
final class Infrastructure
{
    public const DB_CONNECTION = 'pgsql';

    public const DB_CONNECT_TIMEOUT_SECONDS = 2;

    public const REDIS_CACHE_CONNECTION = 'default';

    public const REDIS_QUEUE_CONNECTION = 'queue';

    public const REDIS_TIMEOUT_SECONDS = 1.0;

    public const CACHE_STORE = 'redis';

    public const CACHE_PREFIX = 'cache:';

    public const QUEUE_CONNECTION = 'redis';

    public const QUEUE_DEFAULT = 'default';

    public const QUEUE_RETRY_AFTER_SECONDS = 90;

    /** Largest accepted request body (bytes). */
    public const MAX_BODY_BYTES = 102400;
}
