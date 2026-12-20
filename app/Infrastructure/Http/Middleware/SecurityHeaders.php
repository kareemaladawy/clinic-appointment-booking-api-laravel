<?php

namespace App\Infrastructure\Http\Middleware;

use App\Infrastructure\Config\AppConfig;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Helmet-equivalent response headers for a JSON API. */
final class SecurityHeaders
{
    private const HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'DENY',
        'Referrer-Policy' => 'no-referrer',
        'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'",
        'Cross-Origin-Opener-Policy' => 'same-origin',
        'Cross-Origin-Resource-Policy' => 'same-origin',
        'X-Permitted-Cross-Domain-Policies' => 'none',
    ];

    private const HSTS_HEADER = 'Strict-Transport-Security';

    private const HSTS_VALUE = 'max-age=31536000; includeSubDomains';

    public function __construct(private readonly AppConfig $config) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        foreach (self::HEADERS as $name => $value) {
            $response->headers->set($name, $value);
        }
        if ($this->config->isProduction()) {
            $response->headers->set(self::HSTS_HEADER, self::HSTS_VALUE);
        }
        $response->headers->remove('X-Powered-By');

        return $response;
    }
}
