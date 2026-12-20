<?php

namespace App\Infrastructure\Http\Middleware;

use App\Infrastructure\Errors\AppException;
use App\Infrastructure\Errors\ErrorCode;
use App\Infrastructure\Errors\ErrorDetail;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Malformed ids in a path (`{...Id}` parameters) are a 400 naming the parameter, never a 500. */
final class ValidateUuidParams
{
    private const ID_SUFFIX = 'Id';

    public function handle(Request $request, Closure $next): Response
    {
        $details = [];
        foreach ($request->route()?->parameters() ?? [] as $name => $value) {
            if (str_ends_with($name, self::ID_SUFFIX) && (! is_string($value) || ! Str::isUuid($value))) {
                $details[] = new ErrorDetail($name, 'The '.$name.' must be a valid UUID.');
            }
        }
        if ($details !== []) {
            throw new AppException(ErrorCode::VALIDATION_FAILED, Response::HTTP_BAD_REQUEST, $details);
        }

        return $next($request);
    }
}
