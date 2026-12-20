# Phase 0 Research: Project Foundation

**Feature**: [spec.md](./spec.md) | **Plan**: [plan.md](./plan.md) | **Date**: 2026-12-20

Versions were checked against the npm registry on 2026-12-20. Toolchain present locally:
Node 24.21.0, npm 12.2.2, Docker 29.9 with Compose v5.7.

## R1. Runtime, language and module system

- **Decision**: Node.js 24 LTS, TypeScript **6.0.x**, NestJS **12.x**, ES modules
  (`"type": "module"`, `module`/`moduleResolution: nodenext`), Express 5 platform.
- **Rationale**:
  - NestJS 12 ships as ESM (`@nestjs/core` has `"type": "module"`), and `nest new` now defaults
    to the `ts-esm` template.
  - TypeScript 7.x (the native port) is `latest` on npm, but the toolchain doesn't support it:
    `@nestjs/cli` 12 bundles `typescript ~6.0.2`, `typescript-eslint` peers `<6.1.0`, and
    `ts-jest` peers `<7`.
  - Express 5 is the `@nestjs/platform-express` default, and Helmet and body-parser are
    mature on it.
- **Alternatives considered**:
  - TypeScript 7: rejected for now because of the tooling peers above; revisit when
    `@nestjs/cli` moves.
  - CommonJS template: still offered, but it fights the framework's direction and ESM-only
    dependencies.
  - Fastify: faster, but the gain isn't needed at this scale and Express is the default.

## R2. Test runner

- **Decision**: **Vitest 4** (with Vite 8), matching the NestJS 12 ESM template. Unit specs are
  `*.spec.ts` beside the source. Integration specs are `test/**/*.e2e-spec.ts`, with a separate
  config (`vitest.config.e2e.ts`). Supertest drives HTTP calls.
- **Rationale**:
  - Jest's ESM support is still experimental (it needs `--experimental-vm-modules`).
  - Vitest is the framework's own default for ESM projects and runs TS natively.
  - `@vitest/coverage-v8` gives coverage.
- **Risk to verify first in implementation**: Nest DI relies on `emitDecoratorMetadata`. The
  official template uses Vitest without extra plugins, so the Vite 8/Oxc transform is expected
  to emit metadata. The first task MUST prove this with a DI-injected service under Vitest
  before any further work. Fallback: `unplugin-swc` with `decoratorMetadata: true`.
- **Alternatives considered**: Jest with ts-jest (ESM friction); `node:test` (thin Nest
  ecosystem support).
- **Verified (T009)**: constructor-type injection resolves under Vitest 4 / Vite 8 with no
  plugin, so the `unplugin-swc` fallback was not needed.

## R3. Real dependencies in integration tests

- **Decision**: **Testcontainers** (`@testcontainers/postgresql`, `@testcontainers/redis`
  12.x), started once in a Vitest `globalSetup`. Connection URLs are passed to the specs.
  Images are `postgres:18-alpine` and `redis:8-alpine`.
- **Rationale**:
  - The same mechanism works locally and on GitHub-hosted runners, which have Docker.
  - Each run gets fresh, isolated instances.
  - Degraded-health tests can stop and restart a container to simulate an outage (spec
    US2, edge cases).
- **Alternatives considered**: CI `services:` with a local docker-compose stack. It can't
  easily simulate a dependency outage mid-test, and local and CI setup would differ.

## R4. Environment configuration validation

- **Decision**: **Zod 4** schema in `src/lib/config/`, parsed once at bootstrap before
  `NestFactory.create`.
  - `safeParse` collects every issue. On failure the process writes one structured `fatal`
    record listing each failing variable name with the expected format, and never the
    received value. It then exits with code 1.
  - The parsed, typed object is provided through a `AppConfigService` (DI) with typed getters.
  - No `.default()` calls are allowed in the schema, which enforces Constitution IV.
- **Rationale**:
  - Zod is pure functions with no decorators. The same schema validates config in the Nest
    app, the migration CLI and tests, independent of decorator-metadata support.
  - It aggregates all errors, which FR-002 requires.
  - `z.coerce.number().int().min(1).max(65535)` expresses ranges cleanly.
  - HTTP DTOs still use class-validator (Constitution I). Zod is scoped to environment parsing
    only.
- **Alternatives considered**:
  - class-validator plus `validateSync` for env: needs decorator metadata for implicit
    conversion and doesn't work in plain CLI scripts.
  - Joi through `@nestjs/config`: one more style, and its defaults are easy to slip in.
  - `@nestjs/config` itself: its value is `.env` loading and `registerAs`; we only need a
    validated object. `.env` loading for local development uses Node's built-in
    `--env-file-if-exists`, so no dotenv dependency is needed.

## R5. Structured logging and correlation ID

- **Decision**: **pino 10** with **nestjs-pino 5** / pino-http 11.
  - Records are JSON: `level` as a label, `time` as ISO-8601 UTC, `message`, `context`,
    `correlationId`, and metadata.
  - Sensitive data is removed with `redact` (paths for authorization and cookie headers,
    `password`, `token`, `secret`, and `*.password` patterns), using censor `[REDACTED]`.
  - The correlation id comes from pino-http's `genReqId`: it takes `X-Request-Id` if it
    matches `^[A-Za-z0-9._-]{1,128}$`, otherwise generates `crypto.randomUUID()`. It is echoed
    in the `X-Request-Id` response header.
  - nestjs-pino's AsyncLocalStorage binds the request logger, so `PinoLogger` calls inside
    services carry the correlation id automatically.
  - pino-http logs each request once on completion (FR-016). Health routes log at `debug`
    through `customLogLevel` (FR-010).
  - The level comes from `LOG_LEVEL`.
- **Rationale**:
  - pino is the fastest mainstream Node logger and emits JSON natively.
  - nestjs-pino replaces Nest's logger app-wide (`app.useLogger`), so framework logs share the
    format.
  - Redaction is built in.
- **Alternatives considered**:
  - Winston: slower, and JSON plus ALS needs more glue.
  - Nest's built-in `ConsoleLogger({ json: true })`: no redaction and no request correlation.
- **Note**: no `pino-pretty` dependency. Developers who want readable output can pipe locally
  (`| npx pino-pretty`).

## R6. Health checks

- **Decision**: a **custom `HealthModule`**, not `@nestjs/terminus`.
  - Each infrastructure client implements a `Pingable` interface (`ping(): Promise<void>`):
    Postgres `SELECT 1` through Knex, Redis `PING` on the cache connection, `PING` on the queue
    connection.
  - `HealthService` runs all probes in parallel with `Promise.allSettled`. Each probe is
    wrapped in a shared `withTimeout` utility (`HEALTH_CHECK_TIMEOUT_MS`, required config).
  - It returns per-dependency `{ status: up|down, responseTimeMs }`, with no error text.
  - Liveness never touches dependencies. Readiness returns 200 when all dependencies are up,
    otherwise 503. While shutting down it returns 503 without probing.
- **Rationale**:
  - Terminus's response shape includes raw error messages from failed indicators, which
    conflicts with FR-009. Overriding that costs more than the roughly 60 lines the custom
    service needs.
  - The custom version gives full control of the response contract and avoids a dependency.
  - Parallel probes with an 800 ms timeout keep worst-case readiness under the 1 s SC-002
    budget.
- **Alternatives considered**: Terminus (above); a single combined `/health` endpoint
  (rejected because orchestrators need separate liveness and readiness signals).

## R7. Database access and migrations

- **Decision**: **Knex 3.3** with **pg 8**.
  - A singleton `DatabaseService` owns the Knex instance (pool min/max from config). It
    exposes `ping()`, a `transaction(fn)` helper for services, and destroys the pool on
    shutdown.
  - Migrations are TypeScript files in `/migrations` (`YYYYMMDDHHMMSS_name.ts`) and are
    compiled with the app.
  - A small migration CLI (`src/lib/database/cli/migrate.ts`) loads the validated config and
    calls `knex.migrate.latest | rollback | make | status`. It runs from the compiled build in
    every environment.
  - The baseline migration is an intentional no-op that establishes the `knex_migrations`
    history (spec Assumptions).
- **Rationale**:
  - Running the CLI from compiled output avoids ESM/TS loader issues: knex's CLI with an ESM TS
    knexfile needs a loader, and Node's type stripping needs `.ts` import specifiers that
    conflict with the `nodenext` build. It also makes dev and prod identical.
  - Reusing the Zod config means the CLI fails fast just like the app.
- **Migration testing**:
  - `test/migrations/migrations.e2e-spec.ts` runs `latest → rollback(all) → latest` against
    the Testcontainers Postgres.
  - CI also runs the CLI path against a service container, so the shipped script is proven
    too.
- **Alternatives considered**: the knex CLI with a knexfile (loader friction under ESM);
  Prisma or TypeORM (the constitution fixes Knex).

## R8. Redis connections: cache and queue

- **Decision**: two separate **ioredis 6** connections, configured by `REDIS_URL` (cache) and
  `QUEUE_REDIS_URL` (BullMQ). Both may point at the same server in development.
  - The queue connection uses `maxRetriesPerRequest: null` and `enableReadyCheck: false`, as
    BullMQ requires.
  - Both connections use `lazyConnect` with a bounded reconnect strategy, so a down Redis at
    startup doesn't crash the process. Readiness reports it down and recovers automatically
    (spec edge cases).
  - **bullmq 6** is installed, but no queues or processors are created (spec Assumptions).
    The foundation only owns the connection.
- **Rationale**:
  - BullMQ requires `maxmemory-policy noeviction`, while caches usually want `allkeys-lru`.
    Separate URLs let production use separately tuned instances without code changes.
  - BullMQ's blocking commands need connection options that differ from the cache client's.
- **Alternatives considered**: one shared connection (the eviction-policy conflict and
  blocking-command interference); `@nestjs/bullmq` now (adds nothing until a queue exists).

## R9. Error envelope and error codes

- **Decision**:
  - `ErrorCode` is a string enum in `src/lib/errors/error-code.enum.ts` with stable
    SCREAMING_SNAKE values: `VALIDATION_FAILED`, `MALFORMED_REQUEST_BODY`, `ROUTE_NOT_FOUND`,
    `PAYLOAD_TOO_LARGE`, `INTERNAL_ERROR`, `SERVICE_UNAVAILABLE`.
  - `AppException` (extends `HttpException`) carries `{ code, status, message, details? }`.
  - A global `AllExceptionsFilter` maps every error to the envelope
    `{ statusCode, code, message, correlationId, details? }`:
    - `AppException` keeps its own code.
    - The class-validator `BadRequestException` produced by the `ValidationPipe`
      `exceptionFactory` becomes `VALIDATION_FAILED` with field details.
    - Nest's `NotFoundException` for an unmatched route becomes `ROUTE_NOT_FOUND`.
    - body-parser errors become `PAYLOAD_TOO_LARGE` (`entity.too.large`) or
      `MALFORMED_REQUEST_BODY` (`entity.parse.failed`).
    - Anything else becomes `INTERNAL_ERROR` 500.
  - 5xx errors are logged at `error` with the stack, code, method, route and user id (when
    `req.user` exists). 4xx errors are logged at `warn` without the stack.
- **HTTP status codes**: use NestJS's built-in `HttpStatus` enum (`@nestjs/common`) as the single
  shared definition required by Constitution I. Re-declaring it would duplicate it for no
  benefit.
- **Verification note**: whether body-parser errors reach Nest's global filter under
  `@nestjs/platform-express` 12 MUST be confirmed by the oversized-body and malformed-JSON
  integration tests. If they bypass the filter, register the body parser explicitly
  (`bodyParser: false`, plus `app.use(json({ limit }))`) and add a final Express error
  middleware that delegates to the same envelope builder.
- **Verified (T052)**: body-parser errors do reach the global filter. NestJS's Express adapter
  wraps a JSON syntax error in a `BadRequestException` and keeps the original as `cause`. The
  filter therefore reads `type` from the error or its `cause`.
  - The planned fallback was not used as written. Instead, JSON parsing runs as a NestJS
    middleware (`JsonBodyModule`) registered **after** the logger middleware, with
    `bodyParser: false` on the app. That way a rejected body already has its correlation id
    and gets a completion record. Registering the parser with `app.use` would run it before
    the logger.
  - Related logger findings:
    - pino-http's `quietReqLogger` with `reqId` renamed to `correlationId` keeps request-scoped
      logs free of duplicate `req` keys.
    - pino-http runs pino's standard error serializer before custom ones, so pre-shaped error
      objects are recovered from its `raw` property.
    - The filter logs `originalUrl`, because Express strips the mount path from `url`.
- **Alternatives considered**: RFC 9457 Problem Details. It is a good standard, but the
  constitution fixes the envelope fields. A later amendment could adopt it.

## R10. HTTP hardening and API surface

- **Decision**:
  - `helmet` 9 with its defaults.
  - CORS with an explicit origin allowlist from `CORS_ALLOWED_ORIGINS` (comma-separated, an
    empty list is not allowed).
  - JSON body limit of `100kb` as a named constant in `src/lib/constants`. It isn't a secret,
    and tuning it is a code change reviewed in a PR.
  - Global `ValidationPipe` with `whitelist`, `forbidNonWhitelisted` and `transform`.
  - Global prefix `v1`, with `health/live` and `health/ready` excluded.
  - `app.set('trust proxy', …)` is not set until a deployment topology exists.
  - **`@nestjs/swagger` 12** builds the OpenAPI document from DTOs. It is served at `/docs`
    only when `NODE_ENV !== production`.
- **Rationale**: FR-020 to FR-022 and the Constitution IV baseline. Swagger is included now
  because the constitution requires the OpenAPI document to come from DTOs, and every later
  module inherits the setup.
- **Alternatives considered**: URI versioning through `enableVersioning`. That is more
  machinery than one static prefix needs; adopt it when a v2 appears.

## R11. Graceful shutdown

- **Decision**:
  - `app.enableShutdownHooks()`.
  - NestJS's `app.close()` runs its hooks in a fixed order: `onModuleDestroy`, then
    `beforeApplicationShutdown`, then its own HTTP server close, then `onApplicationShutdown`.
    The design follows that order:
    1. `onModuleDestroy`: `LifecycleService` sets `isShuttingDown`, so readiness returns 503
       from then on.
    2. `beforeApplicationShutdown`: `LifecycleService` drains the HTTP server itself
       (Express 5 `server.close()` plus `closeIdleConnections()`), awaited and raced against
       `SHUTDOWN_GRACE_PERIOD_MS`. When the grace period expires, `closeAllConnections()` runs
       and a `warn` record is logged. Database and Redis connections stay open throughout, so
       in-flight requests can finish their work.
    3. NestJS's own HTTP close then runs on an already-closed server and must be tolerated.
    4. `onApplicationShutdown`: the Knex pool is destroyed and both Redis connections are
       closed with `quit()`.
  - Infrastructure teardown MUST NOT happen in `onModuleDestroy`, because that hook runs
    before the drain and would cut off in-flight requests.
  - Process-level `unhandledRejection` and `uncaughtException` handlers log `fatal` with the
    stack. For `uncaughtException` the process exits with code 1.
- **Rationale**: meets FR-023 and SC-008, and avoids being killed mid-request by orchestrators.
- **Alternatives considered**: a pre-stop sleep or drain delay. That belongs to deployment
  manifests, which are out of scope.

## R12. Lint, format, CI

- **Decision**:
  - Lint and format: **oxlint** with `--type-aware`, matching the NestJS 12 template, with
    `typescript/no-explicit-any: error` and `no-console: error` (Constitution I and V).
    **Prettier 3** handles formatting. `tsc --noEmit` does the typecheck.
  - CI: **GitHub Actions**, `.github/workflows/ci.yml`, on `push` and `pull_request`, with
    `concurrency` cancel-in-progress. It runs Node 24 with the npm cache.
  - Job `quality`: `npm ci` → `npm audit --omit=dev --audit-level=high` → lint → format check
    → typecheck → unit tests (with coverage) → build.
  - The audit step enforces Constitution IV ("dependencies MUST be kept free of known high or
    critical vulnerabilities"). It covers runtime dependencies only: those are what ship, and
    dev-tool advisories would block merges for code that never reaches production. Review dev
    advisories periodically with a plain `npm audit`.
  - Job `integration`, which runs after `quality`: `npm ci` → build → integration tests
    (Testcontainers) → migration CLI `latest → rollback --all → latest` against a `postgres`
    service container.
  - Merge blocking: requires a branch-protection rule (repository setting, documented in
    quickstart). It can't be expressed in the workflow file.
- **Rationale**: following the framework's defaults keeps the setup simple. oxlint is much
  faster than ESLint and type-aware through `oxlint-tsgolint`. Two jobs give fast feedback on
  cheap checks. The pipeline is expected to take about 4 to 6 minutes, well under the 10
  minute SC-006 budget.
- **Alternatives considered**: ESLint 10 with typescript-eslint (slower, and its TS peer cap
  is tighter); a single CI job (slower feedback).

## R13. Time utilities

- **Decision**: `src/pkg/time/` exports duration helpers that return milliseconds
  (`seconds(n)`, `minutes(n)`, `hours(n)`, `days(n)`) and `nowUtc()`. Unit tests cover them.
  Date arithmetic for booking (time zones, slots) is deferred to the booking feature.
- **Rationale**: Constitution I bans inline time arithmetic. The foundation only needs
  durations (timeouts, grace periods, reconnect back-off).
- **Alternatives considered**: adding `date-fns` or Luxon now (YAGNI until slot logic arrives).

## Resolved unknowns

Every Technical Context item in [plan.md](./plan.md) is resolved above. Two items have no open
questions but MUST be verified early in implementation, with fallbacks already defined:

- decorator metadata under Vitest (R2);
- body-parser errors reaching the global filter (R9).
