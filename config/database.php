<?php

use App\Infrastructure\Constants\Infrastructure;

return [
    'default' => Infrastructure::DB_CONNECTION,

    'connections' => [
        Infrastructure::DB_CONNECTION => [
            'driver' => 'pgsql',
            // postgres://user:pass@host:port/db, parsed into host/port/database/credentials.
            'url' => env('DB_URL'),
            'charset' => 'utf8',
            'prefix' => '',
            'prefix_indexes' => true,
            'search_path' => 'public',
            'sslmode' => 'prefer',
            // Sessions run in UTC so timestamptz values come back as +00 (FR-039).
            'timezone' => 'UTC',
            'connect_timeout' => Infrastructure::DB_CONNECT_TIMEOUT_SECONDS,
        ],
    ],

    'migrations' => [
        'table' => 'migrations',
        'update_date_on_publish' => true,
    ],

    'redis' => [
        'client' => 'phpredis',

        'options' => [
            'cluster' => 'redis',
            // Keys are namespaced by App\Infrastructure\Cache\CacheKeyBuilder, not by a client prefix,
            // so Lua scripts and plain commands see the same key names.
            'prefix' => '',
        ],

        // Cache, rate limiting, idempotency.
        Infrastructure::REDIS_CACHE_CONNECTION => [
            'url' => env('REDIS_URL'),
            'timeout' => Infrastructure::REDIS_TIMEOUT_SECONDS,
            'read_timeout' => Infrastructure::REDIS_TIMEOUT_SECONDS,
        ],

        // Queue workers (production instance needs maxmemory-policy noeviction).
        Infrastructure::REDIS_QUEUE_CONNECTION => [
            'url' => env('QUEUE_REDIS_URL'),
            'timeout' => Infrastructure::REDIS_TIMEOUT_SECONDS,
            'read_timeout' => Infrastructure::REDIS_TIMEOUT_SECONDS,
        ],
    ],
];
