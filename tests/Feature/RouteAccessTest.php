<?php

namespace Tests\Feature;

use App\Infrastructure\Http\MiddlewareAlias;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Tests\TestCase;

/**
 * Deny by default: every /v1 route is either explicitly public or authenticated AND declares
 * its allowed roles. Adding a route without either fails this test.
 */
final class RouteAccessTest extends TestCase
{
    private const PUBLIC_ROUTES = ['auth.register', 'auth.login', 'auth.refresh', 'auth.logout'];

    public function test_every_v1_route_is_public_or_declares_roles(): void
    {
        $v1 = array_filter(Router::getRoutes()->getRoutes(), fn (Route $r): bool => str_starts_with($r->uri(), 'v1/'));
        $this->assertNotEmpty($v1);

        foreach ($v1 as $route) {
            $name = (string) $route->getName();
            $middleware = $route->gatherMiddleware();
            if (in_array($name, self::PUBLIC_ROUTES, true)) {
                $this->assertNotContains(MiddlewareAlias::AUTHENTICATE, $middleware, "{$name} is public");

                continue;
            }
            $this->assertContains(MiddlewareAlias::AUTHENTICATE, $middleware, "{$name} must authenticate");
            $roles = array_filter($middleware, fn (mixed $m): bool => is_string($m) && str_starts_with($m, MiddlewareAlias::ROLE.':'));
            $this->assertCount(1, $roles, "{$name} must declare exactly one role list");
        }
    }

    public function test_ownership_checks_run_after_role_and_uuid_checks(): void
    {
        foreach (Router::getRoutes()->getRoutes() as $route) {
            $middleware = array_values(array_filter($route->gatherMiddleware(), 'is_string'));
            $owns = $this->indexOfPrefix($middleware, MiddlewareAlias::OWNS.':');
            if ($owns === null) {
                continue;
            }
            $this->assertLessThan($owns, $this->indexOfPrefix($middleware, MiddlewareAlias::ROLE.':'), (string) $route->getName());
            $this->assertLessThan($owns, array_search(MiddlewareAlias::UUID_PARAMS, $middleware, true), (string) $route->getName());
        }
    }

    /** @param list<string> $middleware */
    private function indexOfPrefix(array $middleware, string $prefix): ?int
    {
        foreach ($middleware as $i => $m) {
            if (str_starts_with($m, $prefix)) {
                return $i;
            }
        }

        return null;
    }
}
