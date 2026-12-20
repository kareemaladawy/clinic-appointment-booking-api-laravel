<?php

use App\Infrastructure\Logging\JsonLogFormatter;
use App\Infrastructure\Logging\RedactionProcessor;
use Monolog\Handler\NullHandler;
use Monolog\Handler\StreamHandler;

// One structured JSON record per line (specs/001-project-foundation/contracts/logging.md).
// LOG_CHANNEL picks the stream: stdout in containers, file for local dev, null in tests.
$jsonStream = fn (string $stream): array => [
    'driver' => 'monolog',
    'handler' => StreamHandler::class,
    'handler_with' => ['stream' => $stream],
    'formatter' => JsonLogFormatter::class,
    // Laravel copies the request Context (correlationId, userId) into each record's `extra`.
    'processors' => [RedactionProcessor::class],
    'level' => env('LOG_LEVEL'),
];

return [
    'default' => env('LOG_CHANNEL'),

    'deprecations' => [
        'channel' => 'null',
        'trace' => false,
    ],

    'channels' => [
        'stdout' => $jsonStream('php://stdout'),
        'stderr' => $jsonStream('php://stderr'),
        // Local dev: same JSON lines, appended to a file you can tail.
        'file' => $jsonStream(storage_path('logs/laravel.log')),
        'null' => [
            'driver' => 'monolog',
            'handler' => NullHandler::class,
        ],
        // Laravel falls back to this channel if the configured one cannot be built.
        'emergency' => $jsonStream('php://stderr'),
    ],
];
