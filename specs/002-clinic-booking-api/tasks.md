---

description: "Task list for 002 Clinic Booking API"
---

# Tasks: Clinic Booking API

**Input**: Design documents from `specs/002-clinic-booking-api/`

**Prerequisites**: [plan.md](./plan.md), [spec.md](./spec.md), [research.md](./research.md),
[data-model.md](./data-model.md), [contracts/](./contracts/), [quickstart.md](./quickstart.md)

**Tests**: REQUIRED. The spec requires them (FR-046 to FR-048), and so does Constitution II
(NON-NEGOTIABLE). In every story, the test tasks come first and MUST fail before the
implementation tasks start.

**Organization**: one phase per spec user story, in spec order. All stories are P1 except US8
and US9 (P2). Within P1, the order follows data dependencies (see Dependencies).

**Builds on**: the implemented 001 foundation (commits `d3db65b`, `efdecb4`). Extend the
existing files named below instead of re-creating them:

- `src/lib/errors/error-code.enum.ts` (`ErrorCode` + `ERROR_MESSAGES`)
- `src/lib/errors/app.exception.ts` (`new AppException(code, HttpStatus.X, message?, details?)`)
- `src/lib/config/env.schema.ts` (raw schema, then the `envSchema` transform into nested config)
- `src/lib/database/database.service.ts` (`knex`, `transaction()`)
- `src/lib/database/cli/migrate.ts`
- `src/app.module.ts` (`AppModule.forRoot`)
- `src/app.setup.ts` (`configureApp`)
- `test/support/create-test-app.ts`, `test/support/test-env.ts`
- `.env.example`, `.github/workflows/ci.yml`

## Format: `[ID] [P?] [Story] Description`

- **[P]**: can run in parallel (a different file, with no dependency on an unfinished task)
- **[Story]**: the user story from spec.md (US1–US9)
- Citations like `data-model.md users.email` point to the canonical column definition. They
  are not restated here.

## Conventions every task follows (constitution, so they aren't repeated per task)

- **ESM imports** use the `.js` suffix.
- **Every component** is an `@Injectable()` class registered in its module.
- **No literals**: constants and enums come from `src/lib/constants`.
- **Statuses**: `HttpStatus` from `@nestjs/common`.
- **Errors**: thrown as `AppException` with a code from
  [contracts/error-codes.md](./contracts/error-codes.md).
- **DTO classes** are decorated with class-validator and `@nestjs/swagger`.
- **Queries**: explicit column lists, `?` bindings only.
- **Repositories** take an optional `trx?: Knex.Transaction`.
- **Tests**: unit specs sit next to the source (`*.spec.ts`). Integration specs are
  `test/**/*.e2e-spec.ts`.

---

## Phase 1: Setup

**Purpose**: dependencies, build inputs, scripts, and the API reference written before the
code (FR-045).

- [X] T001 Install the runtime dependencies `argon2` and `jose` in `package.json` (research B5,
  B6). Verify argon2 loads on this machine:
  `node -e "import('argon2').then(a => a.hash('x')).then(console.log)"`. If the prebuilt
  binary fails on Node 24, install `@node-rs/argon2` instead and note it in research.md B5.
- [X] T002 [P] Add `scripts` to the `include` arrays of `tsconfig.json` and
  `tsconfig.build.json`, so `scripts/*.ts` compile to `dist/scripts/*.js`. Add `scripts` to
  the `lint` script's paths in `package.json`.
- [X] T003 Add these npm scripts to `package.json`. Each one that needs the environment runs
  `npm run build` first, then `node --env-file-if-exists=.env dist/...`, following the
  existing `migrate:*` pattern:
  - `db:seed` → `dist/scripts/seed.js`
  - `db:generate-volume` → `dist/scripts/generate-volume.js`
  - `db:explain` → `dist/scripts/explain-queries.js`
  - `demo:concurrent-booking` → `dist/scripts/concurrent-booking.js`
  - `bench:hot-paths` → `dist/scripts/bench-hot-paths.js`
  - `job:backfill-doctor-slugs` → `dist/src/jobs/backfill-doctor-slugs.js`
  - `test:all` → `npm test && npm run test:integration`
- [X] T004 [P] Create `docs/api.md` by copying [contracts/endpoints.md](./contracts/endpoints.md),
  replacing the first two paragraphs with a one-line pointer to the generated OpenAPI at
  `/docs`. FR-045 says this is written before implementation.

---

## Phase 2: Foundational (Blocking Prerequisites)

**Purpose**: schema migrations 1–4, shared helpers, config, token verification, global auth
and role guards, and test harness extensions. Every story uses these.

**⚠️ CRITICAL**: no user story work can begin until this phase is complete.

### Constants, error codes, config

- [X] T005 [P] Create the constants in `src/lib/constants/` and re-export them from
  `src/lib/constants/index.ts`:
  - `user-role.enum.ts`: `UserRole` with the values of `data-model.md users.role`.
  - `db-constraints.ts`: one exported const object holding every constraint and index name in
    data-model.md §3 that code maps errors from (`uq_users_email`,
    `uq_specialties_name_lower`, `uq_appointments_slot_id_active`,
    `ex_slots_doctor_id_period`, `fk_doctors_specialty_id`).
  - `pagination.constants.ts`: `PAGE_SIZE_DEFAULT = 20`, `PAGE_SIZE_MAX = 100`,
    `CURSOR_MAX_LENGTH = 512`.
  - `booking.constants.ts`:
    - `FREE_SLOT_MAX_RANGE = days(31)`, `SLOT_MIN_DURATION = minutes(5)`,
      `SLOT_MAX_DURATION = hours(8)`;
    - `PASSWORD_MIN_LENGTH = 8`, `PASSWORD_MAX_LENGTH = 72`;
    - `SLUG_BACKFILL_BATCH_SIZE = 500`;
    - `IDEMPOTENCY_PENDING_TTL = seconds(30)`;
    - `IDEMPOTENCY_KEY_PATTERN = /^[A-Za-z0-9_-]{8,128}$/`.

    Use the `pkg/time` helpers.
  - `redis-keys.ts`: the prefixes `idem` and `rl`.
  - `http.constants.ts` (existing file): add `IDEMPOTENCY_KEY_HEADER`,
    `IDEMPOTENCY_REPLAYED_HEADER`, `RETRY_AFTER_HEADER`, `AUTHORIZATION_HEADER` and
    `BEARER_SCHEME`.
- [X] T006 [P] Append the 22 codes from [contracts/error-codes.md](./contracts/error-codes.md)
  to `ErrorCode`, with a safe default message for each in `ERROR_MESSAGES`, in
  `src/lib/errors/error-code.enum.ts`. Keep the file append-only. The message for
  `INVALID_CREDENTIALS` must not mention which part failed.
- [X] T007 Write failing unit tests in `src/lib/config/env.schema.spec.ts` for the 11 variables
  in [contracts/configuration.md](./contracts/configuration.md):
  - an accepted value for each;
  - both boundaries for each integer range;
  - secrets shorter than 32 characters;
  - `CURSOR_SIGNING_SECRET` equal to `AUTH_ACCESS_TOKEN_SECRET` (rejected);
  - an empty env still reports exactly one issue per variable, now 22 in total.
- [X] T008 Extend the raw schema and the `envSchema` transform in
  `src/lib/config/env.schema.ts` so T007 passes. Map the variables into these nested groups:
  - `auth: { accessTokenSecret, accessTokenTtlSeconds, refreshTokenTtlSeconds }`
  - `passwordHash: { memoryKib, timeCost, parallelism }`
  - `rateLimit: { authMaxAttempts, authWindowSeconds }`
  - `idempotency: { ttlSeconds }`
  - `pagination: { cursorSigningSecret }`
  - `http: { trustProxyHops }`

  Add matching typed getters to `src/lib/config/app-config.service.ts`. Don't use
  `.default()` anywhere.
- [X] T009 Add the 11 variables to every place that lists them, all in one change:
  - `.env.example`, with comments and placeholders, plus a commented "scripts only" section
    for `SEED_ADMIN_EMAIL`, `SEED_ADMIN_PASSWORD`, `SEED_DOCTOR_PASSWORD` and `API_BASE_URL`;
  - `test/support/test-env.ts`, using the minimum argon2 parameters, a rate limit of 1000,
    and two different 64-character secrets;
  - the `env` blocks in `.github/workflows/ci.yml`.
- [X] T010 In `src/app.setup.ts` `configureApp`, call
  `app.set('trust proxy', config.http.trustProxyHops)`. Get the config from
  `app.get(AppConfigService)` (research B9).

### Pure utilities (`src/pkg`)

- [X] T011 [P] Extend `src/pkg/time/time.ts` with `addMinutes`, `addDays`, `durationBetween`
  (in ms), `periodsOverlap(aStart, aEnd, bStart, bEnd)` (half-open, so touching periods don't
  overlap), `parseIsoUtc` (rejects strings without an offset or `Z`) and `toIsoUtc`. Add the
  unit tests to `src/pkg/time/time.spec.ts`, including touching, contained and identical
  periods (research B14).
- [X] T012 [P] Create `src/pkg/crypto/sha256.ts`, `src/pkg/crypto/hmac.ts` (HMAC-SHA256 with a
  `timingSafeEqual` verify) and `src/pkg/crypto/random-token.ts` (32 bytes as base64url), with
  `*.spec.ts` beside each.
- [X] T013 [P] Create `src/pkg/pagination/page-size.ts`. It parses `size`: absent → 20,
  above 100 → 100, below 1 or not an integer → an error. Create
  `src/pkg/pagination/cursor.ts`, which encodes and decodes `{ k, id, f }` with the HMAC
  signature passed in, and throws `InvalidCursorError` on bad base64, JSON, signature or
  length. Create `src/pkg/pagination/keyset.ts`, which builds the row-value predicate
  `(sortCol, idCol) > (?, ?)` or `<` from a direction plus cursor values, and the
  `size + 1` fetch rule with its `hasMore` result. Unit-test all three (research B7).
- [X] T014 [P] Create `src/pkg/filtering/allowlist.ts`. It maps public filter and sort names to
  column names from a per-endpoint allowlist. An unknown name returns a failure that names
  the field. It also parses the `sort` syntax `startsAt` / `-startsAt`. Add the unit tests in
  `src/pkg/filtering/allowlist.spec.ts`.
- [X] T015 [P] Create `src/pkg/text/slugify.ts`:
  - `slugify(text)`: NFKD-normalize, strip diacritics, lower-case, turn non-alphanumeric runs
    into `-`, trim dashes, and cut to fit `data-model.md doctors.slug`, leaving room for a
    suffix;
  - `nextAvailableSlug(base, taken: Set<string>)`: returns `base`, `base-2`, `base-3`, …

  Unit-test both, including the format in `data-model.md doctors.slug`.

### Infrastructure (`src/lib`)

- [X] T016 [P] Create `src/lib/clock/clock.service.ts` (an `@Injectable() Clock` with
  `now(): Date` wrapping `nowUtc()`) and a global `src/lib/clock/clock.module.ts`. Add
  `test/support/frozen-clock.ts` with a `FrozenClock` subclass for unit tests (research B14).
- [X] T017 [P] Create `src/lib/database/pg-error.ts` with
  `isUniqueViolation(err, constraint)` (`23505`), `isExclusionViolation(err, constraint)`
  (`23P01`) and `isForeignKeyViolation(err, constraint)` (`23503`). They match on the pg
  error's `code` and `constraint` fields, never on the message. Unit-test them with fake pg
  error objects in `src/lib/database/pg-error.spec.ts`.
- [X] T018 Add `newId(): Knex.Raw` to `src/lib/database/database.service.ts`, returning
  `knex.raw('uuidv7()')` (research B4). Repositories use it for every primary key.
- [X] T019 [P] Create `src/lib/cache/cache-key.builder.ts`, an injectable `CacheKeyBuilder` with
  `idempotency(userId, routeId, key)` and `rateLimit(policy, subject)`. It uses
  `redis-keys.ts` and escapes `:` in its parts. Add the unit tests in
  `src/lib/cache/cache-key.builder.spec.ts`.
- [X] T020 Create `src/lib/pagination/`:
  - `cursor-codec.service.ts`: wraps `pkg/pagination/cursor.ts` with the secret from
    `AppConfigService.pagination`. It computes `f = sha256(canonical JSON of filters + sort)`
    and throws `AppException(INVALID_CURSOR, BAD_REQUEST)` with detail field `cursor` on any
    failure.
  - `page-query.dto.ts`: `size` and `cursor`, with `CURSOR_MAX_LENGTH`.
  - `page.response.dto.ts`: `PageInfoDto` plus a `PageResponseDto` base, with a helper that
    creates a typed subclass per item DTO for Swagger.
  - `pagination.module.ts` (global).

  Unit-test the codec in `cursor-codec.service.spec.ts`: a round trip, a tampered signature
  and a filter mismatch.
- [X] T021 Extend `src/lib/database/cli/migrate.ts`:
  - `latest --to <migration-file-prefix>` applies pending migrations one at a time
    (`knex.migrate.up`) until the named one is applied;
  - `rollback --to <prefix>` calls `knex.migrate.down` until the named migration is the last
    one applied.

  Use the existing `CompiledMigrationSource`. Update the header comment. The quickstart §4
  before/after query-plan flow needs this.

### Schema (migrations 1–4)

- [X] T022 Create `migrations/20261221000100_create_users_and_refresh_tokens.ts`:
  - the `user_role` enum;
  - the `users` table: `data-model.md users.id`, `users.email`, `users.password_hash`,
    `users.role`, `users.created_at`, `users.updated_at`, with `uq_users_email` and
    `chk_users_email_lowercase`;
  - the `refresh_tokens` table: `data-model.md refresh_tokens.id`, `refresh_tokens.user_id`
    (with `fk_refresh_tokens_user_id` and `idx_refresh_tokens_user_id`),
    `refresh_tokens.token_hash` (with `uq_refresh_tokens_token_hash` and the length check),
    `refresh_tokens.expires_at` (with the expiry check), `refresh_tokens.revoked_at` and
    `refresh_tokens.created_at`.

  Only `created_at` and `updated_at` get defaults. Name every constraint explicitly. `down`
  drops the tables and the enum in reverse order.
- [X] T023 Create `migrations/20261221000200_create_scheduling_tables.ts`:
  - `CREATE EXTENSION IF NOT EXISTS btree_gist`, and the `appointment_status` enum;
  - the `specialties` table: `data-model.md specialties.id`, `specialties.name` (with the
    `uq_specialties_name_lower` expression index and the not-blank check) and
    `specialties.created_at`;
  - the `doctors` table: `data-model.md doctors.user_id` (PK + `fk_doctors_user_id`),
    `doctors.specialty_id` (`fk_doctors_specialty_id`), `doctors.display_name` (check),
    `doctors.created_at` and `doctors.updated_at`. The `slug` column comes in T025;
  - the `slots` table: `data-model.md slots.id`, `slots.doctor_id` (`fk_slots_doctor_id`),
    `slots.starts_at`, `slots.ends_at`, `slots.deleted_at` and `slots.created_at`, with
    `chk_slots_ends_after_starts`, `chk_slots_duration` and the `ex_slots_doctor_id_period`
    exclusion constraint;
  - the `appointments` table: `data-model.md appointments.id`, `appointments.slot_id`
    (`fk_appointments_slot_id`), `appointments.patient_id` (`fk_appointments_patient_id`),
    `appointments.status`, `appointments.created_at` and `appointments.cancelled_at`, with
    `chk_appointments_cancelled_at_matches_status` and the partial unique index
    `uq_appointments_slot_id_active`.

  `down` reverses everything, leaving the extension in place. It is shared infrastructure, and
  this is noted in a comment.
- [X] T024 Create `migrations/20261221000300_add_read_path_indexes.ts` with the four indexes in
  data-model.md §7 row 3 (research B12): `idx_slots_doctor_id_starts_at_id`,
  `idx_appointments_patient_id_status`, `idx_appointments_slot_id` and
  `idx_doctors_specialty_id_display_name_user_id`. Add a header comment saying they are split
  out only so before/after plans can be captured. `down` drops them.
- [X] T025 Create `migrations/20261221000400_add_doctors_slug.ts`. It adds the nullable
  `data-model.md doctors.slug` column with `chk_doctors_slug_format`, and `down` drops it.
  This is step 1 of research B11. It sits in Foundational because doctor creation (US3)
  writes slugs from day one.
- [X] T026 Extend `test/migrations/migrations.e2e-spec.ts`:
  1. After `latest`, assert the tables, the two enums, `ex_slots_doctor_id_period`,
     `uq_appointments_slot_id_active` and the four read-path indexes exist, by querying
     `pg_constraint`, `pg_indexes` and `pg_type`.
  2. Assert `rollback(all)` removes all of them.
  3. Assert `latest` re-applies them cleanly.

  Also add a case for `migrate.js latest --to 20261221000200` followed by `status`, to cover
  T021.

### Users (shared by auth, doctors and appointments)

- [X] T027 Create the users module:
  - `src/app/users/entities/user.entity.ts`, holding the `data-model.md users` columns;
  - `src/app/users/repositories/users.repository.ts`, with these methods:
    - `insert(user, trx?)`, using `newId()`;
    - `findByEmail(email)`, selecting id, email, password_hash and role;
    - `existsById(id, role?)`, using `EXISTS`;
    - `lockForUpdate(id, trx)`: `SELECT id FROM users WHERE id = ? FOR NO KEY UPDATE`
      (research B1);
  - `src/app/users/services/users.service.ts`, which lower-cases and trims emails (per
    `data-model.md users.email`) and maps `uq_users_email` to `EMAIL_ALREADY_REGISTERED` 409
    with field `email`;
  - `src/app/users/dto/user.response.dto.ts`;
  - `src/app/users/users.module.ts`, which exports `UsersService`.

  Unit-test the service in `src/app/users/services/users.service.spec.ts`: email
  normalization and the unique-violation mapping.

### Token verification and global guards

- [X] T028 Create `src/lib/auth/access-token.service.ts`, an injectable `AccessTokenService`
  using `jose`:
  - `sign({ sub, role })` produces an HS256 JWT, with `iat`, and `exp` from
    `config.auth.accessTokenTtlSeconds`;
  - `verify(token)` pins `algorithms: ['HS256']` and returns a `Principal`, or throws.

  Also create `src/lib/auth/principal.ts` (a `Principal` class `{ userId, role }`). Unit-test
  in `access-token.service.spec.ts`: a round trip, an expired token, a wrong signature, an
  `alg: none` token and a role outside the enum. This lives in `lib/` rather than
  `app/auth/` (a deviation from the plan tree) because the global guard depends on it.
- [X] T029 Create the decorators in `src/lib/auth/decorators/`:
  - `public.decorator.ts`, `roles.decorator.ts` and `current-principal.decorator.ts`;
  - `src/lib/auth/guards/auth.guard.ts`: reads the bearer token, sets `req.principal`, and
    throws `AUTHENTICATION_REQUIRED` 401 on any failure. `@Public` skips it;
  - `src/lib/auth/guards/roles.guard.ts`: deny by default. A route with neither `@Public` nor
    `@Roles` → `INSUFFICIENT_ROLE` 403;
  - `src/lib/auth/auth-core.module.ts`: registers both as `APP_GUARD`, in that order, and
    exports `AccessTokenService`. Import it in `src/app.module.ts`.

  Put `@Public()` on `src/app/health/controllers/health.controller.ts` and on
  `test/support/fixtures/test-fixture.controller.ts`, so the 001 tests keep passing.
- [X] T030 [P] Write the unit tests for `src/lib/auth/guards/auth.guard.spec.ts` and
  `src/lib/auth/guards/roles.guard.spec.ts`:
  - missing, malformed, non-Bearer, expired and tampered tokens → 401;
  - public routes skip the check;
  - an allowed role passes;
  - a wrong role → 403;
  - a route without metadata → 403.
- [X] T031 [P] Add `refreshToken`, `accessToken`, `password_hash`, `passwordHash` and
  `*.refreshToken` to the redaction paths in `src/lib/logger/redaction.ts`. Extend its test
  in `src/lib/logger/logger-options.spec.ts`.

### Test harness

- [X] T032 Create `test/support/reset-db.ts`. It truncates `appointments`, `slots`, `doctors`,
  `specialties`, `refresh_tokens` and `users` with `RESTART IDENTITY CASCADE`, and runs
  `FLUSHDB` on the cache Redis. Call it from a `beforeEach` in a shared
  `test/support/integration-setup.ts`, registered as `setupFiles` in `vitest.config.e2e.ts`.
  Integration specs must run migrations `latest` once in global setup, if 001 doesn't
  already do that (FR-048).
- [X] T033 [P] Create `test/support/factories.ts`. It inserts rows directly with Knex and
  `uuidv7()`:
  - `createPatient`, `createAdmin` (with an argon2 hash of a known password, computed once and
    cached);
  - `createSpecialty`, `createDoctor` (user + doctor row + slug);
  - `createSlot({ doctorId, startsAt, endsAt })`, defaulting to a future slot;
  - `createAppointment({ slotId, patientId, status })`.
- [X] T034 [P] Create `test/support/auth-helpers.ts`. `tokenFor(app, user)` signs with the
  app's `AccessTokenService`, and `bearer(token)` builds the header. Tests can then
  authenticate without the rate-limited login route.

**Checkpoint**: `npm run lint`, `npm run typecheck`, `npm test` and `npm run test:integration`
all pass. The 001 suites are still green behind the new global guards, and the migrations run
up, down and up.

---

## Phase 3: User Story 1 - Patients register, log in and keep a session (Priority: P1) 🎯 MVP

**Goal**: register, log in, rotate refresh tokens and log out, with identical failed-login
responses and Redis rate limits (FR-001 to FR-008).

**Independent Test**:

1. Register and log in, then decode the access token and check `sub`, `role` and
   `exp - iat`.
2. Refresh, then confirm the old refresh token gets 401.
3. Log out, then confirm the token no longer refreshes.
4. Log in with a wrong password and with an unknown email, and confirm both bodies are
   identical.
5. Make the 11th login attempt in a window and confirm it gets 429.

### Tests for User Story 1 ⚠️ (write first, must fail)

- [X] T035 [P] [US1] Unit tests in `src/app/auth/services/password-hasher.service.spec.ts`:
  - hash and verify a round trip;
  - the PHC string starts with `$argon2id$` and fits `data-model.md users.password_hash`;
  - `verifyDummy()` costs a real verify, so the dummy hash exists after `onModuleInit`.
- [X] T036 [P] [US1] Unit tests in `src/app/auth/services/auth.service.spec.ts`, with all
  collaborators mocked:
  - **Login, unknown email**: still calls `verifyDummy`, then throws `INVALID_CREDENTIALS`.
  - **Login, wrong password**: throws the same code and message.
  - **Login, success**: issues the access token, plus a refresh token stored as sha256 with
    `expires_at = now + ttl`.
  - **Refresh**: no row from the rotate call → `INVALID_REFRESH_TOKEN`. Otherwise a new pair
    is issued inside the same transaction.
  - **Logout**: never throws for unknown tokens.
- [X] T037 [P] [US1] Unit tests in `src/lib/rate-limit/rate-limit.guard.spec.ts`, with a fake
  Redis:
  - under the limit → pass;
  - over the limit → 429 `RATE_LIMITED` with `Retry-After`;
  - the `LOGIN` policy counts per IP **and** per normalized email;
  - the window key expires (`PEXPIRE … NX`).
- [X] T038 [P] [US1] Integration tests in `test/integration/auth.e2e-spec.ts`, covering
  quickstart §3 rows 1–3 and US1 acceptance scenarios 1–8:
  - register → 201 with no password or hash fields;
  - a duplicate email in different letter case → 409 `EMAIL_ALREADY_REGISTERED`;
  - a bad email or a 7- or 73-character password → 400 `VALIDATION_FAILED` naming the field;
  - login → 200, and the decoded JWT has `sub`, `role = patient` and
    `exp - iat = AUTH_ACCESS_TOKEN_TTL_SECONDS`;
  - a wrong password vs. an unknown email → both 401 `INVALID_CREDENTIALS`, with bodies equal
    apart from `correlationId`;
  - refresh → a new pair, and the old token → 401 `INVALID_REFRESH_TOKEN`;
  - two **concurrent** refreshes with one token → exactly one 200;
  - an expired refresh token (row updated in the DB) → 401;
  - logout → 204, then refresh → 401;
  - logout with garbage → 204;
  - no response or log line contains the password, the refresh token or the hash.
- [X] T039 [P] [US1] Integration tests in `test/integration/rate-limit.e2e-spec.ts`. Build the
  app through `createTestApp({ env: { RATE_LIMIT_AUTH_MAX_ATTEMPTS: '3' } })`:
  - the 4th login for one email in the window → 429 with a `Retry-After` header and code
    `RATE_LIMITED`;
  - logins for different emails from one IP are counted per IP;
  - register and refresh are limited per IP;
  - the counter resets after the window (use a 1 s window).

### Implementation for User Story 1

- [X] T040 [P] [US1] Create `src/app/auth/entities/refresh-token.entity.ts` (the
  `data-model.md refresh_tokens` columns) and
  `src/app/auth/repositories/refresh-token.repository.ts`, with these methods:
  - `insert({ userId, tokenHash, expiresAt }, trx?)`;
  - `rotate(tokenHash, now, trx)`: the single `UPDATE … SET revoked_at = ? WHERE token_hash = ? AND revoked_at IS NULL AND expires_at > ? RETURNING user_id`;
  - `revoke(tokenHash, now)`.

  These use `data-model.md refresh_tokens.token_hash`, `refresh_tokens.expires_at` and
  `refresh_tokens.revoked_at`, as in research B6.
- [X] T041 [P] [US1] Create `src/app/auth/services/password-hasher.service.ts` with argon2id,
  `memoryCost`/`timeCost`/`parallelism` from `config.passwordHash`, and a dummy hash
  computed in `onModuleInit` from `randomToken()`. Methods: `hash`, `verify` and
  `verifyDummy` (research B5).
- [X] T042 [P] [US1] Create the DTOs in `src/app/auth/dto/`:
  - `credentials.request.dto.ts`: `email` per `data-model.md users.email` (format plus max
    length), and `password` limited to `PASSWORD_MIN_LENGTH`–`PASSWORD_MAX_LENGTH`;
  - `refresh-token.request.dto.ts`: a 43-character base64url string;
  - `token-pair.response.dto.ts`, with the fields in
    [contracts/openapi.yaml](./contracts/openapi.yaml) `TokenPairResponse`.
- [X] T043 [US1] Implement `src/app/auth/services/auth.service.ts`:
  - `register`: through `UsersService` with role patient;
  - `login`: a dummy verify on an unknown email, and one `INVALID_CREDENTIALS` path for both
    failures;
  - `refresh`: rotate and insert the new token in one `DatabaseService.transaction`;
  - `logout`.

  Times come from `Clock`. It depends on T040–T042.
- [X] T044 [P] [US1] Create the rate-limit infrastructure in `src/lib/rate-limit/`:
  - `rate-limit-policy.enum.ts` (`LOGIN`, `REGISTER`, `REFRESH`);
  - `rate-limit.decorator.ts`;
  - `rate-limit.guard.ts`: a fixed window with `MULTI INCR` + `PEXPIRE NX` on the cache Redis,
    keys from `CacheKeyBuilder`, limits from `config.rateLimit`. The IP comes from `req.ip`;
    the email is read from the body for `LOGIN`;
  - `rate-limit.module.ts`.

  This makes T037 pass (research B9).
- [X] T045 [US1] Create `src/app/auth/controllers/auth.controller.ts`. Every route is `@Public()`:
  - `POST /auth/register` (`@RateLimit(REGISTER)`, 201);
  - `POST /auth/login` (`@RateLimit(LOGIN)`, 200);
  - `POST /auth/refresh` (`@RateLimit(REFRESH)`, 200);
  - `POST /auth/logout` (204).

  Swagger decorators must match [contracts/openapi.yaml](./contracts/openapi.yaml).
- [X] T046 [US1] Create `src/app/auth/auth.module.ts`, importing `UsersModule` and
  `RateLimitModule`. Register `AuthModule`, `UsersModule`, `ClockModule` and
  `PaginationModule` in `src/app.module.ts`. Then run T035–T039 and make them pass.

**Checkpoint**: US1 works on its own. Patients can register and hold sessions.

---

## Phase 4: User Story 2 - Every endpoint enforces roles and ownership (Priority: P1)

**Goal**: a single reusable ownership guard parameterized by resource, plus proof that
authentication and roles are enforced everywhere (FR-009 to FR-012). The global auth and role
guards come from Phase 2. This story adds ownership and the route audit.

**Independent Test**:

- a patient token on admin-only and doctor-only routes → 403;
- no token, an expired token or a tampered token → 401;
- a non-owner on an owned resource → 404 with no data;
- the route audit finds no route without `@Public` or `@Roles`.

### Tests for User Story 2 ⚠️

- [X] T047 [P] [US2] Unit tests in `src/lib/auth/guards/ownership.guard.spec.ts`:
  - an admin bypasses the check without calling the resolver;
  - the owner passes;
  - a non-owner and a missing id both throw the **same** 404 code configured for the
    resource;
  - an unregistered resource is a startup error.
- [X] T048 [P] [US2] Route-audit unit test in `src/lib/auth/route-audit.spec.ts`. It compiles
  `AppModule.forRoot(testConfig)`, uses `DiscoveryService` and `MetadataScanner` to list every
  controller handler, and asserts each one has `@Public` or `@Roles`. This is the deny-by-
  default proof (research B10). It must keep passing as later stories add routes.
- [X] T049 [P] [US2] Integration tests in `test/integration/access-control.e2e-spec.ts`, using
  test-only fixture routes (added in T051) and `GET /v1/specialties` once it exists:
  - no token, an expired token (signed with a negative TTL), a token with a bad signature and
    an `alg: none` token → 401 `AUTHENTICATION_REQUIRED`;
  - a wrong role → 403 `INSUFFICIENT_ROLE`;
  - a fixture-owned resource: owner 200, non-owner 404, admin 200;
  - every response uses the 001 envelope with `correlationId`.

### Implementation for User Story 2

- [X] T050 [US2] Create the ownership framework:
  - `src/lib/auth/ownership/owned-resource.enum.ts` (`APPOINTMENT`, `SLOT`);
  - `src/lib/auth/ownership/ownership-resolver.interface.ts`: `isOwnedBy(resourceId, principal): Promise<boolean>`
    plus `notFoundCode`;
  - `src/lib/auth/ownership/ownership.registry.ts`: an injectable map from `OwnedResource` to
    a resolver. Feature modules register resolvers in `onModuleInit`;
  - `src/lib/auth/decorators/owns.decorator.ts`: `@Owns(resource, paramName)`;
  - `src/lib/auth/guards/ownership.guard.ts`: a per-route guard used through `@Owns`. Admins
    bypass it.

  Export them from `auth-core.module.ts`. This makes T047 pass.
- [X] T051 [US2] Add test-only routes to `test/support/fixtures/test-fixture.controller.ts`:
  `@Roles(ADMIN)`, `@Roles(DOCTOR)`, and an `@Owns`-protected route backed by a fixture
  resolver registered in `test/support/fixtures/test-fixture.module.ts`. Make T048 and T049
  pass.

**Checkpoint**: access control is proven on fixtures. Later stories add real-route ownership
cases to their own suites.

---

## Phase 5: User Story 3 - Admins create doctors and specialties (Priority: P1)

**Goal**: admins create specialties and doctors (user + profile in one transaction), and
update doctors. Anyone logged in can list specialties and doctors (FR-013 to FR-016).

**Independent Test**: as admin, create a specialty and a doctor. The doctor logs in and gets
role `doctor`. A patient gets 403 on both create routes. A duplicate specialty name → 409.
An unknown specialty id → 422.

### Tests for User Story 3 ⚠️

- [X] T052 [P] [US3] Unit tests in `src/app/doctors/services/specialties.service.spec.ts`:
  `uq_specialties_name_lower` maps to `SPECIALTY_NAME_TAKEN` with field `name`, and the list
  passes the size and cursor through the codec.
- [X] T053 [P] [US3] Unit tests in `src/app/doctors/services/doctors.service.spec.ts`:
  - `create` calls `UsersService.create(role doctor, trx)` and the doctor insert inside **one**
    transaction;
  - a slug is generated with `nextAvailableSlug` against the existing taken slugs;
  - an FK violation or a missing specialty → `UNKNOWN_SPECIALTY` 422 with field `specialtyId`;
  - an email conflict rolls back;
  - `update` of an unknown doctor → `DOCTOR_NOT_FOUND`;
  - `update` leaves the slug unchanged.
- [X] T054 [P] [US3] Integration tests in `test/integration/specialties.e2e-spec.ts`:
  - admin create → 201;
  - a case-insensitive duplicate → 409 `SPECIALTY_NAME_TAKEN`;
  - a blank name → 400;
  - patient or doctor create → 403;
  - list as each role → 200, sorted by name, with the page envelope.
- [X] T055 [P] [US3] Integration tests in `test/integration/doctors.e2e-spec.ts`:
  - admin create → 201 `DoctorResponse` with a slug, and that doctor's login token has role
    `doctor`;
  - an existing email → 409 and no orphan `doctors` or `users` row;
  - an unknown specialty → 422 `UNKNOWN_SPECIALTY`;
  - PATCH the display name or specialty → 200, and it shows in the list;
  - PATCH with an empty body → 400;
  - PATCH or GET an unknown id → 404 `DOCTOR_NOT_FOUND`;
  - list with `specialtyId` → only that specialty;
  - a patient → 403 on POST and PATCH.

### Implementation for User Story 3

- [X] T056 [P] [US3] Create `src/app/doctors/entities/specialty.entity.ts` and
  `src/app/doctors/entities/doctor.entity.ts`, holding the `data-model.md specialties` and
  `doctors` columns.
- [X] T057 [P] [US3] Create the DTOs in `src/app/doctors/dto/`:
  - `create-specialty.request.dto.ts` (`data-model.md specialties.name`);
  - `specialty.response.dto.ts`;
  - `create-doctor.request.dto.ts`: email and password as in T042, `displayName` per
    `data-model.md doctors.display_name`, and `specialtyId` as a UUID;
  - `update-doctor.request.dto.ts`: at least one property, enforced by a class-level
    validator;
  - `doctor.response.dto.ts`;
  - `list-doctors.query.dto.ts`: extends `PageQueryDto`, with an optional UUID `specialtyId`.
- [X] T058 [US3] Create `src/app/doctors/repositories/specialties.repository.ts`, with `insert`
  and a keyset `list` ordered by `(name, id)`, and
  `src/app/doctors/repositories/doctors.repository.ts`, with these methods:
  - `insert` (with slug);
  - `update`;
  - `findById`, joined to its specialty;
  - `existsById`, using `EXISTS`;
  - `findSlugsWithPrefix(base)`;
  - a keyset `list` ordered by `(display_name, user_id)` with an optional `specialty_id`
    filter, served by `idx_doctors_specialty_id_display_name_user_id`.

  Every query uses explicit columns and one query per call.
- [X] T059 [US3] Implement `src/app/doctors/services/specialties.service.ts` and
  `src/app/doctors/services/doctors.service.ts`. `create` runs in one
  `DatabaseService.transaction`: `UsersService.create(…, trx)` → slug → insert. It maps
  `fk_doctors_specialty_id` and catches `uq_users_email` (research B11). Add `existsById`,
  which US5 uses. Make T052 and T053 pass.
- [X] T060 [US3] Create `src/app/doctors/controllers/specialties.controller.ts`
  (`GET /specialties` for any role, `POST /specialties` for admin) and
  `src/app/doctors/controllers/doctors.controller.ts` (`GET /doctors`,
  `GET /doctors/:doctorId` for any role; `POST /doctors`, `PATCH /doctors/:doctorId` for
  admin). Use `ParseUUIDPipe` on path ids. Create `src/app/doctors/doctors.module.ts`, which
  imports `UsersModule` and exports `DoctorsService`, and register it in `src/app.module.ts`.
  Make T054 and T055 pass.

**Checkpoint**: doctors exist and can be browsed. US3 is testable without slots.

---

## Phase 6: User Story 4 - Doctors manage their availability (Priority: P1)

**Goal**: doctors create, list and delete their own slots. Overlap is blocked by the database,
and booked slots can't be deleted (FR-017 to FR-020).

**Independent Test**:

- create a slot → 201;
- an overlapping slot → 409 `SLOT_OVERLAP`;
- a touching slot → 201;
- delete a free slot → 204;
- delete a booked slot → 409;
- another doctor's slot → 404.

### Tests for User Story 4 ⚠️

- [X] T061 [P] [US4] Unit tests in `src/app/slots/services/slots.service.spec.ts`, with a frozen
  `Clock` and a mocked repository:
  - `create` with a start ≤ now → `SLOT_IN_PAST` 422 with field `startsAt`;
  - the exclusion violation `ex_slots_doctor_id_period` → `SLOT_OVERLAP` 409;
  - `delete`: the lock row is missing → `SLOT_NOT_FOUND`;
  - an active appointment exists → `SLOT_HAS_ACTIVE_BOOKING`;
  - otherwise it soft-deletes inside the same transaction, in the order lock → `EXISTS` →
    update.
- [X] T062 [P] [US4] Unit tests for the cross-field validators in
  `src/lib/validation/period.validators.spec.ts`: `endsAt > startsAt`, a duration between
  `SLOT_MIN_DURATION` and `SLOT_MAX_DURATION`, and a missing offset rejected.
- [X] T063 [P] [US4] Integration tests in `test/integration/slots.e2e-spec.ts`, covering US4
  scenarios 1–6:
  - create → 201;
  - partial overlap → 409 `SLOT_OVERLAP`;
  - a touching slot → 201;
  - end before start, or a 4-minute or 9-hour duration → 400 naming the field;
  - a past start → 422 `SLOT_IN_PAST`;
  - **two parallel overlapping creates → exactly one 201**;
  - `GET /v1/slots` as the doctor → only their own, with `isBooked` and `appointmentId`;
  - as admin with `doctorId` → that doctor's slots;
  - delete a free slot → 204, and it is gone from the list;
  - delete a slot with an active appointment (factory) → 409 `SLOT_HAS_ACTIVE_BOOKING`;
  - delete a slot whose only appointment is cancelled → 204, and the appointment row still
    exists;
  - doctor X deletes doctor Y's slot → 404 `SLOT_NOT_FOUND`, with the slot unchanged;
  - a patient on POST, GET or DELETE → 403;
  - **deleting a slot at the same moment as a booking insert on it** (two raw transactions
    following research B1) → exactly one of {delete succeeds, booking succeeds}.

### Implementation for User Story 4

- [X] T064 [P] [US4] Create `src/lib/validation/period.validators.ts`, with the class-validator
  constraints `IsIsoWithOffset`, `IsAfterProperty(prop)`, `DurationBetween(prop, min, max)`
  and `MaxRangeFrom(prop, max)`, built on the `pkg/time` helpers. They make T062 pass.
- [X] T065 [P] [US4] Create `src/app/slots/entities/slot.entity.ts` (the `data-model.md slots`
  columns) and the DTOs in `src/app/slots/dto/`:
  - `create-slot.request.dto.ts`: `startsAt` and `endsAt` per `data-model.md slots.starts_at`
    and `slots.ends_at`, using the T064 validators for the duration rule;
  - `slot.response.dto.ts`;
  - `own-slot.response.dto.ts`;
  - `list-own-slots.query.dto.ts`: `from` and `to` (31-day max via `MaxRangeFrom`), an
    optional `doctorId`, and `PageQueryDto`.
- [X] T066 [US4] Create `src/app/slots/repositories/slots.repository.ts`, with these methods:
  - `insert`;
  - `lockLiveForUpdate(id, trx)`: `… WHERE id = ? AND deleted_at IS NULL FOR UPDATE`;
  - `hasActiveAppointment(id, trx)`: `EXISTS` on `appointments` with `status = 'active'`;
  - `softDelete(id, now, trx)`, setting `data-model.md slots.deleted_at`;
  - `existsOwned(id, doctorId)`, using `EXISTS`;
  - `listForDoctor`: a keyset on `(starts_at, id)`, with a `LEFT JOIN` to the active
    appointment that returns `appointment_id`.
- [X] T067 [US4] Implement `src/app/slots/services/slots.service.ts`:
  - `create`: the past check via `Clock`, and `ex_slots_doctor_id_period` mapped through
    `pg-error`;
  - `delete`: one transaction, lock → `EXISTS` as a separate statement → soft delete, with
    the research B1 rationale in a comment;
  - `listOwn`.

  Log `slot.deleted` with ids only. Make T061 pass.
- [X] T068 [US4] Create `src/app/slots/services/slot-ownership.resolver.ts`, which implements
  the resolver for `OwnedResource.SLOT` (a doctor owns it through `doctor_id`, code
  `SLOT_NOT_FOUND`) and registers itself in `onModuleInit`.
- [X] T069 [US4] Create `src/app/slots/controllers/slots.controller.ts`:
  - `POST /slots` (`@Roles(DOCTOR)`, `doctorId` taken from the principal);
  - `GET /slots` (`@Roles(DOCTOR, ADMIN)`). A doctor's own id is always ANDed into the
    filter: the controller builds the scope from `@CurrentPrincipal()`;
  - `DELETE /slots/:slotId` (`@Roles(DOCTOR)`, `@Owns(SLOT, 'slotId')`, 204).

  Create `src/app/slots/slots.module.ts`, which exports `SlotsService`, and register it in
  `src/app.module.ts`. Make T063 pass.

**Checkpoint**: doctors manage inventory. The slot overlap rule is proven under concurrency.

---

## Phase 7: User Story 5 - Anyone logged in can browse doctors and free slots (Priority: P1)

**Goal**: list a doctor's free slots in a range, and prove cursor pagination across lists
(FR-021, FR-031, FR-031a, FR-032).

**Independent Test**:

- `GET /v1/doctors?size=1000` returns at most 100 items, with `hasMore` and `nextCursor`;
- walking the cursors to the end gives no duplicates or gaps;
- a tampered cursor → 400 `INVALID_CURSOR`;
- free slots exclude booked, deleted and past slots.

### Tests for User Story 5 ⚠️

- [ ] T070 [P] [US5] Unit tests added to `src/app/slots/services/slots.service.spec.ts` for
  `listFree`:
  - an unknown doctor → `DOCTOR_NOT_FOUND` (via the `DoctorsService.existsById` mock);
  - the effective lower bound is `max(from, now)`;
  - the cursor's filter hash includes `doctorId`, `from` and `to`.
- [ ] T071 [P] [US5] Integration tests in `test/integration/free-slots.e2e-spec.ts`, covering
  US5 scenarios 4–7:
  - a doctor with free, booked (active), cancelled-booking, deleted and past slots → only the
    free ones plus the cancelled-booking one, ordered by `startsAt`;
  - `to <= from`, or a range of more than 31 days → 400 naming the parameter;
  - a missing offset → 400;
  - an unknown doctor → 404 `DOCTOR_NOT_FOUND`;
  - a range starting in the past → past slots omitted, and no error;
  - all three roles → 200.
- [ ] T072 [P] [US5] Integration tests in `test/integration/pagination.e2e-spec.ts`, covering
  quickstart §3 rows 9–10:
  - with 130 doctors, `size=1000` → 100 items, `page.size = 100`, `hasMore` true;
  - follow `nextCursor` to the end → 130 unique ids in order, and the last page has
    `nextCursor: null`;
  - insert a doctor that sorts before the cursor between pages → no duplicates or gaps after
    the cursor;
  - change one character of the cursor → 400 `INVALID_CURSOR` with `details[0].field = 'cursor'`;
  - reuse a cursor with a different `specialtyId` → 400 `INVALID_CURSOR`;
  - `size=0` → 400;
  - an unknown query field → 400 `VALIDATION_FAILED` naming it;
  - a cursor past the last item → an empty page with `nextCursor: null`.

### Implementation for User Story 5

- [ ] T073 [P] [US5] Create `src/app/slots/dto/free-slots.query.dto.ts` (`from` and `to` are
  required ISO strings with an offset, `to` must be after `from`, `MaxRangeFrom(from,
  FREE_SLOT_MAX_RANGE)`, plus `PageQueryDto`).
- [ ] T074 [US5] Add `listFree(doctorId, from, to, now, cursor, size)` to
  `src/app/slots/repositories/slots.repository.ts`. Implement exactly the "Free slots" query
  in data-model.md §8, with the keyset `(starts_at, id)`, `NOT EXISTS` on active appointments
  and `LIMIT size + 1`.
- [ ] T075 [US5] Add `listFree` to `src/app/slots/services/slots.service.ts`. It checks the
  doctor exists through `DoctorsService` (never its repository), clamps the lower bound with
  `Clock`, and encodes and decodes the cursor through `CursorCodec`. Import `DoctorsModule` in
  `src/app/slots/slots.module.ts`. Make T070 pass.
- [ ] T076 [US5] Create `src/app/slots/controllers/doctor-free-slots.controller.ts`
  (`GET /doctors/:doctorId/slots`, any role). Register it in `slots.module.ts`. Make T071 and
  T072 pass. Fix any list endpoint from US3 or US4 that T072 exposes.

**Checkpoint**: patients can find bookable slots. Pagination is proven app-wide.

---

## Phase 8: User Story 6 - Patients book a slot, never double-booked (Priority: P1)

**Goal**:

- book a free slot in one transaction (research B1);
- exactly one success under a 20-way race (FR-023);
- no overlapping appointments for one patient (FR-023a);
- idempotent retries (FR-027).

**Independent Test**: 20 parallel bookings by different patients of one slot → 1 × 201 and
19 × 409 `SLOT_ALREADY_BOOKED`, with one active row in the DB. The same patient booking two
overlapping slots in parallel → one 201 and one 409 `PATIENT_TIME_CONFLICT`.

### Tests for User Story 6 ⚠️

- [ ] T077 [P] [US6] Unit tests in `src/app/appointments/services/appointments.service.spec.ts`
  for `book`, with all collaborators mocked and a frozen `Clock`:
  - the call order is `UsersService.lockForUpdate` → `SlotsService.lockForBooking` →
    conflict `EXISTS` → insert (assert with `toHaveBeenCalledBefore`; research B1
    lock-order rule);
  - a missing slot → `SLOT_NOT_FOUND` 404;
  - a started slot → `SLOT_IN_PAST` 422 with field `slotId`;
  - a conflict → `PATIENT_TIME_CONFLICT` 409;
  - the unique violation `uq_appointments_slot_id_active` → `SLOT_ALREADY_BOOKED` 409;
  - any other DB error is rethrown.
- [ ] T078 [P] [US6] Unit tests in `src/lib/idempotency/idempotency.interceptor.spec.ts`, with a
  fake store:
  - no header → pass-through;
  - a malformed header → 400;
  - first call → stores `pending`, then the result;
  - a replay → same status and body, with `Idempotency-Replayed: true`;
  - pending → 409 `IDEMPOTENCY_REQUEST_IN_PROGRESS`;
  - a fingerprint mismatch → 422 `IDEMPOTENCY_KEY_MISMATCH`;
  - a 5xx deletes the key;
  - a 4xx is stored;
  - the key includes the user id.
- [ ] T079 [P] [US6] Integration tests in `test/integration/booking.e2e-spec.ts`, covering US6
  scenarios 1, 2, 4, 7 and 8:
  - book → 201 `AppointmentResponse` with the slot and doctor embedded;
  - an already booked slot → 409 `SLOT_ALREADY_BOOKED` with the envelope;
  - a past slot (factory with past times inserted directly) → 422 `SLOT_IN_PAST`;
  - a deleted or unknown slot → 404 `SLOT_NOT_FOUND`;
  - doctor or admin → 403;
  - an overlapping slot of another doctor → 409 `PATIENT_TIME_CONFLICT`;
  - a touching slot → 201;
  - an overlap only with a cancelled appointment → 201;
  - `GET /v1/appointments/:id`: owner patient 200, the slot's doctor 200, another patient 404
    `APPOINTMENT_NOT_FOUND`, admin 200.
- [ ] T080 [P] [US6] Integration tests in `test/integration/booking-concurrency.e2e-spec.ts`
  (SC-001, SC-002a):
  - 20 patients `Promise.all`-book one slot → exactly 1 × 201 and 19 × 409, and
    `SELECT count(*) … status = 'active'` = 1;
  - one patient books two overlapping slots of different doctors in parallel → one 201 and
    one 409 `PATIENT_TIME_CONFLICT`, and the patient has exactly one active row.

  Raise `DATABASE_POOL_MAX` to at least 20 for this suite through `createTestApp({ env })`.
- [ ] T081 [P] [US6] Integration tests in `test/integration/idempotency.e2e-spec.ts`, covering
  quickstart §3 row 14:
  - book twice with the same key → the same 201 body, the replay header, and one row;
  - the same key with a different `slotId` → 422 `IDEMPOTENCY_KEY_MISMATCH`;
  - 5 parallel requests with the same key → one created row, and the rest are either replays
    or 409 `IDEMPOTENCY_REQUEST_IN_PROGRESS`;
  - the same key used by a different patient → handled independently;
  - a stored 409 `SLOT_ALREADY_BOOKED` replays as 409.

### Implementation for User Story 6

- [ ] T082 [P] [US6] Create `src/app/appointments/entities/appointment-status.enum.ts` (the
  values of `data-model.md appointments.status`) and
  `src/app/appointments/entities/appointment.entity.ts` (the `data-model.md appointments`
  columns).
- [ ] T083 [P] [US6] Create the DTOs in `src/app/appointments/dto/`:
  - `slot-reference.request.dto.ts` (a UUID `slotId`);
  - `appointment.response.dto.ts`, with nested slot, doctor and specialty, and an optional
    `patient`, per [contracts/openapi.yaml](./contracts/openapi.yaml)
    `AppointmentResponse`;
  - a mapper `appointment-response.mapper.ts`, which includes `patient` only when told to.
- [ ] T084 [P] [US6] Create the idempotency infrastructure in `src/lib/idempotency/`:
  - `idempotency.store.ts`: Redis `SET NX PX` for pending, then store and replay, with a TTL
    from `config.idempotency`;
  - `idempotent.decorator.ts`;
  - `idempotency.interceptor.ts`: a fingerprint of method + route template + params +
    canonical body, keys from `CacheKeyBuilder`;
  - `idempotency.module.ts`.

  This follows research B8 and makes T078 pass.
- [ ] T085 [US6] Add `lockForBooking(slotId, trx)` to `src/app/slots/services/slots.service.ts`
  and `slots.repository.ts`. It runs `SELECT id, doctor_id, starts_at, ends_at FROM slots WHERE id = ? AND deleted_at IS NULL FOR SHARE`
  and returns `null` when missing. Add `lockForUpdate(userId, trx)` to
  `src/app/users/services/users.service.ts`, delegating to the repository from T027.
- [ ] T086 [US6] Create `src/app/appointments/repositories/appointments.repository.ts`, with
  these methods:
  - `insert(…, trx)`, with `newId()` and status active;
  - `patientHasConflict(patientId, startsAt, endsAt, excludeId | null, trx)`: the `EXISTS`
    from research B2;
  - `findDetailedById(id)`: one joined query (appointments → slots → doctors → specialties →
    users for the patient email), explicit columns;
  - `isVisibleTo(id, principal)`: `EXISTS` for patient ownership via `patient_id`, or doctor
    ownership via `slots.doctor_id`.
- [ ] T087 [US6] Implement `book(patientId, slotId)` in
  `src/app/appointments/services/appointments.service.ts`, in one `DatabaseService.transaction`
  following research B1 Book steps 1–5, with the lock order documented in a comment. Add
  `getById`. Log `appointment.booked` with ids only. Make T077 pass.
- [ ] T088 [US6] Create `src/app/appointments/services/appointment-ownership.resolver.ts`, which
  implements the `OwnedResource.APPOINTMENT` resolver with code `APPOINTMENT_NOT_FOUND`, using
  `isVisibleTo`.
- [ ] T089 [US6] Create `src/app/appointments/controllers/appointments.controller.ts`:
  - `POST /appointments` (`@Roles(PATIENT)`, `@Idempotent()`, 201);
  - `GET /appointments/:appointmentId` (all roles, `@Owns(APPOINTMENT, 'appointmentId')`).
    Include `patient` in the response for the doctor and admin roles.

  Create `src/app/appointments/appointments.module.ts`, importing `UsersModule`,
  `SlotsModule` and `IdempotencyModule`, and register it in `src/app.module.ts`. Make
  T079–T081 pass.

**Checkpoint**: the core promise holds. MVP booking loop = US1 + US3 + US4 + US5 + US6.

---

## Phase 9: User Story 7 - Patients cancel and reschedule atomically (Priority: P1)

**Goal**: cancel frees the slot. Reschedule cancels and books in one transaction, and rolls
back completely on any failure (FR-025, FR-026).

**Independent Test**:

- book A, then reschedule to B → A is free and B is booked;
- reschedule to a taken slot → 409, and the original is still active;
- cancel twice → 200, then 409.

### Tests for User Story 7 ⚠️

- [ ] T090 [P] [US7] Unit tests added to
  `src/app/appointments/services/appointments.service.spec.ts`:
  - **cancel**: not active → `APPOINTMENT_NOT_ACTIVE`; started → `APPOINTMENT_ALREADY_STARTED`;
    success sets status cancelled and `cancelled_at = now`.
  - **reschedule**:
    - the lock order is patient → appointment → slot;
    - the same slot → `RESCHEDULE_SAME_SLOT` 422;
    - the conflict check excludes the old appointment id;
    - a unique violation on insert → `SLOT_ALREADY_BOOKED`, and the transaction rejects, so it
      rolls back;
    - it returns `{ cancelled, booked }`.
- [ ] T091 [P] [US7] Integration tests in `test/integration/cancel-reschedule.e2e-spec.ts`,
  covering quickstart §3 rows 15–17 and US7 scenarios 1–7:
  - cancel → 200 cancelled, and the slot is back in the free list;
  - cancel again → 409 `APPOINTMENT_NOT_ACTIVE`;
  - cancel a started appointment (factory with a past slot) → 409
    `APPOINTMENT_ALREADY_STARTED`;
  - reschedule to a free slot → 200 `{ cancelled, booked }`, the old slot is free and the new
    one is booked;
  - reschedule to a taken slot → 409 `SLOT_ALREADY_BOOKED`, and `GET` on the original shows it
    `active` and unchanged;
  - reschedule into an overlap with the patient's other appointment B → 409
    `PATIENT_TIME_CONFLICT`, original active;
  - reschedule into an overlap only with itself → 200;
  - the same slot → 422 `RESCHEDULE_SAME_SLOT`;
  - **two patients reschedule to the same free slot in parallel** → one 200, one 409, and the
    loser's original is still active;
  - cancel and reschedule repeated with the same `Idempotency-Key` → replayed, with no further
    change;
  - another patient → 404;
  - doctor or admin → 403.

### Implementation for User Story 7

- [ ] T092 [US7] Add these methods to
  `src/app/appointments/repositories/appointments.repository.ts`:
  - `lockForChange(id, trx)`: `SELECT a.id, a.status, a.patient_id, a.slot_id, s.starts_at, s.ends_at FROM appointments a JOIN slots s ON s.id = a.slot_id WHERE a.id = ? FOR UPDATE OF a`;
  - `markCancelled(id, now, trx)`, setting `data-model.md appointments.status` and
    `appointments.cancelled_at` together to satisfy the status/`cancelled_at` check.
- [ ] T093 [US7] Implement `cancel` and `reschedule` in
  `src/app/appointments/services/appointments.service.ts`, following research B1 Cancel and
  Reschedule steps 1–6, each in one transaction. Reuse the private helpers from `book`
  (slot-lock check, conflict check, insert with unique-violation mapping). Log
  `appointment.cancelled` and `appointment.rescheduled` with ids only. Make T090 pass.
- [ ] T094 [US7] Add `POST /appointments/:appointmentId/cancel` (200) and
  `POST /appointments/:appointmentId/reschedule` (200 `RescheduleResponse`) to
  `src/app/appointments/controllers/appointments.controller.ts`, both with
  `@Roles(PATIENT)`, `@Owns(APPOINTMENT, 'appointmentId')` and `@Idempotent()`. Create
  `src/app/appointments/dto/reschedule.response.dto.ts`. Make T091 pass.

**Checkpoint**: every P1 story is done. The full booking loop is atomic and race-free.

---

## Phase 10: User Story 8 - Each role sees the right list of appointments (Priority: P2)

**Goal**: one list endpoint scoped by role, with details embedded in a single query, status
and date filters, and admin filters (FR-028).

**Independent Test**: create bookings for two patients across two doctors. Each patient, each
doctor and the admin sees exactly the expected set, with doctor, specialty and slot details.

### Tests for User Story 8 ⚠️

- [ ] T095 [P] [US8] Unit tests in `src/lib/auth/decorators/appointment-scope.decorator.spec.ts`
  (patient → `{ patientId }`, doctor → `{ doctorId }`, admin → `{}`), plus `list` tests in
  `src/app/appointments/services/appointments.service.spec.ts`: the scope is ANDed with the
  query filters, and the sort direction is passed to the keyset.
- [ ] T096 [P] [US8] Integration tests in `test/integration/appointments-list.e2e-spec.ts`,
  covering quickstart §3 row 19 and US8 scenarios 1–4:
  - each patient sees only their own appointments;
  - each doctor sees only appointments on their slots, including `patient`;
  - admin sees all, and can filter by `doctorId`, `patientId`, `status`, `from` and `to`;
  - a patient passing another `patientId` gets an empty page, not 403;
  - `sort=-startsAt` reverses the order;
  - an invalid `sort` → 400;
  - cursor paging across 45 appointments has no gaps;
  - the patient response has no `patient` field.

### Implementation for User Story 8

- [ ] T097 [P] [US8] Create `src/lib/auth/decorators/appointment-scope.decorator.ts`, a param
  decorator that maps `req.principal` to an `AppointmentScope` class (research B10), and
  `src/app/appointments/dto/list-appointments.query.dto.ts`:
  - `status` (enum per `data-model.md appointments.status`);
  - `from` and `to` (offset required, filter on slot start);
  - `doctorId` and `patientId` (UUIDs);
  - `sort` from the allowlist {`startsAt`, `-startsAt`};
  - `PageQueryDto`.
- [ ] T098 [US8] Add `list(scope, query, cursor, size, direction)` to
  `src/app/appointments/repositories/appointments.repository.ts`. Implement the "Patient's
  appointments" query in data-model.md §8, generalized: optional `patient_id` / `doctor_id`
  (`s.doctor_id`) / status / range predicates, a keyset on `(s.starts_at, a.id)` in either
  direction, one query, explicit columns, and the patient email joined only when requested.
- [ ] T099 [US8] Add `list` to `src/app/appointments/services/appointments.service.ts` (filter
  allowlist via `pkg/filtering`, cursor via `CursorCodec`) and
  `GET /appointments` (all roles, `@AppointmentScope()`) to
  `src/app/appointments/controllers/appointments.controller.ts`. Make T095 and T096 pass.

**Checkpoint**: all user-facing behavior is complete.

---

## Phase 11: User Story 9 - Engineers can trust and evolve the schema (Priority: P2)

**Goal**: the slug zero-downtime change is finished (steps 2 and 3), the reference volume is
reproducible, and query plans are captured before and after the read-path indexes (FR-040,
FR-041, FR-043, SC-007).

**Independent Test**:

- migrations up → down → up on an empty DB;
- with doctors that have null slugs, migration 5 refuses to run; after the backfill job it
  succeeds;
- `db:explain` at migration 2 and at latest shows a seq scan or bitmap scan before, and
  `Index Scan using idx_slots_doctor_id_starts_at_id` after.

### Tests for User Story 9 ⚠️

- [ ] T100 [P] [US9] Integration test in `test/migrations/slug-backfill.e2e-spec.ts`:
  1. Migrate `--to 20261221000400`.
  2. Insert 1,200 doctors with null slugs, including duplicate display names and names with
     accents.
  3. Assert migration 5 fails with its precheck message and leaves no partial objects.
  4. Run the backfill job function.
  5. Assert there are no nulls, the slugs are unique and match `chk_doctors_slug_format`, and
     the duplicates got `-2` / `-3`.
  6. Run migration 5 → it succeeds and `uq_doctors_slug` exists.
  7. Run the job again → it is a no-op (idempotent).

### Implementation for User Story 9

- [ ] T101 [US9] Create `src/jobs/backfill-doctor-slugs.ts`. Export
  `backfillDoctorSlugs(knex, logger)` for tests, plus a CLI `main` that loads config through
  `loadConfigOrExit`. It runs keyset batches of `SLUG_BACKFILL_BATCH_SIZE` over
  `WHERE slug IS NULL ORDER BY user_id`, with one short transaction per batch, using
  `slugify`/`nextAvailableSlug` against slugs already taken. It logs progress per batch
  (research B11 step 2).
- [ ] T102 [US9] Create `migrations/20261221000500_enforce_doctors_slug.ts` with
  `export const config = { transaction: false }`. Confirm `CompiledMigrationSource` passes
  `config` through; if it doesn't, extend `src/lib/database/migrations.ts`.
  - `up`:
    1. Precheck nulls, and throw a clear message if any exist.
    2. `CREATE UNIQUE INDEX CONCURRENTLY IF NOT EXISTS uq_doctors_slug`.
    3. Add the `NOT VALID` check, then `VALIDATE`.
    4. `SET NOT NULL`.
    5. Drop the check.
  - `down` reverses this (drops `NOT NULL` and the index).

  This is research B11 step 3, finishing `data-model.md doctors.slug`. Make T100 pass.
- [ ] T103 [P] [US9] Create `scripts/generate-volume.ts`, following research B13:
  - server-side `INSERT … SELECT generate_series` with parameterized counts: 200 doctors
    across 10 specialties, 20,000 patients sharing one precomputed hash, 2,500 30-minute
    slots per doctor starting 30 days in the past, and appointments on slot indexes
    `i % 5 IN (0, 2)` with patient `floor(n / 10)` and about 5% cancelled;
  - refuse to run when `NODE_ENV = production`;
  - finish with `ANALYZE`;
  - print the row counts.
- [ ] T104 [P] [US9] Create `scripts/explain-queries.ts`. It picks a fixed doctor and patient
  with deterministic ordering, runs `EXPLAIN (ANALYZE, BUFFERS, FORMAT TEXT)` on the two
  canonical queries in data-model.md §8 plus the doctor's appointment list, and prints each
  plan with a header naming the current latest migration.
- [ ] T105 [US9] Run quickstart §4 for real: rollback `--to 20261221000200` → generate volume
  → `db:explain` (before) → `migrate:latest` (with the backfill between migrations 4 and 5)
  → `db:explain` (after). Write `docs/query-plans.md` with:
  - both plans and their timings for each query;
  - the ratio for SC-007. If it is under 10×, say so and explain why (for example, the
    exclusion constraint's GiST index already serves `doctor_id`) instead of hiding it;
  - three sentences per index on storage and write cost (sizes from
    `pg_relation_size`);
  - the two rejected indexes from research B12.
- [ ] T106 [P] [US9] Write `docs/schema-changes.md` (why the slug change takes three steps, the
  deploy order, lock levels per step, and how to roll back) and `docs/erd.md` (the Mermaid
  diagram and the 3NF table from data-model.md §1 and §4, including the B2 trade-off).

**Checkpoint**: schema evidence is complete and reproducible.

---

## Phase 12: Polish & Cross-Cutting Concerns

**Purpose**: the remaining FR-042, FR-044 and FR-045 deliverables, the performance evidence,
contract conformance and the final gates.

- [ ] T107 [P] Create `scripts/seed.ts`. It validates `SEED_ADMIN_EMAIL`,
  `SEED_ADMIN_PASSWORD` and `SEED_DOCTOR_PASSWORD` with a script-only Zod schema (no
  defaults). It upserts by email: one admin, three specialties, and three doctors with slugs.
  It creates two weeks of 30-minute weekday slots from 09:00 to 17:00 UTC starting tomorrow,
  skipping ones that already exist. It is idempotent (FR-042).
- [ ] T108 [P] Create `scripts/concurrent-booking.ts`:
  1. Insert 20 patients directly.
  2. Log each in through `API_BASE_URL`.
  3. Pick a free slot.
  4. Fire 20 parallel `fetch` POSTs to `/v1/appointments`.
  5. Print the counts per status and the active count for the slot from the DB.
  6. Exit 1 unless the result is 1 × 201, 19 × 409 and 1 active row (FR-044, SC-001).
- [ ] T109 [P] Create `scripts/bench-hot-paths.ts`. At the reference volume, it issues 500
  requests each to free slots, the patient's appointment list, book and cancel, with a
  concurrency of 10, then prints p50/p95/p99. Append the results to `docs/query-plans.md`
  under "Hot-path latency" (SC-005, SC-006).
- [ ] T110 [P] Write `docs/adr-001-sql-vs-nosql.md`:
  - why the relational model fits (FKs, exclusion and partial-unique constraints,
    transactions for booking);
  - one part a document or key-value store could suit: an append-only audit trail of booking
    events;
  - the idempotency and rate-limit data that already lives in Redis.
- [ ] T111 [P] Write `docs/adr-002-pagination.md`: cursor vs. offset, the maximum of 100, the
  envelope, signed and filter-bound cursors, and the trade-off of having no totals (research
  B7 and the spec clarification of 2026-12-20).
- [ ] T112 [P] Write `docs/api-styles.md`, comparing REST, GraphQL and gRPC for this API and
  saying when each would be chosen.
- [ ] T113 [P] Add an integration test in `test/integration/openapi-conformance.e2e-spec.ts`.
  It builds the Swagger document the app generates and asserts that every method + path and
  every `operationId` in [contracts/openapi.yaml](./contracts/openapi.yaml) exists. All 19
  operations must be present.
- [ ] T114 Update `README.md` with:
  - the new env vars and seed step;
  - the entity diagram (embedded from `docs/erd.md`);
  - curl examples for register → login → list doctors → free slots → book (SC-010);
  - links to every `docs/*.md`.
- [ ] T115 Update the CLAUDE.md "Commands" section with the scripts from T003, and add the
  booking and pagination conventions to the Rules section. Record the `ex_` constraint-prefix
  gap as a pending amendment note: run `/speckit-constitution` separately (plan.md
  Constitution Check).
- [ ] T116 Run the full gate locally: `npm run lint`, `npm run format:check`,
  `npm run typecheck`, `npm run test:all`, `npm run build`, and the migration CLI
  `latest → rollback --all → latest`. Confirm `.github/workflows/ci.yml` runs the same stages
  with the new env vars. Fix any failures.
- [ ] T117 Walk through quickstart.md §1–§3 against a running server (seed, then the curl
  scenarios), and run `npm run demo:concurrent-booking`. Record any mismatch between the
  quickstart and actual behavior, and fix the code or the doc.

---

## Dependencies & Execution Order

### Phase dependencies

- **Setup (Phase 1)**: none.
- **Foundational (Phase 2)**: depends on Setup. It **blocks all stories**.
- **US1 (Phase 3)**: Foundational only.
- **US2 (Phase 4)**: Foundational only. Its fixture tests use T034 tokens, not US1 login.
- **US3 (Phase 5)**: Foundational. It uses US2's `@Roles` from Phase 2, and doesn't need the
  ownership guard. Its doctor-login check needs US1.
- **US4 (Phase 6)**: Foundational plus US2 (`@Owns` on delete). It creates doctors through
  factories, so it doesn't strictly need US3.
- **US5 (Phase 7)**: US3 (`DoctorsService.existsById` and the doctor list for the pagination
  tests) and US4 (slot repository and module).
- **US6 (Phase 8)**: US2 (ownership), US4 (`SlotsService.lockForBooking` is added here), and
  the foundational `UsersService`.
- **US7 (Phase 9)**: US6 (shares the appointments service, repository and controller).
- **US8 (Phase 10)**: US6 (appointments module).
- **US9 (Phase 11)**: Foundational (migrations 1–4) and US3 (the slug writer). The volume and
  explain work (T103–T105) also needs US5's free-slots query to exist, so the plans match the
  shipped SQL.
- **Polish (Phase 12)**: all stories. T107 can start after US4, and T108 after US6.

### Story graph

```text
Setup → Foundational ─┬─ US1 ───────────────────────────────┐
                      ├─ US2 ─┬─ US4 ─┬─ US5                 │
                      │       │       └─ US6 ─┬─ US7         ├─ Polish
                      ├─ US3 ─┴───────────────┤  └─ US8      │
                      │                       └─ US9 ────────┘
```

### Within each story

- Tests first; they must fail before implementation starts.
- Entities and DTOs → repository → service → resolver → controller and module wiring.
- A story is complete when its checkpoint suites pass.

---

## Parallel Examples

### Foundational

```text
T005 constants · T006 error codes · T011 time · T012 crypto · T013 pagination · T014 allowlist ·
T015 slugify · T016 clock · T017 pg-error · T019 key builder · T031 redaction   (all [P])
then: T007→T008→T009→T010 (config chain) ‖ T022→T023→T024→T025→T026 (migrations) ‖ T027 users
then: T028→T029→T030 (tokens and guards) ‖ T032, T033, T034 (harness)
```

### User Story 1

```text
Tests together:    T035, T036, T037, T038, T039
Impl in parallel:  T040 repository · T041 hasher · T042 DTOs · T044 rate limit
Then:              T043 service → T045 controller → T046 module wiring
```

### User Story 6

```text
Tests together:    T077, T078, T079, T080, T081
Impl in parallel:  T082 entities · T083 DTOs and mapper · T084 idempotency
Then:              T085 slot/user locks → T086 repository → T087 book → T088 resolver → T089 controller
```

### Across stories (after Foundational, with multiple developers)

```text
Dev A: US1 → US3 → US5
Dev B: US2 → US4 → US6 → US7 → US8
Dev C: (after US3) US9 slug job and migration 5; Polish docs T110–T112 at any time
```

---

## Implementation Strategy

### MVP first

1. Phases 1–2: Setup and Foundational, with migrations up/down/up green.
2. US1: auth. The first demo is "register and log in".
3. US2, US3, US4, US5: access control, doctors, slots and browsing.
4. **US6: booking. Stop and validate**: run the 20-way concurrency suite and
   `demo:concurrent-booking`. This is the product's core promise and the MVP cut line.

### Incremental delivery

- **Then US7**: cancel and reschedule. This completes the P1 scope and is the release
  candidate.
- **Then US8**: role-scoped lists.
- **Then US9**: schema evidence.
- **Then Polish**: docs, benchmark and conformance.

Each checkpoint leaves every earlier suite green. If an earlier suite breaks, fix it before
moving on.

### Notes

- Commit after each task or logical group, using Conventional Commits.
- Every task that changes env, structure or commands updates `.env.example`, CI and CLAUDE.md
  in the same change (Constitution governance, 001 configuration change rules).
- If research's early-verification items fail, apply the documented fallback and record it in
  research.md:
  - **argon2** (T001): switch to `@node-rs/argon2`.
  - **Constraint names in pg errors** (T017/T026): fix the mapping before US3.
  - **The `SET NOT NULL` scan** (T102): use Postgres 18's `NOT NULL … NOT VALID`.
