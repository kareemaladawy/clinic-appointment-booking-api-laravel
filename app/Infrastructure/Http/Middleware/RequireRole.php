<?php

namespace App\Infrastructure\Http\Middleware;

use App\Infrastructure\Auth\Principal;
use App\Infrastructure\Auth\RoleCheck;
use App\Infrastructure\Constants\UserRole;
use App\Infrastructure\Errors\AppException;
use App\Infrastructure\Errors\ErrorCode;
use App\Infrastructure\Http\MiddlewareAlias;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Route usage: ->middleware(RequireRole::of(UserRole::Patient, UserRole::Admin)). */
final class RequireRole
{
    public static function of(UserRole ...$roles): string
    {
        return MiddlewareAlias::with(MiddlewareAlias::ROLE, array_map(fn (UserRole $r): string => $r->value, $roles));
    }

    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $allowed = array_map(fn (string $r): UserRole => UserRole::from($r), $roles);
        if (! RoleCheck::allows(Principal::fromRequest($request)->role, $allowed)) {
            throw new AppException(ErrorCode::INSUFFICIENT_ROLE, Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
