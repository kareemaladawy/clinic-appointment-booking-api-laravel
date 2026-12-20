---

description: "Task list for the Project Foundation feature"
---

# Tasks: Project Foundation

**Input**: Design documents from `specs/001-project-foundation/`

**Prerequisites**: [plan.md](./plan.md), [spec.md](./spec.md), [research.md](./research.md),
[data-model.md](./data-model.md), [contracts/](./contracts/), [quickstart.md](./quickstart.md)

**Tests**: REQUIRED. Spec FR-030 and Constitution Principle II (non-negotiable) call for them.
Within each story, the test tasks come first and MUST fail before the implementation exists.

**Organization**: tasks are grouped by user story. This is an infrastructure feature, so the
stories build on each other in layers. Their dependencies are stated explicitly in the
Dependencies section.

## Format: `[ID] [P?] [Story] Description`

- **[P]**: can run in parallel (different files, no dependency on an incomplete task)
- **[Story]**: the user story from spec.md (US1 to US6)
- Paths are repository-relative. The layout is in the plan's Project Structure section.

---

## Phase 1: Setup (Shared Infrastructure)

**Purpose**: an ESM NestJS 12 project skeleton that builds, lints and runs Vitest.

- [X] T001 Create `package.json` with `"type": "module"`, `"private": true` and
  `"engines": { "node": ">=24" }`. Install the runtime and dev dependencies listed in plan.md
  Technical Context. Pin `typescript` to `~6.0`, not 7.x (research R1). Dev dependencies:
  - `@nestjs/cli`, `@nestjs/schematics`, `@nestjs/testing`
  - `vitest@^4`, `vite@^8`, `@vitest/coverage-v8`
  - `supertest`, `@types/supertest`, `@types/express`, `@types/node@^24`
  - `@testcontainers/postgresql`, `@testcontainers/redis`
  - `oxlint`, `oxlint-tsgolint`, `prettier`
- [X] T002 [P] Create `tsconfig.json`, `tsconfig.build.json` and `nest-cli.json`:
  - `tsconfig.json` mirrors the NestJS 12 `ts-esm` template options (research R1), with
    `strict: true`, `rootDir: "."`, and `include` set to `src`, `migrations` and `test`.
  - `tsconfig.build.json` compiles only `src` and `migrations`, excluding `**/*.spec.ts` and
    `test`. Output goes to `dist/src` and `dist/migrations`.
- [X] T003 [P] Create `vitest.config.ts` and `vitest.config.e2e.ts`:
  - `vitest.config.ts` runs unit specs: `src/**/*.spec.ts`, globals on, node environment.
  - `vitest.config.e2e.ts` runs integration specs: `test/**/*.e2e-spec.ts`, with
    `globalSetup: test/support/global-setup.ts`, `fileParallelism: false`, and a 60 s
    hook/test timeout.
- [X] T004 [P] Create `.oxlintrc.json` and `.prettierrc`:
  - `.oxlintrc.json`: type-aware, with `typescript/no-explicit-any: error`,
    `typescript/no-floating-promises: error` and `no-console: error` (research R12).
  - `.prettierrc`: single quotes, trailing commas, 100-column print width.
- [X] T005 [P] Create `.gitignore` and `.nvmrc`:
  - `.gitignore` covers `node_modules`, `dist`, `coverage`, `.env` and `.env.*`, with
    `!.env.example` and `.claude/settings.local.json`.
  - `.nvmrc` contains `24`.
- [X] T006 [P] Create `docker-compose.yml` with `postgres:18-alpine` (db/user/password `clinic`,
  port 5432, `pg_isready` healthcheck, named volume) and `redis:8-alpine` (port 6379,
  `redis-cli ping` healthcheck). It is for local development only (research R3).
- [X] T007 Add the npm scripts listed in plan.md Implementation Notes §6 to `package.json`:
  - `start:dev`: `node --env-file-if-exists=.env node_modules/@nestjs/cli/bin/nest.js start --watch`.
    The Nest CLI process loads `.env` and the app it spawns inherits the environment. This works
    under cmd.exe on Windows too. Avoid `VAR=x cmd` prefixes and the unverified `--exec` flags.
  - `start:prod`: `node dist/src/main.js`
  - `migrate:*`: run `node --env-file-if-exists=.env dist/src/lib/database/cli/migrate.js <cmd>`
    after `npm run build`
  - `test`: `vitest run`
  - `test:integration`: `npm run build && vitest run --config vitest.config.e2e.ts`
  - `typecheck`: `tsc --noEmit`
  - `format:check`: `prettier --check .`
- [X] T008 Create the directory skeleton (`src/app`, `src/lib`, `src/pkg`, `migrations`,
  `test/support/fixtures`, `test/integration`, `test/migrations`). Add a minimal
  `src/app.module.ts` exposing `AppModule`.
- [X] T009 De-risk decorator metadata (research R2). Write `src/app.module.spec.ts`. It builds a
  `Test.createTestingModule` with two plain `@Injectable()` classes, where one depends on the
  other only through its constructor type (no `@Inject` token), and asserts that the dependency
  resolves.
  - Run `npm test`.
  - If it fails, add `unplugin-swc` with `decoratorMetadata: true` to both Vitest configs and
    re-run.
  - Do not continue until this passes.

**Checkpoint**: `npm run build`, `npm run lint` and `npm test` all succeed on the empty skeleton.

---

## Phase 2: Foundational (Blocking Prerequisites)

**Purpose**: shared constants, utilities, typed configuration, the base logger, the
app-configuration function, and the test harness, which every story uses.

**⚠️ CRITICAL**: no user story work can begin until this phase is complete.

- [X] T010 [P] Create the shared enums and constants in `src/lib/constants/`:
  - `node-env.enum.ts`, values per data-model.md `AppConfig.nodeEnv`
  - `log-level.enum.ts`, values per data-model.md `AppConfig.logLevel`
  - `health.enum.ts`: `HealthStatus`, `DependencyStatus` and `DependencyName`, per data-model.md
    §2 `ReadinessResponse.status`, `DependencyCheckResult.status` and `ReadinessResponse.checks`
    keys
  - `http.constants.ts`: `REQUEST_ID_HEADER = 'x-request-id'`, `JSON_BODY_LIMIT = '100kb'`,
    `API_PREFIX = 'v1'`, and the health route paths `health/live` and `health/ready`
  - an `index.ts` barrel
- [X] T011 [P] Create the time utilities and their unit tests in `src/pkg/time/time.ts` and
  `src/pkg/time/time.spec.ts`. Export `seconds`, `minutes`, `hours` and `days` (each returns
  milliseconds) and `nowUtc()` (research R13).
- [X] T012 [P] Create `withTimeout` and its unit tests in `src/pkg/async/with-timeout.ts` and
  `src/pkg/async/with-timeout.spec.ts`:
  - It resolves or rejects with the wrapped promise.
  - It rejects with an exported `TimeoutError` once the time is up.
  - It always clears its timer, which the test checks with fake timers.
- [X] T013 [P] Write the env schema unit tests in `src/lib/config/env.schema.spec.ts`. They
  cover every data-model.md §1 `AppConfig` field:
  - an accepted value
  - a rejected value at each boundary: port 0 and 65536, poolMin -1, health timeout 49 and 901,
    grace period 999 and 120001
  - a non-URL `DATABASE_URL`
  - an origin with a path in `CORS_ALLOWED_ORIGINS`
  - `DATABASE_POOL_MAX < DATABASE_POOL_MIN`
  - an empty env producing exactly one issue for each of the 11 variables, proving that no
    defaults exist
- [X] T014 Implement the Zod env schema in `src/lib/config/env.schema.ts`:
  - Map the variable names in contracts/configuration.md onto the nested `AppConfig` type
    exported from this file.
  - The schema covers data-model.md `AppConfig.nodeEnv`, `AppConfig.port`, `AppConfig.logLevel`,
    `AppConfig.corsAllowedOrigins`, `AppConfig.database.url`, `AppConfig.database.poolMin`,
    `AppConfig.database.poolMax`, `AppConfig.cache.redisUrl`, `AppConfig.queue.redisUrl`,
    `AppConfig.health.checkTimeoutMs` and `AppConfig.shutdown.gracePeriodMs`.
  - Do not call `.default()` anywhere. Enforce the `poolMax ≥ poolMin` rule with `superRefine`.
  - Make T013 pass.
- [X] T015 Implement `ConfigModule.forRoot(config: AppConfig)` (global dynamic module) and the
  `AppConfigService` with typed, read-only getters, in `src/lib/config/config.module.ts` and
  `src/lib/config/app-config.service.ts`. Nothing outside `src/lib/config` reads `process.env`.
- [X] T016 [P] Create the logger base in `src/lib/logger/redaction.ts` and
  `src/lib/logger/logger-options.ts`:
  - The redaction path list comes from contracts/logging.md "Redaction", with censor
    `[REDACTED]`.
  - The pino base options:
    - formatters print the level as a label
    - `timestamp: pino.stdTimeFunctions.isoTime`
    - `messageKey: 'message'`
    - `base: null`
    - the level is taken from `AppConfig.logLevel`
    - these produce data-model.md `LogRecord.level`, `LogRecord.time`, `LogRecord.message` and
      `LogRecord.context`
  - Export `createBootstrapLogger()` for use before Nest starts. It writes JSON to stdout at
    `info`.
- [X] T017 Implement `LoggerModule` in `src/lib/logger/logger.module.ts`, using nestjs-pino
  `forRootAsync` and `AppConfigService`. Accept an optional destination stream so tests can
  capture output. Correlation is added in US3.
- [X] T018 Create `src/app.setup.ts` exporting `configureApp(app: NestExpressApplication)`. Both
  `main.ts` and the tests use it. Initially it does `app.useLogger(app.get(Logger))` and sets
  the `v1` global prefix with the health routes excluded. Update `src/app.module.ts` to
  `AppModule.forRoot(config)`, importing `ConfigModule.forRoot(config)` and `LoggerModule`.
- [X] T019 [P] Create the Testcontainers global setup in `test/support/global-setup.ts`. It
  starts `postgres:18-alpine` and `redis:8-alpine` once, exposes their URLs through Vitest
  `provide`, and stops them in teardown. Expose the container handles (or their ids) so tests
  can simulate outages. For example, `docker pause`/`unpause` keeps the mapped ports stable,
  unlike a stop and start.
- [X] T020 [P] Create the test environment builder in `test/support/test-env.ts`. It returns a
  complete env record covering every variable in contracts/configuration.md, pointing at the
  containers: `NODE_ENV=test`, `LOG_LEVEL=debug`, `HEALTH_CHECK_TIMEOUT_MS=500`,
  `SHUTDOWN_GRACE_PERIOD_MS=5000`. It accepts per-test overrides.
- [X] T021 [P] Create the test-only fixture controller in
  `test/support/fixtures/test-fixture.controller.ts` and `test-fixture.module.ts`, with three
  routes:
  - `POST /v1/test-fixtures/echo`, with a strict DTO class (one required `name` string with a
    max length of 50, and one nested object)
  - `GET /v1/test-fixtures/throw`, which throws a plain `Error` whose message contains SQL-like
    text
  - `GET /v1/test-fixtures/slow?ms=`, which waits and then returns 200

  `AppModule` never imports this module.
- [X] T022 Create `test/support/create-test-app.ts`. It parses `test-env.ts` with the env
  schema, builds `AppModule.forRoot(config)` plus `TestFixtureModule`, applies
  `configureApp`, optionally injects a log-capture stream, calls `init()`, and returns the app,
  the HTTP server and the captured log lines. It depends on T017 to T021.

**Checkpoint**: unit tests pass. `createTestApp()` boots against the containers (smoke check
with any route).

---

## Phase 3: User Story 1 - Service starts only with complete, valid configuration (Priority: P1) 🎯 MVP

**Goal**: the process validates its whole environment before doing anything. It exits 1 with
one aggregated, value-free report, or it starts and logs `Application started`.

**Independent Test**: start `dist/src/main.js` with a complete env and see it start. Start it
with missing variables, then with a malformed one, and see exit 1 with every offending variable
named and no values printed (quickstart US1).

### Tests for User Story 1 ⚠️

- [X] T023 [P] [US1] Write the unit tests for `loadConfig` in
  `src/lib/config/load-config.spec.ts`:
  - It returns a typed `AppConfig` for a valid env.
  - It throws `ConfigValidationError` listing every failing variable as
    `{ variable, expected }`.
  - The serialized error never contains the supplied values. Use a sentinel such as
    `PORT=sentinel-abc` and `DATABASE_URL=not-a-url-SECRET`.
- [X] T024 [P] [US1] Write the integration tests in
  `test/integration/startup-config.e2e-spec.ts`, spawning `node dist/src/main.js` with
  `child_process`:
  - (a) A complete `test-env.ts` produces an `Application started` JSON record with `port` and
    `nodeEnv`, then SIGTERM gives exit 0.
  - (b) Without `DATABASE_URL` and `PORT`: exit 1, and a single `fatal` record whose `errors`
    name both variables.
  - (c) With `PORT=abc`: exit 1, and `abc` does not appear anywhere in stdout or stderr.
  - (d) With `CORS_ALLOWED_ORIGINS` unset: exit 1, proving no fallback is used (spec US1
    scenario 4).

### Implementation for User Story 1

- [X] T025 [US1] Implement `loadConfig(env)` and `ConfigValidationError` in
  `src/lib/config/load-config.ts`:
  - Use `safeParse`.
  - Map each Zod issue's path to its env variable name, and its constraint to a readable
    `expected` string such as "integer between 1 and 65535".
  - Collect every issue.
  - Never copy `received` or input values.
  - Make T023 pass.
- [X] T026 [US1] Implement the bootstrap in `src/main.ts`, following plan.md Implementation
  Notes §2:
  1. Call `loadConfig(process.env)`. On `ConfigValidationError`, `createBootstrapLogger()`
     logs at `fatal` with `context: 'Bootstrap'`, message
     `Invalid environment configuration` and `errors`, then the process exits 1.
  2. Call `NestFactory.create(AppModule.forRoot(config), { bufferLogs: true })`.
  3. Call `configureApp(app)`, then `listen(config.port)`.
  4. Log `Application started` with `port` and `nodeEnv` (contracts/logging.md lifecycle
     records).

  Make T024 pass.
- [X] T027 [P] [US1] Create `.env.example` listing every variable in contracts/configuration.md,
  in the same order. Each gets a one-line comment and the example value from that contract.
  None is a real secret.

**Checkpoint**: US1 tests are green. The service boots locally with `.env` and refuses a broken
env.

---

## Phase 4: User Story 2 - Operators can see whether the service and its dependencies are healthy (Priority: P1)

**Goal**: `/health/live` reports the process. `/health/ready` probes Postgres, the cache and
the queue in parallel within a bounded timeout and reports each one's status. Shutdown drains
gracefully, with readiness returning 503 during the drain.

**Independent Test**: with everything up, both checks are healthy. Pause Postgres: readiness
returns 503 with `database: down`, and the others stay up, in under 1 s. Liveness stays 200.
Unpause and readiness recovers without a restart (quickstart US2).

### Tests for User Story 2 ⚠️

- [X] T028 [P] [US2] Write the unit tests for `HealthService` in
  `src/app/health/services/health.service.spec.ts`, using mocked `Pingable`s:
  - All up gives `ok`.
  - One rejecting gives that dependency `down`, the others `up`, and overall `error`.
  - A ping that hangs gives `down` with `responseTimeMs` no greater than the timeout plus
    50 ms.
  - Shutting down gives `error` with no `checks`, and no ping is called.
  - Result objects contain only data-model.md `DependencyCheckResult.status` and
    `DependencyCheckResult.responseTimeMs`.
- [X] T029 [P] [US2] Write the integration tests in `test/integration/health.e2e-spec.ts`:
  - `GET /health/live` returns 200 `{status:"ok"}`.
  - `GET /health/ready` returns 200 with all three dependencies `up`.
  - With the Postgres container paused, readiness returns 503 with `database: down` and
    `cache`/`queue` `up` in under 1000 ms, while liveness stays 200. After unpausing,
    readiness returns 200 without restarting the app.
  - Pausing Redis behaves the same way.
  - Dependency down at boot (spec edge case): with Redis paused, `createTestApp()` still
    boots, liveness returns 200, and readiness returns 503 with `cache` and `queue` `down`.
    After unpausing, readiness returns 200 without restarting the app.
  - Bodies validate against `LivenessResponse` and `ReadinessResponse` in
    contracts/openapi.yaml.
  - Serialized bodies contain no `postgres://`, `redis://`, container host or error text.
- [X] T030 [P] [US2] Write the integration test in `test/integration/shutdown.e2e-spec.ts`:
  1. Extend the fixture from T021 with `GET /v1/test-fixtures/slow-db?ms=`, which runs
     `select pg_sleep(ms / 1000.0)` through `DatabaseService`. Keep it test-only.
  2. `createTestApp()` listens on port 0 and starts `GET /v1/test-fixtures/slow-db?ms=1500`.
  3. Call `app.close()`, the same path the SIGTERM handler takes.
  4. While the drain is in progress, call `app.get(HealthService)` directly. It MUST return
     `status: error` with no `checks`. Calling the service avoids depending on the listener
     still accepting connections.
  5. The slow request MUST complete with 200. This proves the database pool was not destroyed
     before the drain.
  6. `app.close()` resolves before `SHUTDOWN_GRACE_PERIOD_MS`.
  7. The log order is `Shutdown signal received`, then `Application stopped`, as in
     contracts/logging.md.

### Implementation for User Story 2

- [X] T031 [P] [US2] Create the `Pingable` interface (`ping(): Promise<void>`) and a
  `PINGABLES` DI token, a map keyed by `DependencyName`, in
  `src/lib/health/pingable.interface.ts`.
- [X] T032 [P] [US2] Implement the database layer in `src/lib/database/knex-options.ts`,
  `src/lib/database/database.service.ts` and `src/lib/database/database.module.ts`:
  - `buildKnexOptions(config)` uses the `pg` client with its pool from data-model.md
    `AppConfig.database.url`, `AppConfig.database.poolMin` and `AppConfig.database.poolMax`.
  - `DatabaseService` implements `Pingable`, where `ping` runs `select 1` through Knex.
  - It exposes `transaction<T>(fn: (trx) => Promise<T>)` and calls `knex.destroy()` in
    `onApplicationShutdown`, **not** `onModuleDestroy`. NestJS runs `onModuleDestroy` before
    the HTTP server drains, which would cut off in-flight requests (research R11).
  - It must not throw at boot when Postgres is down (plan Implementation Notes §5).
- [X] T033 [P] [US2] Implement `CacheConnectionService` and `CacheModule` in
  `src/lib/cache/cache-connection.service.ts` and `src/lib/cache/cache.module.ts`:
  - ioredis connects to data-model.md `AppConfig.cache.redisUrl` with `lazyConnect`.
  - It reconnects through a bounded `retryStrategy` whose delays come from `src/pkg/time`.
  - It implements `Pingable` (`PING`) and calls `quit()` in `onApplicationShutdown`, after
    the HTTP drain (research R11).
  - A connection failure is logged at `warn` and never crashes the process.
- [X] T034 [P] [US2] Implement `QueueConnectionService` and `QueueModule` in
  `src/lib/queue/queue-connection.service.ts` and `src/lib/queue/queue.module.ts`:
  - ioredis connects to data-model.md `AppConfig.queue.redisUrl` with
    `maxRetriesPerRequest: null` and `enableReadyCheck: false` (research R8).
  - It uses the same reconnect, logging and quit behaviour as T033, and implements `Pingable`.
  - It exports the connection for future BullMQ queues and creates no queues.
- [X] T035 [P] [US2] Create the health DTOs with `@nestjs/swagger` `@ApiProperty` in
  `src/app/health/dto/liveness-response.dto.ts`, `readiness-response.dto.ts` and
  `dependency-check-result.dto.ts`. They implement data-model.md `LivenessResponse.status`,
  `ReadinessResponse.status`, `ReadinessResponse.checks` (omitted while shutting down),
  `DependencyCheckResult.status` and `DependencyCheckResult.responseTimeMs` (an integer capped
  at the timeout).
- [X] T036 [US2] Implement `LifecycleService` in `src/lib/lifecycle/lifecycle.service.ts`,
  following the hook order in research R11:
  - `onModuleDestroy`, the first hook NestJS runs, sets the one-way `isShuttingDown` flag and
    logs `Shutdown signal received`. Readiness reports `error` from that point on.
  - `beforeApplicationShutdown(signal)` drains the HTTP server itself: `server.close()` plus
    `closeIdleConnections()`, awaited and raced against data-model.md
    `AppConfig.shutdown.gracePeriodMs`. Database and Redis connections are still open
    during this step.
  - When the grace period expires it calls `closeAllConnections()` and logs a `warn`.
  - NestJS's own HTTP close then runs on an already-closed server. Confirm that
    `ExpressAdapter.close()` resolves rather than throwing `ERR_SERVER_NOT_RUNNING`. If it
    throws, catch that one error code.
  - `onApplicationShutdown` logs `Application stopped`. Its order relative to the
    infrastructure services' connection release in the same hook doesn't matter, because the
    drain has already finished.
  - Unit test `src/lib/lifecycle/lifecycle.service.spec.ts`, written first, with a mocked HTTP
    server:
    - the flag is set before `server.close()` is called;
    - `closeAllConnections()` runs only after the grace period expires;
    - a server that closes in time never triggers `closeAllConnections()`.
- [X] T037 [US2] Implement `HealthService` in `src/app/health/services/health.service.ts`:
  - It injects `PINGABLES`, `LifecycleService` and `AppConfigService`.
  - It runs every ping through `Promise.allSettled` plus `withTimeout`, using data-model.md
    `AppConfig.health.checkTimeoutMs`.
  - It measures `responseTimeMs` with `performance.now()`.
  - It returns DTO instances and never error messages.
  - Make T028 pass.
- [X] T038 [US2] Implement `HealthController` and `HealthModule` in
  `src/app/health/controllers/health.controller.ts` and `src/app/health/health.module.ts`:
  - `GET health/live` and `GET health/ready`, using the route constants from T010.
  - The ready endpoint sets `HttpStatus.SERVICE_UNAVAILABLE` when the status is `error`. The
    body is still `ReadinessResponseDto`, not the error envelope.
  - The module provides `PINGABLES` from the Database, Cache and Queue services.
- [X] T039 [US2] Register the new modules:
  - Add `DatabaseModule`, `CacheModule`, `QueueModule` and `HealthModule`, plus
    `LifecycleService`, in `src/app.module.ts`.
  - Call `app.enableShutdownHooks()` in `src/app.setup.ts`.
  - Make T029 and T030 pass.

**Checkpoint**: US1 and US2 tests are green. Quickstart US2 behaves as described against
docker-compose.

---

## Phase 5: User Story 3 - Every request is traceable through structured logs (Priority: P1)

**Goal**: every request has a validated or generated correlation id that appears in every log
record and the `X-Request-Id` response header. There is one completion record per request, and
sensitive fields are redacted. Unhandled process errors are logged at `fatal`.

**Independent Test**: send a request with `X-Request-Id: test-123`, one with no header, and one
with an oversized header. The header is echoed or replaced, and every captured log line is
valid JSON carrying the matching `correlationId` (quickstart US3).

### Tests for User Story 3 ⚠️

- [X] T040 [P] [US3] Write the unit tests for `resolveCorrelationId` in
  `src/lib/logger/correlation-id.spec.ts`:
  - A valid id is returned unchanged.
  - These are each replaced by a fresh UUID v4: 129 characters, a newline or space, a `{`
    character, an empty string, `undefined`, an array header.
- [X] T041 [P] [US3] Write the integration tests in
  `test/integration/correlation-logging.e2e-spec.ts`, using `createTestApp()` with log capture:
  - A valid header is echoed in `X-Request-Id`. Without a header, a UUID is returned. An
    oversized header is replaced.
  - Every captured line is `JSON.parse`-able and has `level`, `time` (ISO UTC), `message` and
    `context`.
  - Every request-scoped line carries the response's `correlationId`.
  - There is exactly one `request completed` record per request, with `req.method`,
    `req.path`, `res.statusCode` and `responseTimeMs`.
  - A request to `/v1/nope?token=secret-qs&email=a@b.c` logs `req.path` as `/v1/nope`.
    Neither `secret-qs` nor `a@b.c` appears in any line.
  - `/health/live` completion is logged at `debug`.
  - An `Authorization: Bearer secret-token` header appears only as `[REDACTED]`.
  - No line contains an emoji (Unicode `\p{Extended_Pictographic}` regex).

### Implementation for User Story 3

- [X] T042 [US3] Implement `resolveCorrelationId(headerValue: unknown): string` in
  `src/lib/logger/correlation-id.ts`, following data-model.md §5 (accepted pattern
  `^[A-Za-z0-9._-]{1,128}$`, otherwise `crypto.randomUUID()`). Make T040 pass.
- [X] T043 [US3] Extend the pino-http options in `src/lib/logger/logger.module.ts`:
  - `genReqId` calls `resolveCorrelationId`, then sets the `X-Request-Id` response header.
  - `customProps` adds `correlationId`.
  - `customLogLevel` returns `debug` for health routes, `warn` for 4xx and `error` for 5xx.
  - The success message is `request completed`.
  - Serializers reduce `req` to `{method, path}` and `res` to `{statusCode}`. `path` is the
    URL with its query string removed. This implements data-model.md `LogRecord.req` and
    `LogRecord.res`. Query strings are never logged, because they can carry tokens or personal
    data (Constitution IV).
  - The response-time key is `responseTimeMs`, an integer, as in data-model.md
    `LogRecord.responseTimeMs`.
  - `context: 'HTTP'`, and the redaction list from T016 applies.

  The result is that data-model.md `LogRecord.correlationId` is present on every request-scoped
  record. Make T041 pass.
- [X] T044 [US3] Implement `registerProcessHandlers(logger, exit = process.exit)` in
  `src/lib/lifecycle/process-handlers.ts` and call it from `src/main.ts` right after
  `configureApp`. Write the unit tests in `src/lib/lifecycle/process-handlers.spec.ts` first.
  Use a mocked logger and an injected `exit` stub, and emit the events on a fake `EventEmitter`
  rather than the real `process`. The tests check that each event logs `fatal` with `err`, and
  that only `uncaughtException` calls `exit(1)`.
  - `unhandledRejection` logs `fatal` `Unhandled rejection` with `err`.
  - `uncaughtException` logs `fatal` `Uncaught exception` with `err`, then exits 1.

  Messages follow contracts/logging.md lifecycle records.

**Checkpoint**: US1 to US3 tests are green.

---

## Phase 6: User Story 4 - API clients receive consistent, localizable error responses (Priority: P2)

**Goal**: every error uses `{ statusCode, code, message, correlationId, details? }` with a code
from the central catalogue. 5xx responses are generic and leak nothing. Baseline HTTP hardening
is applied (helmet, CORS allowlist, body limit, strict validation).

**Independent Test**: an unknown route, a DTO violation, malformed JSON, an oversized body and
a thrown error each return the envelope with their documented codes and no internals
(quickstart US4).

### Tests for User Story 4 ⚠️

- [X] T045 [P] [US4] Write the unit tests for the filter in
  `src/lib/errors/all-exceptions.filter.spec.ts`, using a mocked `ArgumentsHost` and logger.
  Mappings:
  - `AppException` keeps its code and status.
  - A validation `BadRequestException` from the factory becomes `VALIDATION_FAILED` with
    `details`.
  - `NotFoundException` becomes `ROUTE_NOT_FOUND`.
  - An error with `type: 'entity.too.large'` becomes 413 `PAYLOAD_TOO_LARGE`.
  - An error with `type: 'entity.parse.failed'` becomes 400 `MALFORMED_REQUEST_BODY`.
  - A plain `Error` becomes 500 `INTERNAL_ERROR` with a generic message.

  Logging:
  - 5xx logs at `error` with `err.stack`, `err.code`, `req.method`, `req.path` and `userId`
    (when `req.user.id` exists).
  - 4xx logs at `warn` without a stack.
- [X] T046 [P] [US4] Write the integration tests in `test/integration/errors.e2e-spec.ts`,
  using the fixture routes from T021:
  - `GET /v1/nope` returns 404 `ROUTE_NOT_FOUND`.
  - An echo with an unknown field returns 400 `VALIDATION_FAILED` with
    `details[].field = "unknownField"`.
  - An echo with a nested invalid field gives a dot-path `field`.
  - Malformed JSON returns 400 `MALFORMED_REQUEST_BODY`.
  - A body over 100 kb returns 413 `PAYLOAD_TOO_LARGE`.
  - `/v1/test-fixtures/throw` returns 500 `INTERNAL_ERROR`, and the body has no `stack`, no SQL
    text and no error message.
  - Every body validates against `ErrorResponse` in contracts/openapi.yaml, and
    `correlationId` equals the `X-Request-Id` header.
  - Helmet headers are present (for example `x-content-type-options: nosniff`).
  - A request from an allowed origin gets `access-control-allow-origin`. A disallowed origin
    does not.

### Implementation for User Story 4

- [X] T047 [P] [US4] Create the `ErrorCode` string enum in `src/lib/errors/error-code.enum.ts`,
  using the initial catalogue in data-model.md §4 (`ErrorResponseDto.code`). Add a header
  comment saying it is append-only.
- [X] T048 [P] [US4] Create the error DTOs with `@ApiProperty` in
  `src/lib/errors/dto/error-response.dto.ts` and `src/lib/errors/dto/error-detail.dto.ts`.
  They implement data-model.md `ErrorResponseDto.statusCode`, `ErrorResponseDto.code`,
  `ErrorResponseDto.message`, `ErrorResponseDto.correlationId`, `ErrorResponseDto.details`,
  `ErrorDetailDto.field`, `ErrorDetailDto.constraint` and `ErrorDetailDto.message`.
- [X] T049 [US4] Implement `AppException extends HttpException` in
  `src/lib/errors/app.exception.ts`. Its constructor is
  `(code: ErrorCode, status: HttpStatus, message: string, details?: ErrorDetailDto[])`.
- [X] T050 [US4] Implement `validationExceptionFactory` in
  `src/lib/errors/validation-exception.factory.ts`. It flattens nested class-validator
  `ValidationError[]` into `ErrorDetailDto[]` with dot-notation `field`, then returns an
  `AppException(VALIDATION_FAILED, HttpStatus.BAD_REQUEST, ...)`.
- [X] T051 [US4] Implement the global `AllExceptionsFilter` in
  `src/lib/errors/all-exceptions.filter.ts`:
  - It follows the mapping table in research R9.
  - `correlationId` comes from `req.id`.
  - 5xx messages are always generic.
  - It logs through `PinoLogger` as specified in T045. Error records implement data-model.md
    `LogRecord.err` (`{ type, message, stack, code }`) and `LogRecord.userId`, which is present
    only when `req.user.id` exists. `req` reuses the `{method, path}` shape of
    `LogRecord.req`.
  - Make T045 pass.
- [X] T052 [US4] Extend `configureApp` in `src/app.setup.ts`:
  - `helmet()`.
  - `enableCors({ origin: config.corsAllowedOrigins })`, using data-model.md
    `AppConfig.corsAllowedOrigins`.
  - A JSON body limit of `JSON_BODY_LIMIT` through `app.useBodyParser('json', { limit })`.
  - A global `ValidationPipe({ whitelist: true, forbidNonWhitelisted: true, transform: true,
    exceptionFactory: validationExceptionFactory })`.
  - The global `AllExceptionsFilter`.

  Run T046. If the body-parser cases bypass the filter, apply the fallback in research R9:
  `bodyParser: false`, an explicit `json()`, and a final Express error middleware that reuses
  the filter's envelope builder.

**Checkpoint**: US1 to US4 tests are green.

---

## Phase 7: User Story 5 - Every change is automatically verified before it can be merged (Priority: P2)

**Goal**: migration tooling with a tested baseline, and a GitHub Actions pipeline that gates
lint, format, typecheck, unit tests, integration tests, migrations and build.

**Independent Test**: the pipeline fails on a deliberately broken test and names the failing
step. A clean change passes every stage (quickstart "Automated checks").

### Tests for User Story 5 ⚠️

- [X] T053 [P] [US5] Write the migration integration test in
  `test/migrations/migrations.e2e-spec.ts`. Against the Testcontainers Postgres, using
  `buildKnexOptions` and the compiled `dist/migrations`, run `migrate.latest()`, then
  `migrate.rollback(undefined, true)`, then `migrate.latest()`. Assert the `knex_migrations`
  row count after each step (1 → 0 → 1).

### Implementation for User Story 5

- [X] T054 [US5] Create the baseline migration `migrations/20261220000000_baseline.ts`, with
  `up` and `down` as documented no-ops (research R7).
- [X] T055 [US5] Implement the migration CLI in `src/lib/database/cli/migrate.ts`:
  - Commands: `latest`, `rollback [--all]`, `status` and `make <name>`.
  - It validates the env with `loadConfig`, reporting failures exactly like `main.ts`.
  - It builds Knex from `buildKnexOptions` and resolves `dist/migrations` at runtime.
  - `make` writes a `.ts` stub into the source `migrations/` directory.
  - It logs results through `createBootstrapLogger()`, exits 0 on success and 1 on failure, and
    always destroys the Knex pool.
  - Make T053 pass, and run `npm run migrate:latest` against docker-compose.
- [X] T056 [US5] Create the CI workflow in `.github/workflows/ci.yml` (research R12). It runs on
  `push` and `pull_request`, with `concurrency` set to cancel in-progress runs. It uses
  `actions/setup-node` with Node from `.nvmrc` and the npm cache.
  - Job `quality`: `npm ci`, `npm audit --omit=dev --audit-level=high`, `lint`,
    `format:check`, `typecheck`, `test -- --coverage`, `build`. The audit step enforces
    Constitution IV ("no known high or critical vulnerabilities") and fails the job on any
    high or critical advisory in runtime dependencies.
  - Job `integration` (`needs: quality`):
    - It has a `postgres:18-alpine` service.
    - It sets env for every variable in contracts/configuration.md.
    - Steps: `npm ci`, `build`, `test:integration` (Testcontainers on the runner's Docker),
      then the CLI against the service: `migrate.js latest`, `migrate.js rollback --all`,
      `migrate.js latest`.

**Checkpoint**: all automated gates pass locally. The workflow file is ready to run on the first
push.

---

## Phase 8: User Story 6 - Developers can run the service locally in minutes (Priority: P3)

**Goal**: a newcomer goes from a fresh clone to a running service with passing tests using only
the README.

**Independent Test**: follow `README.md` on a clean checkout and reach a running service with
green tests in under 15 minutes (quickstart Setup, SC-007).

- [X] T057 [US6] Write `README.md` covering:
  - purpose
  - prerequisites (Node 24 through `.nvmrc`, Docker)
  - setup (`npm ci`, `cp .env.example .env`, `docker compose up -d`, `npm run build`,
    `npm run migrate:latest`, `npm run start:dev`)
  - configuration (linking contracts/configuration.md)
  - health endpoints
  - logs (JSON; optionally `| npx pino-pretty` locally)
  - tests (unit and integration, plus the Docker requirement)
  - migrations (all `migrate:*` scripts)
  - CI, plus the branch-protection rule that requires the `quality` and `integration` checks
    (quickstart "Merge blocking")
  - project structure (pointing to the constitution)
- [X] T058 [US6] Fill in the "Commands" section of `CLAUDE.md` with the real npm scripts from
  `package.json`, as Constitution Governance and plan.md Implementation Notes §7 require.

**Checkpoint**: all six user stories are complete.

---

## Phase 9: Polish & Cross-Cutting Concerns

- [X] T059 [P] Add Swagger in `src/app.setup.ts` (research R10). Build the document from the
  DTOs with `SwaggerModule` and serve it at `/docs` only when `NODE_ENV !== production`. Add
  assertions to `test/integration/errors.e2e-spec.ts`: `/docs-json` returns 200 under `test`,
  and its `ErrorResponseDto` schema matches contracts/openapi.yaml.
- [X] T060 [P] Audit `src/` for Constitution I and V violations, and fix any in place:
  - string or number literals that carry domain meaning
  - inline time arithmetic
  - `console.*`
  - `any`
  - `process.env` outside `src/lib/config`
  - inline object types in signatures
- [X] T061 Run every gate locally (`npm audit --omit=dev --audit-level=high`, `npm run lint`,
  `format:check`, `typecheck`, `test`, `test:integration`, `build`). Record the total wall time
  in `specs/001-project-foundation/quickstart.md` under "Measured timings". The local total
  MUST be under 6 minutes, which leaves room for runner overhead within the 10-minute SC-006
  budget. After the first push, record the real CI duration there as well.
- [X] T062 Run the whole of quickstart.md against docker-compose (setup, US1 to US4, graceful
  shutdown) and tick its "Done when" list. Time the Setup section from a fresh clone and record
  it under "Measured timings". It MUST be under 15 minutes (SC-007).

---

## Dependencies & Execution Order

### Phase Dependencies

- **Setup (Phase 1)**: no dependencies. T009 (the decorator-metadata proof) gates everything
  after it.
- **Foundational (Phase 2)**: depends on Setup. It blocks all user stories.
- **User stories (Phases 3 to 8)**: these are layered infrastructure, so they run mostly in
  sequence (see below).
- **Polish (Phase 9)**: depends on US1 to US6.

### User Story Dependencies

- **US1 (P1)**: depends only on Foundational. It is the MVP: the service boots safely.
- **US2 (P1)**: needs US1's `main.ts` only for its manual quickstart check. Its automated tests
  use `createTestApp()`, so it can start in parallel with US1.
- **US3 (P1)**: depends on Foundational. T044 edits `src/main.ts`, so do it after T026 (US1).
- **US4 (P2)**: can be built after Foundational, because nestjs-pino from T017 already sets a
  default `req.id`. Its correlation assertions in T046 (`correlationId` equals a client
  `X-Request-Id`) pass only once US3's `genReqId` (T043) is in place, so finish US3 first.
- **US5 (P2)**: T053 to T055 depend only on Foundational and T025 (`loadConfig`). T056 (CI)
  should land after US1 to US4, so the integration job has real suites to run.
- **US6 (P3)**: depends on US5, because the README documents the `migrate:*` scripts and CI.

### Within Each User Story

- Test tasks first; they must fail.
- Then enums and DTOs, then infrastructure services, then domain services, then controllers
  and wiring.
- `src/app.setup.ts` is extended by T018, T039, T052 and T059, and `src/main.ts` by T026 and
  T044. Those tasks are sequential, never `[P]` against each other.

### Parallel Opportunities

- Setup: T002 to T006 together, after T001.
- Foundational: T010, T011, T012, T013, T016, T019, T020 and T021 together. Then T014 → T015 →
  T017 → T018 → T022.
- US1: T023, T024 and T027 together.
- US2: T028, T029 and T030 (tests), then T031 to T035 (five independent files), then T036 →
  T037 → T038 → T039.
- US3: T040 and T041 together.
- US4: T045, T046, T047 and T048 together.
- With two developers after Foundational: Dev A takes US1 → US3 → US4. Dev B takes US2, then
  T053 to T055.

---

## Parallel Example: User Story 2

```bash
# Tests first (all fail initially):
Task: "Unit tests for HealthService in src/app/health/services/health.service.spec.ts"
Task: "Integration tests in test/integration/health.e2e-spec.ts"
Task: "Shutdown drain integration test in test/integration/shutdown.e2e-spec.ts"

# Then the independent infrastructure files:
Task: "Pingable interface in src/lib/health/pingable.interface.ts"
Task: "DatabaseService in src/lib/database/database.service.ts"
Task: "CacheConnectionService in src/lib/cache/cache-connection.service.ts"
Task: "QueueConnectionService in src/lib/queue/queue-connection.service.ts"
Task: "Health DTOs in src/app/health/dto/"
```

---

## Implementation Strategy

### MVP First (User Story 1 Only)

1. Phase 1 Setup, including the T009 de-risk gate.
2. Phase 2 Foundational.
3. Phase 3 US1. **Stop and validate**: the service refuses a bad env and boots with a good one.

### Incremental Delivery

1. Setup plus Foundational gives a building skeleton and the test harness.
2. US1 gives a safe boot (MVP).
3. US2 adds health and graceful shutdown, so the service is deployable behind an orchestrator.
4. US3 adds correlated logs, so the service can be operated.
5. US4 adds the error contract, so later features have a stable API surface.
6. US5 adds migrations and CI, so changes are guarded.
7. US6 adds the README, which makes onboarding self-service.
8. Polish adds Swagger, an audit and full quickstart validation.

---

## Notes

- `[P]` means a different file with no dependency on an incomplete task.
- Commit after each task or logical group, once a git repository exists.
- Do not weaken a failing test to make it pass. Fix the implementation or raise a spec change.
- Test fixtures (`test/support/fixtures/`) MUST never be imported from `src/`.
