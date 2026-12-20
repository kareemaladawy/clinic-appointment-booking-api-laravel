<?php

namespace App\Infrastructure\Http\Middleware;

use App\Infrastructure\Logging\AppLogger;
use App\Support\Time\Duration;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * One "request completed" record per request. The path is logged without its query string
 * (which can carry tokens or personal data). Health probes log at debug, 4xx at warning,
 * 5xx at error.
 */
final class LogRequest
{
    private const HEALTH_PATH_PREFIX = 'health/';

    public function handle(Request $request, Closure $next): Response
    {
        $startedAt = microtime(true);
        $response = $next($request);

        $status = $response->getStatusCode();
        $meta = [
            'req' => ['method' => $request->getMethod(), 'path' => $request->getPathInfo()],
            'res' => ['statusCode' => $status],
            'responseTimeMs' => Duration::elapsedMilliseconds($startedAt, microtime(true)),
        ];
        $logger = AppLogger::for('HTTP');
        match (true) {
            $status >= Response::HTTP_INTERNAL_SERVER_ERROR => $logger->error('request completed', $meta),
            $status >= Response::HTTP_BAD_REQUEST => $logger->warning('request completed', $meta),
            $request->is(self::HEALTH_PATH_PREFIX.'*') => $logger->debug('request completed', $meta),
            default => $logger->info('request completed', $meta),
        };

        return $response;
    }
}
