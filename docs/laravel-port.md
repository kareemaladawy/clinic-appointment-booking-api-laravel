# Laravel port: how the specs map to this code

The specs in [specs/](../specs) and the constitution in
[.specify/memory/constitution.md](../.specify/memory/constitution.md) were written for the
original TypeScript/NestJS/Knex implementation (`clinic-appointment-booking-api`). This
repository implements the **same product, contracts and rules** in PHP 8.4 and Laravel 13.
Behavior visible over HTTP (routes, request/response shapes, status codes, error codes,
pagination envelope) follows [contracts/endpoints.md](../specs/002-clinic-booking-api/contracts/endpoints.md)
and [contracts/error-codes.md](../specs/002-clinic-booking-api/contracts/error-codes.md) unchanged.

When a spec names a NestJS or Node concept, read it as the Laravel equivalent below.

## Stack

| Spec / Nest concept | Laravel implementation |
| --- | --- |
| TypeScript strict, ESLint/oxlint, Prettier | PHP 8.4 with typed signatures everywhere, checked by PHPStan level 6 (Larastan); Laravel Pint for formatting |
| NestJS modules `src/app/<module>` | `app/Modules/<Module>/{Controllers,Services,Repositories,Entities,Requests,Resources}` |
| `src/lib` (app infrastructure) | `app/Infrastructure` |
| `src/pkg` (framework-agnostic utils) | `app/Support` |
| DTO classes with class-validator (whitelist + forbid unknown) | FormRequest classes (`app/Modules/*/Requests`) extending [ApiRequest](../app/Infrastructure/Http/Requests/ApiRequest.php), which rejects unknown body and query fields |
| Response DTOs | JsonResource classes (`app/Modules/*/Resources`) |
| Knex query builder, `trx` parameters | Laravel query builder on an injected `ConnectionInterface`. Repositories share the connection, so every query inside [Transactions::run](../app/Infrastructure/Database/Transactions.php) joins the transaction (nested calls become savepoints); no `trx` argument is passed around |
| Knex migrations (`.ts`) | Laravel migrations with raw SQL; identical names for every table, constraint and index |
| Zod env schema, `AppConfigService` | [EnvSchema](../app/Infrastructure/Config/EnvSchema.php) validated in `AppServiceProvider::register`, read through [AppConfig](../app/Infrastructure/Config/AppConfig.php). The raw values are snapshotted in [config/clinic.php](../config/clinic.php) so validation also works with `config:cache` |
| `HttpStatus` enum | `Symfony\Component\HttpFoundation\Response::HTTP_*` constants |
| `AppException(ErrorCode.X, HttpStatus.Y)` | `AppException(ErrorCode::X, Response::HTTP_Y)`, rendered by [ExceptionRenderer](../app/Infrastructure/Errors/ExceptionRenderer.php) |
| pino JSON logger, `new Logger(Context)` | Monolog with [JsonLogFormatter](../app/Infrastructure/Logging/JsonLogFormatter.php) and [RedactionProcessor](../app/Infrastructure/Logging/RedactionProcessor.php); `AppLogger::for(self::class)` |
| AsyncLocalStorage correlation id | Laravel `Context` (`correlationId`, `userId`), automatically added to every log record and propagated to queued jobs |
| Guards: `AuthGuard`, `RolesGuard`, `OwnershipGuard`, `RateLimitGuard` | Route middleware: `auth.jwt` ([Authenticate](../app/Infrastructure/Http/Middleware/Authenticate.php), deny by default), `role:` ([RequireRole](../app/Infrastructure/Http/Middleware/RequireRole.php)), `owns:` ([EnsureOwnership](../app/Infrastructure/Http/Middleware/EnsureOwnership.php)), `rate.limit:` ([RateLimit](../app/Infrastructure/Http/Middleware/RateLimit.php)) |
| `@Roles(...)` decorator | `RequireRole::of(UserRole::Patient, ...)` in [routes/api.php](../routes/api.php) |
| `IdempotencyInterceptor` | [Idempotent](../app/Infrastructure/Http/Middleware/Idempotent.php) middleware |
| `jose` HS256 JWT | `firebase/php-jwt`, algorithm pinned, inside [AccessTokenService](../app/Infrastructure/Auth/AccessTokenService.php) |
| `argon2` npm package | PHP `password_hash(PASSWORD_ARGON2ID)` with parameters from config |
| Swagger from DTOs at `/docs` | `dedoc/scramble` generating OpenAPI 3.1 from FormRequests and Resources at `/docs/api` (non-production only) |
| Vitest unit tests beside source | PHPUnit `tests/Unit` (pure logic and services with Mockery mocks) |
| Vitest + Testcontainers integration tests | PHPUnit `tests/Feature` against the docker-compose Postgres 18 and Redis 8 (`clinic_test` database, Redis DBs 14/15). `RefreshDatabase` migrates once and wraps each test in a transaction |
| BullMQ worker | Laravel queue on the `queue` Redis connection (`QUEUE_REDIS_URL`), pinged by `/health/ready`. No feature dispatches jobs yet |
| `npm run job:backfill-doctor-slugs` | `php artisan doctors:backfill-slugs` |
| `npm run db:seed` / `db:generate-volume` / `db:explain` / `demo:concurrent-booking` | `php artisan db:seed` / `db:generate-volume` / `db:explain` / `demo:concurrent-booking` |

## Deliberate differences

- **Primary keys** are UUIDv7 generated in PHP (`Str::uuid7()`) instead of Postgres's
  `uuidv7()`. Same properties: time-ordered, explicit and no column default.
- **No connection pool settings.** PHP opens one connection per request or worker process, so
  `DATABASE_POOL_MIN`/`MAX` don't exist. Put PgBouncer in front of Postgres when you scale out.
- **`TRUST_PROXY_HOPS` became `TRUSTED_PROXIES`** (`none`, `*` or IPs/CIDRs), because Laravel
  trusts proxies by address, not by hop count.
- **New variables** `APP_DEBUG` and `LOG_CHANNEL` (`stdout`/`stderr`/`file`/`null`). `PORT` and
  `SHUTDOWN_GRACE_PERIOD_MS` are gone: the PHP process model has no long-lived server to drain;
  the web server or process manager owns graceful shutdown.
- **Dummy password hash.** PHP has no long-lived boot, so the timing-equalizing dummy hash is
  computed once per parameter set and cached in Redis instead of being made at startup.
- **Constraint names in PDO errors.** PDO doesn't expose the constraint field, so
  [PgError](../app/Infrastructure/Database/PgError.php) matches SQLSTATE plus the quoted
  constraint identifier in the driver message. Quoted identifiers survive message localization.
- **Error catalogue additions** (append-only): `METHOD_NOT_ALLOWED` (405).
- **Health response shape:** `{ status: "ok" | "unavailable", checks: { database, redis, queue } }`.
- **Concurrency tests** spawn real PHP processes ([tests/Support/http_worker.php](../tests/Support/http_worker.php)),
  each a full app instance sending one request through the HTTP kernel at a shared instant.
- **Slug migration 5 is implemented** (`2026_12_21_000500_enforce_doctors_slug.php`). The Node
  repository had only reached migration 4.

## Not done yet

- `bench:hot-paths` (p95 latency evidence for SC-005/SC-006) has no command in this port yet.
  The query plans show the read paths at under 1 ms of database time at the reference volume.
