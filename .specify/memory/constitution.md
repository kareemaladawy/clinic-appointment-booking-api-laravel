<!--
Sync Impact Report
==================
Version change: (unratified template) → 1.0.0
Bump rationale: initial ratification; all placeholders replaced with concrete governance.

Modified principles (template slot → new title):
  - [PRINCIPLE_1_NAME] → I. Code Quality & Consistency
  - [PRINCIPLE_2_NAME] → II. Testing Discipline (NON-NEGOTIABLE)
  - [PRINCIPLE_3_NAME] → III. Scalability & Performance
  - [PRINCIPLE_4_NAME] → IV. Security by Default (NON-NEGOTIABLE)
  - [PRINCIPLE_5_NAME] → V. Maintainability & Observability

Added sections:
  - Technology Stack & Architecture Constraints (was [SECTION_2_NAME])
  - Development Workflow & Quality Gates (was [SECTION_3_NAME])
  - Governance (filled)

Removed sections: none

Source material: ./guidelines.txt (every item mapped to a principle or section).

Dependent artifacts:
  - .specify/templates/plan-template.md: reads the constitution at runtime ("Constitution Check"); not modified
  - .specify/templates/spec-template.md: not modified
  - .specify/templates/tasks-template.md: not modified; tests are MANDATORY under Principle II
  - CLAUDE.md (runtime guidance file): created alongside this ratification

Deferred TODOs: none
-->

# Clinic Appointment Booking API Constitution

## Core Principles

### I. Code Quality & Consistency

- No magic values. String literals, status values, roles, error codes, HTTP status codes, cache
  keys, queue names and durations MUST come from shared constants or TypeScript enums. Inline
  string or numeric literals that carry domain meaning are forbidden.
- HTTP status codes MUST be defined once (a shared constant or enum) and reused by every
  controller and exception.
- Time arithmetic MUST go through shared time utilities (for example `minutes(15)`,
  `addDays(date, n)`). Expressions such as `15 * 60 * 1000` are forbidden.
- Logic that is reusable MUST live in a named utility in `lib/` or `pkg/`. Do not duplicate it
  as inline functions.
- Every request and response MUST have a strict DTO class validated at the boundary
  (`class-validator`/`class-transformer` with whitelist and forbid-non-whitelisted). Inline,
  anonymous object types are forbidden in controller, service and repository signatures.
- TypeScript `strict` mode MUST be on. `any` is forbidden unless justified in a code comment.
  Lint and format checks MUST pass.
- Keep it simple. Build the simplest design that meets the spec. Every added abstraction, layer
  or dependency MUST be justified in the plan's Complexity Tracking table.

Rationale: shared constants and DTOs make behavior greppable and safe to refactor, and prevent
silent drift between endpoints.

### II. Testing Discipline (NON-NEGOTIABLE)

- Unit tests: every service method with business logic MUST have unit tests. Repositories and
  collaborators are mocked through DI.
- Integration tests: every API endpoint MUST have integration tests that run against real
  Postgres and Redis instances (containers). They MUST cover the success path, validation
  errors, authorization failures and the documented error codes.
- Migration tests: every migration MUST be tested by running `up` on an empty database, then
  `down`, then `up` again in CI.
- Concurrency-sensitive behavior (double booking, idempotency, rate limits, cache stampede)
  MUST have tests that exercise it.
- A change without its tests is incomplete and MUST NOT be merged. Bug fixes MUST include a
  regression test.

Rationale: an appointment system fails at its edges (overlaps, retries, races). Only tests run
against real dependencies catch those failures.

### III. Scalability & Performance

- Hot write paths (for example creating or cancelling a booking) MUST complete under 200 ms at
  p95. Work that is long-running or not needed for the response (notifications, emails,
  reminders, exports) MUST be sent to background workers.
- Queries:
  - `SELECT *` is forbidden; select explicit columns.
  - N+1 patterns are forbidden; use joins, `whereIn` batching or loaders.
  - Pure existence checks MUST use `EXISTS` and MUST NOT fetch the record.
- Every list endpoint MUST be paginated (cursor-based, or limit/offset with an enforced maximum
  limit). It MUST use the shared pagination helper and the shared allowlist-based
  filtering/sorting helper. Unknown filter or sort fields are rejected.
- Indexes MUST be derived from the read query patterns (joins, filters, sorts). Use composite
  or partial indexes where the access pattern calls for them. Every foreign key column MUST
  be indexed.
- Caches MUST protect against cache stampede (single-flight lock or request coalescing, plus
  TTL jitter). Cache keys MUST be built by a shared key builder.
- Mutating endpoints that clients may retry (bookings, payments, cancellations) MUST support
  idempotency through an `Idempotency-Key` header. The stored result is replayed for duplicates.
- The service MUST be stateless. Shared state lives in Postgres or Redis, so instances can
  scale horizontally.

Rationale: booking traffic is bursty and retry-heavy. Predictable latency and duplicate-safety
matter more than raw throughput.

### IV. Security by Default (NON-NEGOTIABLE)

- Configuration:
  - Required environment variables MUST be validated at startup with a schema. The app MUST
    refuse to start if any are missing or invalid.
  - Code MUST NOT declare fallback defaults for environment variables.
  - Security parameters (hash cost/rounds, token lifetimes, secrets, keys) MUST come from
    configuration and MUST NOT be hard-coded or committed.
- Access control:
  - Authentication, role checks and ownership assertions MUST run in the middleware layer
    (NestJS guards/middleware). Services assume the caller is already authorized and MUST
    NOT perform access control.
  - Ownership assertion MUST be a single reusable guard, parameterized by resource.
- Login:
  - Login MUST run a password hash comparison even when the account does not exist, so
    response timing does not reveal registered emails.
  - Auth responses MUST NOT distinguish "unknown user" from "wrong password".
- Rate limiting is required on sensitive endpoints (login, registration, forgot/reset
  password, OTP) and MUST be backed by Redis so it works across instances.
- All input MUST be validated through DTOs. Queries MUST be parameterized through Knex; raw SQL
  string interpolation is forbidden.
- Errors returned to clients MUST NOT leak stack traces, SQL or internal identifiers. Logs MUST
  NOT contain secrets, password hashes, tokens or unnecessary PII. Redact fields such as email
  and phone where they are not needed.
- Use secure HTTP defaults: Helmet, an explicit CORS allowlist, request body size limits.
  Dependencies MUST be kept free of known high or critical vulnerabilities.

Rationale: clinic data is sensitive personal health information. Defaults and leaks are the most
common sources of breaches.

### V. Maintainability & Observability

- Layering is mandatory:
  - Controller: HTTP only, mapping between DTOs and service calls.
  - Service: business logic and orchestration.
  - Repository: data access only.
  - Entity: persistence shape.
  - DTO: API contract.
- A service MUST NOT import another module's repository. Cross-module needs go through that
  module's service.
- All components MUST be classes injected through NestJS DI. Module-level singletons and
  manual instantiation are forbidden.
- Multi-step writes MUST run inside one database transaction. Partial writes are forbidden.
  Repositories accept an optional transaction handle so services can compose them.
- Errors:
  - Every error MUST map to a stable error code from a central error-code enum.
  - Error responses use one envelope: `statusCode`, `code`, `message`, `correlationId`, and
    optional `details`.
  - Every 4xx response MUST include a stable `code` that clients can use for localization.
- Logging:
  - Logs MUST be structured JSON through one shared logger. Each entry has level, ISO-8601
    timestamp, message, `correlationId`, module/context and metadata.
  - `console.log` and emojis are forbidden in logs.
  - Error logs MUST include the stack trace, error code, request route/method and the acting
    user id when known.
- Every request MUST carry a correlation id (accepted from `X-Request-Id` or generated). It
  MUST be propagated to logs, error responses, outbound calls and background jobs.
- Health checks:
  - `/health/live` reports process liveness.
  - `/health/ready` MUST actively check every dependency (Postgres ping, Redis ping, queue
    connection) and report each one's status.
  - Each infrastructure client MUST expose a `ping()` method for this purpose.

Rationale: a predictable structure lets any contributor, human or agent, find and change code
safely, and structured telemetry makes production incidents diagnosable.

## Technology Stack & Architecture Constraints

- Stack: TypeScript on Node.js LTS, NestJS, PostgreSQL, Knex (query builder and migrations),
  Redis (cache, rate limiting, locks, idempotency store, queue backend, for example BullMQ).
  Any additional runtime dependency MUST be justified in the plan.
- Folder structure:
  - `src/app/<module>/` holds each feature module, with `controllers/`, `services/`,
    `repositories/`, `entities/`, `dto/` and its `*.module.ts`.
  - `src/lib/` holds application infrastructure: config, database, cache, logger, health,
    guards/middleware, errors, constants.
  - `src/pkg/` holds framework-agnostic utilities: time, pagination, filtering, crypto
    helpers.
  - `migrations/` holds Knex migrations.
  - `test/` holds integration and migration tests. Unit tests sit next to their source as
    `*.spec.ts`.
- Database schema rules:
  - Status-like columns MUST use Postgres enums or lookup tables, never free-form strings.
  - Columns MUST NOT declare defaults, so missing values fail loudly. The only exception is
    audit timestamps (`created_at`, `updated_at`).
  - String columns MUST have realistic length limits (for example email 254, phone 20, names
    100) instead of a blanket 255.
  - Naming convention: `idx_<table>_<column>[_<column>]`, `uq_<table>_<column>`,
    `fk_<table>_<column>`, `chk_<table>_<rule>`.
  - Time values MUST be stored as `timestamptz` in UTC.
  - Integrity rules MUST be enforced in the database as well as in code: FKs, unique
    constraints, and exclusion constraints for slot overlap.
- API: versioned routes (`/v1/...`). The OpenAPI document is generated from DTOs and kept
  accurate.

## Development Workflow & Quality Gates

- Spec-driven flow: `/speckit-specify` → `/speckit-clarify` (when ambiguous) → `/speckit-plan`
  → `/speckit-tasks` → `/speckit-implement`. Every plan MUST pass the Constitution Check before
  design and again after it.
- CI MUST run on every push and pull request: install, lint, typecheck, unit tests, integration
  tests (with Postgres and Redis services), migration up/down/up, and production build. A red
  pipeline blocks merging.
- Each pull request MUST state which principles it touches. Reviewers verify compliance,
  including: no literals, DTOs present, tests present, transactions used, indexes justified by
  queries, no `SELECT *`, guards used for access control.
- Migrations are forward-only in production, MUST be reversible in development and CI, and MUST
  NOT mix schema changes with large data backfills. Backfills run as background jobs.
- Secrets live only in the environment or a secret manager. `.env` files MUST be gitignored. An
  `.env.example` lists every required variable without real values.

## Governance

- This constitution overrides conflicting conventions, templates and habits. Where a guideline
  and the constitution disagree, the constitution wins until it is amended.
- Amendments are made through `/speckit-constitution`. Each amendment MUST state the change, the
  rationale, the version bump and any migration needed for existing code.
- Versioning (semantic):
  - MAJOR: a principle is removed or redefined incompatibly.
  - MINOR: a principle or section is added, or guidance is materially expanded.
  - PATCH: clarifications and wording only.
- Compliance: every plan's Constitution Check, every pull request review and
  `/speckit-analyze` runs MUST verify adherence. Violations MUST be fixed or explicitly justified
  in Complexity Tracking. Unjustified violations block merging.
- Runtime development guidance for agents lives in `CLAUDE.md` at the repository root. It MUST
  stay consistent with this constitution and be updated in the same change as any amendment.

**Version**: 1.0.0 | **Ratified**: 2026-12-20 | **Last Amended**: 2026-12-20
