# Implementation Plan: Clinic Booking API

**Branch**: `002-clinic-booking-api` | **Date**: 2026-12-20 | **Spec**: [spec.md](./spec.md)

**Input**: Feature specification from `specs/002-clinic-booking-api/spec.md` (clarified
2026-12-20: patients can't hold overlapping bookings, and lists use cursor pagination)

## Summary

This plan adds the clinic's business capability on top of the 001 foundation:

- **Accounts and sessions**:
  - patient registration and login with argon2id;
  - HS256 access JWTs;
  - hashed, rotating refresh tokens;
  - Redis-backed rate limits.
- **Access control**: global auth and deny-by-default role guards, plus one reusable
  ownership guard.
- **Admin**: management of specialties and doctors.
- **Doctor slots**: overlap is prevented by a Postgres exclusion constraint.
- **Browsing**: free-slot browsing with signed cursor pagination.
- **Booking, cancel and reschedule**: each runs in a single `READ COMMITTED` transaction with
  explicit row locks.
  - A partial unique index guarantees one active appointment per slot.
  - A per-patient row lock makes the "no overlapping appointments" rule race-free.
  - All three honor `Idempotency-Key` through Redis.
- **Schema**: five ordered, reversible Knex migrations. They include a separate read-path
  index migration, so query plans can be captured before and after, and a three-step
  zero-downtime slug change.
- **Scripts**: seed, volume generator, concurrency demo and benchmark.
- **Documentation**: everything the reference brief lists.

Decisions are in [research.md](./research.md) (B1–B15). The schema is in
[data-model.md](./data-model.md). Contracts are in [contracts/](./contracts/).

## Technical Context

**Language/Version**: TypeScript 6.0.x on Node.js 24 LTS, ES modules. Unchanged from 001.

**Primary Dependencies**: the stack from 001 (NestJS 12, Express 5, Knex 3.3 with pg 8, ioredis
6, nestjs-pino, Zod 4, class-validator and class-transformer, `@nestjs/swagger`, helmet). New in
this feature:

- **`argon2`**: password hashing (B5);
- **`jose`**: JWT signing and verification (B6).

There are no other new runtime dependencies. Rate limiting, idempotency, cursor codec,
slugify and time helpers are written in-house (B7–B9, B14).

**Storage**: PostgreSQL 18 with the `btree_gist` extension. The tables are `users`,
`refresh_tokens`, `specialties`, `doctors`, `slots` and `appointments`. Redis 8 (the cache
connection) holds idempotency records and rate-limit counters.

**Testing**: Vitest 4 for unit tests, plus Vitest, Supertest and Testcontainers for
integration tests (from 001). New support:

- a DB-reset helper that runs `TRUNCATE … CASCADE` on the business tables and `FLUSHDB` on
  Redis;
- token and fixture factories;
- a frozen `Clock` provider.

**Target Platform**: a stateless Linux container behind a load balancer, scaling
horizontally. All shared state is in Postgres and Redis.

**Project Type**: web service (REST API, single project)

**Performance Goals**: at the reference volume (200 doctors, 500k slots, 200k appointments):

- book, cancel and reschedule under 200 ms at p95 (SC-006, Constitution III);
- free-slot and my-appointment lists under 300 ms at p95 (SC-005);
- the free-slots query at least 10× faster after the index migration (SC-007).

**Constraints**:

- **Double booking**: none, even under a burst of 20 concurrent requests (SC-001).
- **Reschedule**: atomic (SC-002).
- **Patient overlap**: never two overlapping active appointments for one patient (SC-002a).
- **Configuration**: no env defaults. Security parameters come only from config.
- **Responses**: non-owners get 404, never data.
- **Schema**: third normal form (FR-036), and every change goes through a migration
  (FR-037).

**Scale/Scope**: 5 feature modules (auth, users, doctors and specialties, slots,
appointments), 19 endpoints in the OpenAPI contract, 5 migrations, 4 scripts, 1
backfill job and 7 documentation files.

All items are resolved; there are no open NEEDS CLARIFICATION items. Three items need early
verification, each with a fallback (research "Resolved unknowns").

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

| Principle / rule | How this plan complies | Pre | Post |
| --- | --- | --- | --- |
| **I.** No magic values | Enums `UserRole`, `AppointmentStatus`, `RateLimitPolicy`, `OwnedResource`. Error codes appended to `ErrorCode`. Constraint names in `db-constraints.ts`. Limits and TTLs in `src/lib/constants` (contracts/configuration.md) | ✅ | ✅ |
| **I.** Shared HTTP status codes | `HttpStatus` from `@nestjs/common` (001 R9) | ✅ | ✅ |
| **I.** Time utilities | `pkg/time` extended with `addMinutes`, `addDays`, `durationBetween`, `periodsOverlap`, `parseIsoUtc`. Injectable `Clock` (B14) | ✅ | ✅ |
| **I.** Strict DTOs, no inline types | A request and response DTO for every route (contracts/openapi.yaml). Repositories return entity classes. Query objects are DTO classes | ✅ | ✅ |
| **I.** Simplicity | 2 new dependencies. Custom rate limiter and idempotency instead of throttler, Passport or a library. No BullMQ worker for a one-off backfill | ✅ | ✅ |
| **II.** Unit tests | Every service method with rules: auth (dummy-hash path, rotation), slots (past/overlap mapping), appointments (book/cancel/reschedule branches, conflict exclusion), plus the pure helpers (cursor, allowlist, overlap, slugify) and the guards | ✅ | ✅ |
| **II.** Integration tests per endpoint | Every route in contracts/endpoints.md: success, validation, 401/403/404-ownership and each documented code (quickstart section 3) | ✅ | ✅ |
| **II.** Migration tests | 001's `latest → rollback(all) → latest` covers all 5 new migrations, including the non-transactional migration 5 | ✅ | ✅ |
| **II.** Concurrency tests | 20-way same-slot booking, same-patient parallel overlap, parallel reschedules to one slot, booking vs. slot deletion, parallel overlapping slot creation, concurrent refresh with one token, idempotent replay under parallel duplicates, rate limit | ✅ | ✅ |
| **III.** Hot writes under 200 ms p95 | Each write is one short transaction with indexed lookups. Argon2 runs only on auth routes. No synchronous side effects (there are no notifications in scope) | ✅ | ✅ (measured by `bench:hot-paths`) |
| **III.** No `SELECT *`, no N+1, `EXISTS` | Explicit column lists. Lists are one joined query (data-model section 8). Ownership, conflict and active-booking checks use `EXISTS` | ✅ | ✅ |
| **III.** Pagination and allowlist helpers | Shared cursor pagination (`pkg/pagination` plus the `CursorCodec`) and an allowlist filter/sort helper used by all 5 list endpoints. Max 100 (B7) | ✅ | ✅ |
| **III.** Indexes from read patterns, FK indexed | Every index is mapped to a query in research B12. Every FK column is the leading column of an index | ✅ | ✅ |
| **III.** Cache stampede protection | N/A: no read caching in this feature. Lists are served by keyset queries on indexes. If a cache is added later, it must use the single-flight helper | ✅ N/A | ✅ N/A |
| **III.** Idempotency on retryable mutations | `@Idempotent()` on book, cancel and reschedule (B8) | ✅ | ✅ |
| **III.** Stateless | No in-process state. Rate-limit and idempotency state is in Redis | ✅ | ✅ |
| **IV.** Env validated, no defaults, security params from config | 11 new required variables, Zod-validated with secure minimums (contracts/configuration.md) | ✅ | ✅ |
| **IV.** Access control in guards only | `AuthGuard`, `RolesGuard` (deny by default) and one `OwnershipGuard` parameterized by `OwnedResource`. List scoping is computed by a decorator in the auth layer, so services only apply filters (B10) | ✅ | ✅ |
| **IV.** Login timing and responses | A dummy argon2 verify for unknown emails and one `INVALID_CREDENTIALS` response (B5) | ✅ | ✅ |
| **IV.** Redis rate limiting on sensitive endpoints | Register, login (per IP and per email) and refresh (B9). Forgot/reset password and OTP don't exist in scope | ✅ | ✅ |
| **IV.** Parameterized queries, no leaks | Knex bindings only, `knex.raw` with `?` bindings. DB errors are mapped by constraint name. Unknown errors become a generic 500. Refresh tokens, passwords and hashes are added to the redaction list | ✅ | ✅ |
| **V.** Layering and DI | Controller → service → repository in each module. `AppointmentsService` calls `SlotsService` and `UsersService` (for the patient lock) and never their repositories. Repositories accept an optional `trx` | ✅ | ✅ |
| **V.** Transactions for multi-step writes | Book, cancel, reschedule, slot delete, create doctor (user + profile), refresh rotation and each backfill batch (B1, B6, B11) | ✅ | ✅ |
| **V.** Error codes and envelope | 22 codes appended to the catalogue (contracts/error-codes.md). Envelope unchanged | ✅ | ✅ |
| **V.** Logging and correlation id | The 001 logger. Domain events (`appointment.booked`, `.cancelled`, `.rescheduled`, `slot.deleted`) logged at info with ids only and no email | ✅ | ✅ |
| **Stack and structure** | `src/app/<module>/{controllers,services,repositories,entities,dto}`, shared infrastructure in `src/lib`, pure helpers in `src/pkg` | ✅ | ✅ |
| **Schema rules** | Postgres enums for role and status. No defaults beyond the audit timestamps. Realistic lengths (254/128/100/120). `timestamptz`. `idx_`/`uq_`/`fk_`/`chk_` names. FKs, uniques and an exclusion constraint for slot overlap | ✅ | ✅ (one naming gap: see below) |
| **Migrations** | Reversible. The backfill runs as a separate job, not inside a migration (B11) | ✅ | ✅ |
| **API versioning and OpenAPI from DTOs** | The `/v1` prefix from 001. Swagger generated from the DTOs must match contracts/openapi.yaml | ✅ | ✅ |

**Gate result**: PASS before Phase 0 and PASS after Phase 1.

- **Exclusion constraint name**: the constitution's naming list has no prefix for exclusion
  constraints. This plan uses `ex_<table>_<rule>` (`ex_slots_doctor_id_period`), following
  the same pattern. This fills a gap rather than violating a rule. **Follow-up**: a PATCH
  amendment through `/speckit-constitution` to add `ex_` to the naming list, with the same
  change made in CLAUDE.md.
- **Patient overlap rule**: enforced in the application under a lock rather than by a
  constraint. The constitution mandates constraints for *slot* overlap, which is done. The
  patient rule is a cross-table rule, and a constraint would break 3NF (research B2). It is
  recorded in Complexity Tracking for visibility.

## Project Structure

### Documentation (this feature)

```text
specs/002-clinic-booking-api/
├── spec.md              # Feature spec (clarified)
├── plan.md              # This file
├── research.md          # Phase 0: decisions B1–B15
├── data-model.md        # Phase 1: ERD, tables, 3NF check, state machines, migrations, canonical queries
├── quickstart.md        # Phase 1: validation guide
├── contracts/
│   ├── openapi.yaml     # design contract for all /v1 business routes
│   ├── endpoints.md     # human endpoint/role matrix (source for docs/api.md)
│   ├── error-codes.md   # new error codes + DB constraint mapping
│   └── configuration.md # new env vars, script-only vars, constants
├── checklists/
│   └── requirements.md
└── tasks.md             # Phase 2 (/speckit-tasks; not created here)
```

### Source Code (repository root)

New and changed paths only. The 001 layout stays as it is.

```text
src/
├── app/
│   ├── auth/
│   │   ├── controllers/auth.controller.ts            # register, login, refresh, logout
│   │   ├── services/auth.service.ts (+ .spec.ts)     # dummy-hash login, rotation, logout
│   │   ├── services/password-hasher.service.ts       # argon2id with config params, dummy hash at boot
│   │   ├── services/access-token.service.ts          # jose HS256 sign/verify
│   │   ├── repositories/refresh-token.repository.ts  # insert, rotate (UPDATE … RETURNING), revoke
│   │   ├── entities/refresh-token.entity.ts
│   │   ├── dto/{credentials.request,refresh-token.request,token-pair.response}.dto.ts
│   │   └── auth.module.ts
│   ├── users/
│   │   ├── services/users.service.ts (+ .spec.ts)    # create, findByEmail, lockForUpdate(trx)
│   │   ├── repositories/users.repository.ts
│   │   ├── entities/user.entity.ts
│   │   ├── dto/user.response.dto.ts
│   │   └── users.module.ts
│   ├── doctors/                                      # doctors + specialties (one bounded context)
│   │   ├── controllers/{doctors,specialties}.controller.ts
│   │   ├── services/{doctors,specialties}.service.ts (+ .spec.ts)
│   │   ├── repositories/{doctors,specialties}.repository.ts
│   │   ├── entities/{doctor,specialty}.entity.ts
│   │   ├── dto/…                                     # create/update/list-query/response DTOs
│   │   └── doctors.module.ts
│   ├── slots/
│   │   ├── controllers/slots.controller.ts           # POST/GET/DELETE /v1/slots
│   │   ├── controllers/doctor-free-slots.controller.ts  # GET /v1/doctors/:id/slots
│   │   ├── services/slots.service.ts (+ .spec.ts)    # create, delete (lock → EXISTS → soft delete), lists, lockForBooking(trx)
│   │   ├── services/slot-ownership.resolver.ts       # implements OwnershipResolver
│   │   ├── repositories/slots.repository.ts
│   │   ├── entities/slot.entity.ts
│   │   ├── dto/…
│   │   └── slots.module.ts
│   └── appointments/
│       ├── controllers/appointments.controller.ts
│       ├── services/appointments.service.ts (+ .spec.ts)  # book, cancel, reschedule, list, get
│       ├── services/appointment-ownership.resolver.ts
│       ├── repositories/appointments.repository.ts    # insert, lockById, cancel, patientHasConflict (EXISTS), list
│       ├── entities/{appointment.entity,appointment-status.enum}.ts
│       ├── dto/…
│       └── appointments.module.ts
├── lib/
│   ├── auth/
│   │   ├── guards/{auth,roles,ownership}.guard.ts (+ .spec.ts)
│   │   ├── decorators/{public,roles,owns,current-principal,appointment-scope}.decorator.ts
│   │   ├── ownership/{ownership-resolver.interface,ownership.registry}.ts
│   │   └── principal.ts                                 # Principal class { userId, role }
│   ├── rate-limit/{rate-limit.guard,rate-limit.decorator,rate-limit-policy.enum}.ts (+ .spec.ts)
│   ├── idempotency/{idempotency.interceptor,idempotent.decorator,idempotency.store}.ts (+ .spec.ts)
│   ├── pagination/{cursor-codec.service,page.response.dto,page-query.dto}.ts
│   ├── cache/cache-key.builder.ts                       # shared key builder (idem:, rl:)
│   ├── clock/clock.service.ts                           # injectable now()
│   ├── database/pg-error.ts (+ .spec.ts)                # isUniqueViolation / isExclusionViolation by constraint name
│   ├── database/database.service.ts                     # + newId() → uuidv7()
│   ├── database/cli/migrate.ts                          # + `latest --to <n>`, `rollback --to <n>` (needed by quickstart section 4)
│   ├── config/env.schema.ts                             # + 11 variables
│   ├── errors/error-code.enum.ts                        # + 22 codes
│   ├── logger/redaction.ts                              # + refreshToken, accessToken, password_hash paths
│   └── constants/{user-role.enum,db-constraints,pagination.constants,booking.constants,redis-keys}.ts
├── pkg/
│   ├── time/time.ts                                     # + addMinutes, addDays, durationBetween, periodsOverlap, parseIsoUtc
│   ├── pagination/{page-size,cursor,keyset}.ts (+ .spec.ts)
│   ├── filtering/allowlist.ts (+ .spec.ts)
│   ├── crypto/{sha256,hmac,random-token}.ts (+ .spec.ts)
│   └── text/slugify.ts (+ .spec.ts)
└── jobs/
    └── backfill-doctor-slugs.ts                         # CLI job (B11)

migrations/
├── 20261221000100_create_users_and_refresh_tokens.ts
├── 20261221000200_create_scheduling_tables.ts
├── 20261221000300_add_read_path_indexes.ts
├── 20261221000400_add_doctors_slug.ts
└── 20261221000500_enforce_doctors_slug.ts              # config.transaction = false

scripts/
├── seed.ts                                             # db:seed
├── generate-volume.ts                                  # db:generate-volume
├── explain-queries.ts                                  # db:explain
├── concurrent-booking.ts                               # demo:concurrent-booking
└── bench-hot-paths.ts                                  # bench:hot-paths

test/
├── support/{reset-db,factories,auth-helpers,frozen-clock}.ts
├── integration/
│   ├── auth.e2e-spec.ts            rate-limit.e2e-spec.ts
│   ├── access-control.e2e-spec.ts  specialties.e2e-spec.ts
│   ├── doctors.e2e-spec.ts         slots.e2e-spec.ts
│   ├── free-slots.e2e-spec.ts      pagination.e2e-spec.ts
│   ├── booking.e2e-spec.ts         booking-concurrency.e2e-spec.ts
│   ├── cancel-reschedule.e2e-spec.ts  idempotency.e2e-spec.ts
│   └── appointments-list.e2e-spec.ts
└── migrations/
    ├── migrations.e2e-spec.ts      # existing; now exercises 5 more migrations
    └── slug-backfill.e2e-spec.ts   # migration 4 → rows → job → migration 5; migration 5 refuses while nulls exist

docs/
├── api.md  erd.md  adr-001-sql-vs-nosql.md  adr-002-pagination.md
├── query-plans.md  schema-changes.md  api-styles.md
README.md                            # + setup, ERD, curl main flow
.env.example                         # + new vars and the script-only section
```

**Structure Decision**: the single project from 001, with five new feature modules under
`src/app`.

- Doctors and specialties share one module because specialties exist only to classify
  doctors, and splitting them would add a module with no behavior of its own.
- `users` is its own module because both `auth` and `doctors` create users, and
  `appointments` needs the patient row lock. Each of them calls `UsersService`.
- Scripts and the backfill job compile with the app (`tsconfig.build.json` includes
  `scripts/` and `src/jobs/`), so they run from `dist/` like the migration CLI.

## Implementation Notes (for /speckit-tasks)

1. **De-risk first**:
   1. Install `argon2` and prove it hashes on Node 24 on Windows and in Linux CI (fallback:
      `@node-rs/argon2`).
   2. Write migration 2 and a throwaway test that proves the `23505` and `23P01` errors
      expose `constraint` through Knex.
2. **Order**: migrations 1–3 → the `lib/` building blocks (pg-error, Clock, cursor codec,
   allowlist, cache-key builder, guards, rate limit, idempotency) → users/auth → doctors and
   specialties → slots → appointments → migrations 4–5 and the backfill job → scripts → docs.
   `docs/api.md` is copied from contracts/endpoints.md at the **start** (FR-045 says "before
   implementation").
3. **Each user story's integration tests are written before its implementation**
   (Constitution II, test-first). Concurrency tests use `Promise.all` over Supertest
   against one app instance with a real pool (pool max ≥ 20 in the test env).
4. **Lock order** must be patient → appointment → slot in every flow (research B1). Add a
   code comment and a unit test asserting the call order on mocks.
5. **`tsconfig.build.json`**: include `scripts` and `src/jobs`. Add package scripts
   `db:seed`, `db:generate-volume`, `db:explain`, `demo:concurrent-booking`,
   `bench:hot-paths`, `job:backfill-doctor-slugs` and `test:all`.
6. **Test environment**: `test/support/test-env.ts` gets the 11 new variables, with the
   smallest allowed argon2 parameters and high rate limits, except in `rate-limit.e2e-spec.ts`,
   which builds the app with low limits.
7. **After implementation**: update the CLAUDE.md "Commands" section with the new scripts,
   and propose the `ex_` naming amendment.

## Complexity Tracking

There are no unjustified violations. The items below are recorded for transparency.

| Item | Why needed | Simpler alternative rejected because |
| --- | --- | --- |
| `argon2` dependency | Slow salted hash with config-driven cost (FR-002) | Node's `crypto.scrypt` works, but has no PHC encoding, so parameter upgrades would need custom code |
| `jose` dependency | JWT sign/verify with a pinned algorithm (FR-003) | Hand-rolling JWT is a security risk |
| Patient-overlap rule enforced in the app (under a row lock), not by a DB constraint | Spec FR-023a, and 3NF (FR-036) forbids copying slot times onto appointments | An exclusion constraint on copied times breaks 3NF. A trigger hides logic and still needs a lock (B2) |
| `ex_` prefix not in the constitution's naming list | An exclusion constraint for slot overlap is *mandated*, but the naming list has no prefix for it | Reusing `chk_` would mislabel the constraint type. An amendment is proposed |
| Read-path indexes in a separate migration from their tables | FR-040 requires before/after query plans | Creating them with the tables leaves no "before" state to measure. Both ship in the same release |
| Backfill as a CLI job, not a BullMQ worker | The constitution requires backfills outside migrations as background jobs | A BullMQ queue and processor for a one-off 200-row backfill adds code and infrastructure for no benefit |
