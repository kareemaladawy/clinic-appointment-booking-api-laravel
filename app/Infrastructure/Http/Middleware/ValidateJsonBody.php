<?php

namespace App\Infrastructure\Http\Middleware;

use App\Infrastructure\Constants\HttpHeader;
use App\Infrastructure\Constants\Infrastructure;
use App\Infrastructure\Errors\AppException;
use App\Infrastructure\Errors\ErrorCode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Body size limit and JSON well-formedness. Laravel silently treats invalid JSON as an empty
 * body; this turns it into 400 MALFORMED_REQUEST_BODY instead.
 */
final class ValidateJsonBody
{
    public function handle(Request $request, Closure $next): Response
    {
        if ((int) $request->header(HttpHeader::CONTENT_LENGTH) > Infrastructure::MAX_BODY_BYTES) {
            throw new AppException(ErrorCode::PAYLOAD_TOO_LARGE, Response::HTTP_REQUEST_ENTITY_TOO_LARGE);
        }
        $content = $request->getContent();
        if (strlen($content) > Infrastructure::MAX_BODY_BYTES) {
            throw new AppException(ErrorCode::PAYLOAD_TOO_LARGE, Response::HTTP_REQUEST_ENTITY_TOO_LARGE);
        }
        if ($request->isJson() && trim($content) !== '') {
            $decoded = json_decode($content, true);
            if (json_last_error() !== JSON_ERROR_NONE || ! is_array($decoded)) {
                throw new AppException(ErrorCode::MALFORMED_REQUEST_BODY, Response::HTTP_BAD_REQUEST);
            }
        }

        return $next($request);
    }
}
