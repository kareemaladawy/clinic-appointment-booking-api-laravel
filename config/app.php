<?php

// Required variables have no fallbacks here: they are validated at boot by
// App\Infrastructure\Config\EnvSchema (see config/clinic.php).

return [
    'name' => 'Clinic Appointment Booking API',

    'env' => env('APP_ENV'),

    'debug' => (bool) env('APP_DEBUG'),

    // Used only by framework internals; the API never builds absolute URLs.
    'url' => 'http://localhost',

    'timezone' => 'UTC',

    'locale' => 'en',

    'fallback_locale' => 'en',

    'faker_locale' => 'en_US',

    'cipher' => 'AES-256-CBC',

    // The API is stateless (no sessions, cookies or encrypted payloads), so no APP_KEY is needed.
    'key' => env('APP_KEY'),

    'previous_keys' => [],

    'maintenance' => [
        'driver' => 'file',
    ],
];
