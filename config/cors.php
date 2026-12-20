<?php

use App\Infrastructure\Constants\HttpHeader;

return [
    'paths' => ['v1/*'],

    'allowed_methods' => ['GET', 'POST', 'PATCH', 'DELETE', 'OPTIONS'],

    // Allowlist only (Constitution IV); validated by EnvSchema.
    'allowed_origins' => array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGINS'))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => [
        HttpHeader::AUTHORIZATION,
        HttpHeader::CONTENT_TYPE,
        HttpHeader::IDEMPOTENCY_KEY,
        HttpHeader::REQUEST_ID,
    ],

    'exposed_headers' => [
        HttpHeader::REQUEST_ID,
        HttpHeader::IDEMPOTENCY_REPLAYED,
        HttpHeader::RETRY_AFTER,
    ],

    'max_age' => 600,

    'supports_credentials' => false,
];
