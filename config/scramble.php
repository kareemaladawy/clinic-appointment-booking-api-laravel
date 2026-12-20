<?php

use App\Infrastructure\Http\MiddlewareAlias;
use Dedoc\Scramble\Http\Middleware\RestrictedDocsAccess;
use Dedoc\Scramble\OpenApiVersion;
use Dedoc\Scramble\SecurityDocumentation\MiddlewareAuthSecurityStrategy;
use Dedoc\Scramble\Support\Generator\SecurityScheme;

// OpenAPI generated from the request (FormRequest) and response (JsonResource) classes.
// Served at /docs/api (UI) and /docs/api.json outside production only (RestrictedDocsAccess).
// The design-time contract is specs/002-clinic-booking-api/contracts/openapi.yaml.
return [
    'api_path' => 'v1',

    'api_domain' => null,

    'export_path' => 'docs/openapi.generated.json',

    'cache' => [
        'key' => 'scramble.openapi',
        'store' => 'array',
    ],

    'openapi_version' => OpenApiVersion::V3_1,

    'info' => [
        'version' => '1.0.0',
        'description' => 'Clinic Appointment Booking API. Errors use { statusCode, code, message, correlationId, details? }; lists use { data, page: { size, hasMore, nextCursor } }.',
    ],

    'ui' => [
        'title' => 'Clinic Appointment Booking API',
    ],

    'dev_tools' => [
        'enabled' => false,
    ],

    'renderer' => 'elements',

    'renderers' => [
        'elements' => [
            'view' => 'scramble::docs',
        ],
    ],

    'servers' => null,

    'flatten_deep_query_parameters' => true,

    'middleware' => [
        RestrictedDocsAccess::class,
    ],

    'extensions' => [],

    'security_strategy' => [
        MiddlewareAuthSecurityStrategy::class,
        [
            'middleware' => [MiddlewareAlias::AUTHENTICATE],
            'scheme' => SecurityScheme::http('bearer'),
        ],
    ],
];
