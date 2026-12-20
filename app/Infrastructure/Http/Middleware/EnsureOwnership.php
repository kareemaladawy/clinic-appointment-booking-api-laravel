<?php

namespace App\Infrastructure\Http\Middleware;

use App\Infrastructure\Auth\Ownership\OwnedResource;
use App\Infrastructure\Auth\Ownership\OwnershipRegistry;
use App\Infrastructure\Auth\Principal;
use App\Infrastructure\Constants\UserRole;
use App\Infrastructure\Errors\AppException;
use App\Infrastructure\Http\MiddlewareAlias;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The single reusable ownership check (Constitution IV). Admins bypass it; a non-owner gets
 * the same 404 as a missing id, and no resource data. Place after ValidateUuidParams.
 */
final class EnsureOwnership
{
    public function __construct(private readonly OwnershipRegistry $registry) {}

    public static function of(OwnedResource $resource, string $routeParameter): string
    {
        return MiddlewareAlias::with(MiddlewareAlias::OWNS, [$resource->value, $routeParameter]);
    }

    public function handle(Request $request, Closure $next, string $resource, string $routeParameter): Response
    {
        $principal = Principal::fromRequest($request);
        if ($principal->is(UserRole::Admin)) {
            return $next($request);
        }
        $owned = OwnedResource::from($resource);
        $id = (string) $request->route($routeParameter);
        if (! $this->registry->resolverFor($owned)->isOwner($principal, $id)) {
            throw new AppException($owned->notFoundCode(), Response::HTTP_NOT_FOUND);
        }

        return $next($request);
    }
}
