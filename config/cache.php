<?php

use App\Infrastructure\Constants\Infrastructure;

return [
    'default' => Infrastructure::CACHE_STORE,

    'stores' => [
        Infrastructure::CACHE_STORE => [
            'driver' => 'redis',
            'connection' => Infrastructure::REDIS_CACHE_CONNECTION,
            'lock_connection' => Infrastructure::REDIS_CACHE_CONNECTION,
        ],

        'array' => [
            'driver' => 'array',
            'serialize' => false,
        ],
    ],

    'prefix' => Infrastructure::CACHE_PREFIX,
];
