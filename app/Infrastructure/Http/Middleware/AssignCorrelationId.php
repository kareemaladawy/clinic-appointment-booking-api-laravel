<?php

namespace App\Infrastructure\Http\Middleware;

use App\Infrastructure\Constants\HttpHeader;
use App\Infrastructure\Constants\InputLimits;
use App\Infrastructure\Logging\LogContextKey;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Accepts a well-formed X-Request-Id or generates one. Laravel's Context carries it into every
 * log record and every queued job payload; it is echoed on the response.
 */
final class AssignCorrelationId
{
    public function handle(Request $request, Closure $next): Response
    {
        $given = $request->header(HttpHeader::REQUEST_ID);
        $id = is_string($given) && preg_match(InputLimits::REQUEST_ID_PATTERN, $given) === 1
            ? $given
            : (string) Str::uuid();
        Context::add(LogContextKey::CORRELATION_ID, $id);

        $response = $next($request);
        $response->headers->set(HttpHeader::REQUEST_ID, $id);

        return $response;
    }
}
