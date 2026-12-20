<?php

use App\Infrastructure\Errors\AppException;
use App\Infrastructure\Errors\ExceptionRenderer;
use App\Infrastructure\Http\Middleware\AssignCorrelationId;
use App\Infrastructure\Http\Middleware\Authenticate;
use App\Infrastructure\Http\Middleware\EnsureOwnership;
use App\Infrastructure\Http\Middleware\Idempotent;
use App\Infrastructure\Http\Middleware\LogRequest;
use App\Infrastructure\Http\Middleware\RateLimit;
use App\Infrastructure\Http\Middleware\RequireRole;
use App\Infrastructure\Http\Middleware\SecurityHeaders;
use App\Infrastructure\Http\Middleware\ValidateJsonBody;
use App\Infrastructure\Http\Middleware\ValidateUuidParams;
use App\Infrastructure\Http\MiddlewareAlias;
use App\Infrastructure\Logging\LogContextKey;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Context;
use Illuminate\Validation\ValidationException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        apiPrefix: '',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Outermost first: the correlation id must exist before anything logs.
        $middleware->prepend([AssignCorrelationId::class, LogRequest::class, SecurityHeaders::class]);
        $middleware->append(ValidateJsonBody::class);
        // Stateless JSON API: no cookies, sessions or CSRF.
        $middleware->api(remove: [SubstituteBindings::class]);
        $middleware->alias([
            MiddlewareAlias::AUTHENTICATE => Authenticate::class,
            MiddlewareAlias::ROLE => RequireRole::class,
            MiddlewareAlias::UUID_PARAMS => ValidateUuidParams::class,
            MiddlewareAlias::OWNS => EnsureOwnership::class,
            MiddlewareAlias::RATE_LIMIT => RateLimit::class,
            MiddlewareAlias::IDEMPOTENT => Idempotent::class,
        ]);
        // Keep declaration order for our route middleware (see routes/api.php).
        $middleware->priority([]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Expected failures are part of the contract, not application errors.
        $exceptions->dontReport([AppException::class, ValidationException::class]);
        $exceptions->context(fn (): array => array_filter([
            LogContextKey::USER_ID => Context::get(LogContextKey::USER_ID),
            'route' => request()->route()?->getName(),
        ]));
        // Every response, including 404s for unknown routes, uses the error envelope.
        $exceptions->shouldRenderJsonWhen(fn (): bool => true);
        $exceptions->render(fn (Throwable $e, Request $request) => app(ExceptionRenderer::class)->render($e));
    })->create();
