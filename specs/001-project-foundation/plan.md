# Implementation Plan: Project Foundation

**Branch**: `001-project-foundation` | **Date**: 2026-12-20 | **Spec**: [spec.md](./spec.md)

**Input**: Feature specification from `specs/001-project-foundation/spec.md`

## Summary

This plan stands up the production-grade skeleton that every later feature builds on:

- a NestJS 12 (ESM, Express 5) service that validates its whole environment with a Zod schema
  and refuses to start on any gap;
- one structured pino logger with request correlation ids and redaction;
- a single error envelope driven by a stable error-code catalogue;
- liveness and readiness probes that ping Postgres (Knex), the Redis cache and the
  Redis-backed queue connection in parallel, each with a bounded timeout;
- graceful shutdown;
- Knex migration tooling with a baseline;
- unit and integration tests (Vitest and Testcontainers);
- a GitHub Actions pipeline that gates lint, typecheck, tests, migrations and build.

Technology choices and their rationale are in [research.md](./research.md).

## Technical Context

**Language/Version**: TypeScript 6.0.x on Node.js 24 LTS, ES modules (`nodenext`)

**Primary Dependencies**: NestJS 12 (`@nestjs/core`, `@nestjs/common`,
`@nestjs/platform-express`, `@nestjs/swagger`), Express 5, nestjs-pino 5 / pino 10 /
pino-http 11, Zod 4 (env only), class-validator and class-transformer (DTOs), Knex 3.3 and pg 8,
ioredis 6, bullmq 6 (connection only), helmet 9

**Storage**: PostgreSQL 18 (no business tables in this feature; migration history only),
Redis 8 (separate cache and queue connections)

**Testing**: Vitest 4 (unit and integration configs), Supertest 7, Testcontainers 12
(Postgres, Redis), `@vitest/coverage-v8`

**Target Platform**: Linux container or VM (stateless, horizontally scalable). Developed on
Windows, macOS and Linux with Docker.

**Project Type**: web service (REST API, single project)

**Performance Goals**: readiness responds in under 1 s worst case (SC-002); the hot-write
budget (under 200 ms p95) applies to later features

**Constraints**:

- no env defaults;
- no `console.*`;
- no secrets in logs or responses;
- health probes are bounded by `HEALTH_CHECK_TIMEOUT_MS` (max 900);
- in-flight requests drain within `SHUTDOWN_GRACE_PERIOD_MS`;
- CI finishes in under 10 min.

**Scale/Scope**: foundation only. About 40 source files, 1 health module, 0 business modules.

All items are resolved; there are no open NEEDS CLARIFICATION items. Two items need early
verification, with fallbacks: decorator metadata under Vitest (R2) and body-parser errors
reaching the filter (R9).

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

| Principle / rule | How this plan complies | Pre | Post |
| --- | --- | --- | --- |
| **I.** No magic values | Enums for `NodeEnv`, `LogLevel`, `HealthStatus`, `DependencyStatus`, `DependencyName`, `ErrorCode`; header names and body limit in `src/lib/constants` | ✅ | ✅ |
| **I.** Shared HTTP status codes | Nest's `HttpStatus` enum is the single definition (R9) | ✅ | ✅ |
| **I.** Time utilities | `src/pkg/time` duration helpers, used for timeouts, grace period and reconnect back-off (R13) | ✅ | ✅ |
| **I.** Strict DTOs | `LivenessResponseDto`, `ReadinessResponseDto`, `ErrorResponseDto`, `ErrorDetailDto`; global `ValidationPipe` with whitelist and forbid | ✅ | ✅ |
| **I.** Strict TS, no `any`, lint and format | `strict: true`; oxlint `no-explicit-any: error`, `no-console: error`; Prettier | ✅ | ✅ |
| **I.** Simplicity | Custom health over Terminus, no `@nestjs/config`, no dotenv, no pino-pretty, no date library | ✅ | ✅ |
| **II.** Unit tests for logic | Config schema, correlation-id resolver, time and `withTimeout` utils, exception-filter mapping, health aggregation | ✅ | ✅ |
| **II.** Integration tests per endpoint | `/health/live`, `/health/ready` (healthy and degraded through container stop), error envelope through the test fixture controller, correlation id, startup failure, shutdown drain | ✅ | ✅ |
| **II.** Migration tests | `latest → rollback(all) → latest` in the integration suite, plus the CLI path in CI | ✅ | ✅ |
| **III.** Pagination, indexes, caching, idempotency, workers | N/A: no list endpoints, tables, caches or retried mutations yet. Deferred to the first feature that needs them (spec Assumptions) | ✅ N/A | ✅ N/A |
| **III.** Stateless | No in-process state besides the shutdown flag | ✅ | ✅ |
| **IV.** Env validated, fail fast, no defaults | Zod schema with no `.default()`; exit 1 with an aggregated report that omits values (R4) | ✅ | ✅ |
| **IV.** No hard-coded security parameters | None exist yet. The configuration contract mandates that future ones are env-only | ✅ | ✅ |
| **IV.** Access control in guards | N/A: no protected routes. Health is intentionally public | ✅ N/A | ✅ N/A |
| **IV.** HTTP hardening | Helmet, CORS allowlist from env, 100 kb body limit, parameterized Knex only | ✅ | ✅ |
| **IV.** No leaks | 5xx envelope is generic; health returns status and timings only; pino redaction list | ✅ | ✅ |
| **V.** Layering and DI | `health/` module has controller → service → injected `Pingable` infrastructure services; everything is a DI class | ✅ | ✅ |
| **V.** Transactions | `DatabaseService.transaction()` helper is provided for later services; no writes in this feature | ✅ | ✅ |
| **V.** Error envelope and codes | `ErrorCode` enum, `AppException`, `AllExceptionsFilter` (R9, data-model §4) | ✅ | ✅ |
| **V.** Structured logs and correlation id | pino JSON, ALS-bound request logger, `X-Request-Id` (R5, contracts/logging.md) | ✅ | ✅ |
| **V.** Health with `ping()` per client | `Pingable` interface implemented by `DatabaseService`, `CacheConnectionService`, `QueueConnectionService` (R6) | ✅ | ✅ |
| **Stack and structure** | NestJS, Postgres, Knex, Redis, BullMQ; `src/app`, `src/lib`, `src/pkg`, `migrations`, `test` | ✅ | ✅ |
| **Schema rules** | No tables; baseline migration only. Naming and enum rules apply from the next feature | ✅ N/A | ✅ N/A |
| **API versioning and OpenAPI** | Global `v1` prefix (health excluded); Swagger from DTOs at `/docs` outside production | ✅ | ✅ |
| **IV.** No known high/critical vulnerabilities | CI `quality` job runs `npm audit --omit=dev --audit-level=high` and fails on any finding (R12) | ✅ | ✅ |
| **Workflow and CI** | GitHub Actions `quality` and `integration` jobs with every required stage (R12) | ✅ | ✅ |

**Gate result**: PASS before Phase 0 and PASS after Phase 1. There are no violations. The
added runtime dependencies are justified in the Complexity Tracking table below, as the
constitution requires.

## Project Structure

### Documentation (this feature)

```text
specs/001-project-foundation/
├── plan.md              # This file
├── research.md          # Phase 0: decisions R1–R13
├── data-model.md        # Phase 1: config, health, log, error, correlation shapes
├── quickstart.md        # Phase 1: setup + validation scenarios
├── contracts/
│   ├── openapi.yaml     # health endpoints + error envelope
│   ├── configuration.md # env var contract
│   └── logging.md       # log record contract
├── checklists/
│   └── requirements.md  # spec quality checklist
└── tasks.md             # Phase 2 (/speckit-tasks, not created here)
```

### Source Code (repository root)

```text
src/
├── main.ts                              # bootstrap: env validation → Nest app → helmet, CORS,
│                                        #   body limit, ValidationPipe, filter, v1 prefix,
│                                        #   swagger (non-prod), shutdown hooks, process handlers
├── app.module.ts
├── app/
│   └── health/
│       ├── controllers/health.controller.ts
│       ├── services/health.service.ts           # parallel probes + withTimeout + shutdown flag
│       ├── services/health.service.spec.ts
│       ├── dto/liveness-response.dto.ts
│       ├── dto/readiness-response.dto.ts
│       ├── dto/dependency-check-result.dto.ts
│       └── health.module.ts
├── lib/
│   ├── config/
│   │   ├── env.schema.ts                        # Zod schema, no defaults
│   │   ├── env.schema.spec.ts
│   │   ├── load-config.ts                       # parse + aggregated error report (no values)
│   │   ├── app-config.service.ts                # typed getters (DI)
│   │   └── config.module.ts                     # @Global
│   ├── database/
│   │   ├── database.service.ts                  # Knex instance, ping(), transaction(), destroy
│   │   ├── database.module.ts
│   │   ├── knex-options.ts                      # shared by app + CLI
│   │   └── cli/migrate.ts                       # latest | rollback [--all] | status | make <name>
│   ├── cache/
│   │   ├── cache-connection.service.ts          # ioredis, ping(), quit
│   │   └── cache.module.ts
│   ├── queue/
│   │   ├── queue-connection.service.ts          # ioredis for BullMQ, ping(), quit
│   │   └── queue.module.ts
│   ├── logger/
│   │   ├── logger.module.ts                     # nestjs-pino config (formatters, redact, genReqId)
│   │   ├── redaction.ts
│   │   └── correlation-id.ts (+ .spec.ts)       # resolve/validate X-Request-Id
│   ├── errors/
│   │   ├── error-code.enum.ts
│   │   ├── app.exception.ts
│   │   ├── dto/error-response.dto.ts
│   │   ├── dto/error-detail.dto.ts
│   │   ├── validation-exception.factory.ts
│   │   └── all-exceptions.filter.ts (+ .spec.ts)
│   ├── lifecycle/
│   │   └── lifecycle.service.ts                 # shutdown flag, grace-period close
│   ├── health/
│   │   └── pingable.interface.ts                # Pingable contract + DI token
│   └── constants/
│       ├── node-env.enum.ts
│       ├── log-level.enum.ts
│       ├── health.enum.ts                       # HealthStatus, DependencyStatus, DependencyName
│       ├── http.constants.ts                    # header names, body limit, route paths
│       └── index.ts
└── pkg/
    ├── time/time.ts (+ .spec.ts)                # seconds/minutes/hours/days → ms, nowUtc
    └── async/with-timeout.ts (+ .spec.ts)

migrations/
└── 20261220000000_baseline.ts                   # intentional no-op

test/
├── support/
│   ├── global-setup.ts                          # Testcontainers Postgres + Redis
│   ├── test-env.ts                              # builds a complete env for the containers
│   ├── create-test-app.ts                       # boots AppModule + test fixture module
│   └── fixtures/test-fixture.controller.ts      # test-only: DTO echo, throw, slow routes
├── integration/
│   ├── health.e2e-spec.ts
│   ├── errors.e2e-spec.ts
│   ├── correlation-logging.e2e-spec.ts
│   ├── startup-config.e2e-spec.ts               # spawns dist/src/main.js with bad env
│   └── shutdown.e2e-spec.ts
└── migrations/
    └── migrations.e2e-spec.ts

.github/workflows/ci.yml
docker-compose.yml          # postgres:18-alpine, redis:8-alpine (local dev only)
.env.example
.nvmrc                      # 24
package.json                # "type": "module"
tsconfig.json  tsconfig.build.json  nest-cli.json
vitest.config.ts  vitest.config.e2e.ts
.oxlintrc.json  .prettierrc  .gitignore
README.md
```

**Structure Decision**: a single web-service project that uses the constitution's layout:

- `src/app` holds feature modules. Only `health` exists here.
- `src/lib` holds app infrastructure.
- `src/pkg` holds framework-agnostic utilities.
- `migrations` and `test` sit at the root.

`tsconfig.build.json` compiles `src` and `migrations` into `dist/src` and `dist/migrations`,
so the runtime entry point is `dist/src/main.js` and the migration CLI loads
`dist/migrations/*.js`. Test fixtures live only under `test/` and are never imported by
`AppModule`.

## Implementation Notes (for /speckit-tasks)

1. **De-risk first**: scaffold, then prove that a DI-injected provider resolves under Vitest
   (R2), before building anything else.
2. **Bootstrap order** in `main.ts`:
   1. `loadConfig(process.env)`. On failure, write a fatal record and exit 1.
   2. `NestFactory.create(AppModule, { bufferLogs: true })`.
   3. `app.useLogger(PinoLogger)`.
   4. Helmet, CORS, body limit, global pipe and filter, prefix.
   5. Swagger (non-prod).
   6. `enableShutdownHooks()`.
   7. `listen`.
3. **Probes**: each infrastructure service implements `Pingable`. `HealthService` receives
   them as a map keyed by `DependencyName`, so adding a dependency is one provider entry.
4. **Redis clients** use `lazyConnect` and a bounded `retryStrategy` built from time utils. A
   Redis outage at boot MUST NOT crash the process.
5. **The Knex pool** must not throw at boot if Postgres is down. Readiness reports it, and the
   pool recovers on its own.
6. **Package scripts** to provide: `build`, `start`, `start:dev`, `start:prod`, `lint`,
   `format`, `format:check`, `typecheck`, `test`, `test:cov`, `test:integration`,
   `migrate:latest`, `migrate:rollback`, `migrate:status`, `migrate:make`.
7. After implementation, update the `CLAUDE.md` "Commands" section (Constitution Governance).

## Complexity Tracking

There are no constitution violations. Each added runtime dependency is justified here, as the
constitution's stack rule requires:

| Dependency | Why needed | Simpler alternative rejected because |
| --- | --- | --- |
| `zod` (in addition to class-validator) | Env validation must run before Nest DI and inside the plain migration CLI, and must aggregate all errors | class-validator env validation needs decorator metadata and doesn't work cleanly outside Nest (R4) |
| `nestjs-pino`, `pino`, `pino-http` | Structured JSON, redaction, request correlation through ALS, one record per request | Nest's built-in JSON logger has no redaction or request correlation (R5) |
| `@nestjs/swagger` | The constitution requires the OpenAPI document to be generated from DTOs | A hand-written spec drifts from the code |
| `helmet` | Baseline security headers (FR-022) | Hand-setting headers is error-prone |
| `bullmq` | The queue connection settings must match BullMQ's requirements. Readiness probes it now, and workers use it later | Deferring it would leave the readiness contract without a real queue target |
