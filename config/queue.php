<?php

use App\Infrastructure\Constants\Infrastructure;

return [
    'default' => Infrastructure::QUEUE_CONNECTION,

    'connections' => [
        Infrastructure::QUEUE_CONNECTION => [
            'driver' => 'redis',
            'connection' => Infrastructure::REDIS_QUEUE_CONNECTION,
            'queue' => Infrastructure::QUEUE_DEFAULT,
            'retry_after' => Infrastructure::QUEUE_RETRY_AFTER_SECONDS,
            'block_for' => null,
            'after_commit' => true,
        ],

        'sync' => [
            'driver' => 'sync',
        ],
    ],

    'batching' => [
        'database' => Infrastructure::DB_CONNECTION,
        'table' => 'job_batches',
    ],

    // No feature dispatches jobs yet; failed jobs are discarded until one does.
    'failed' => [
        'driver' => 'null',
    ],
];
