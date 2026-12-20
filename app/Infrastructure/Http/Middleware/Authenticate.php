<?php

namespace App\Infrastructure\Http\Middleware;

use App\Infrastructure\Auth\AccessTokenService;
use App\Infrastructure\Auth\Principal;
use App\Infrastructure\Constants\HttpHeader;
use App\Infrastructure\Errors\AppException;
use App\Infrastructure\Errors\ErrorCode;
use App\Infrastructure\Http\MiddlewareAlias;
use App\Infrastructure\Logging\LogContextKey;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Symfony\Component\HttpFoundation\Response;

/**
 * Verifies the bearer access token and attaches the Principal (401 on any failure).
 *
 * Deny by default: an authenticated route that declares no `role:` middleware is refused with
 * 403, so forgetting the role list can never make a route open to everyone.
 */
final class Authenticate
{
    public function __construct(private readonly AccessTokenService $tokens) {}

    public function handle(Request $request, Closure $next): Response
    {
        $header = (string) $request->header(HttpHeader::AUTHORIZATION);
        if (! str_starts_with($header, HttpHeader::BEARER_PREFIX)) {
            throw new AppException(ErrorCode::AUTHENTICATION_REQUIRED, Response::HTTP_UNAUTHORIZED);
        }
        $principal = $this->tokens->verify(trim(substr($header, strlen(HttpHeader::BEARER_PREFIX))));
        $request->attributes->set(Principal::REQUEST_ATTRIBUTE, $principal);
        Context::add(LogContextKey::USER_ID, $principal->userId);

        if (! self::routeDeclaresRoles($request)) {
            throw new AppException(ErrorCode::INSUFFICIENT_ROLE, Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }

    private static function routeDeclaresRoles(Request $request): bool
    {
        $prefix = MiddlewareAlias::ROLE.MiddlewareAlias::PARAMETER_SEPARATOR;
        foreach ($request->route()?->gatherMiddleware() ?? [] as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
