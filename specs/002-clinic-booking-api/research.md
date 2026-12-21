# Phase 0 Research: Clinic Booking API

**Feature**: [spec.md](./spec.md) | **Plan**: [plan.md](./plan.md) | **Date**: 2026-12-20

The runtime, framework, test runner, logger, error envelope, config loader and migration CLI are
already decided in [001 research](../001-project-foundation/research.md) (R1–R13) and are not
revisited. This file covers only the decisions this feature adds. Decision ids continue the
001 numbering (B1, B2, … for "booking") to avoid confusion.

## B1. Concurrency model for booking, cancel, reschedule and slot deletion

- **Decision**: Postgres `READ COMMITTED` (the default), with explicit row locks plus database
  constraints as the final authority. Every write flow is one Knex transaction.

  | Flow | Steps inside one transaction |
  | --- | --- |
  | Book | 1. `SELECT … FROM users WHERE id = :patient FOR NO KEY UPDATE` (serializes one patient's bookings). 2. `SELECT … FROM slots WHERE id = :slot AND deleted_at IS NULL FOR SHARE` (missing → 404). 3. Start not in the future → 422. 4. `EXISTS` patient time conflict → 409. 5. `INSERT` appointment. A `unique_violation` on `uq_appointments_slot_id_active` → 409 `SLOT_ALREADY_BOOKED`. |
  | Cancel | 1. `SELECT … FROM appointments JOIN slots … WHERE a.id = :id FOR UPDATE OF a`. 2. Not active → 409. Slot started → 409. 3. `UPDATE` status and `cancelled_at`. |
  | Reschedule | 1. Lock the patient row as in Book. 2. Lock the old appointment as in Cancel and check it. 3. Lock the target slot `FOR SHARE` and check it as in Book. 4. Patient time-conflict `EXISTS`, excluding the old appointment. 5. `UPDATE` old → cancelled. 6. `INSERT` new. A unique violation rolls back everything → 409 and the old appointment stays active. |
  | Delete slot | 1. `SELECT … FROM slots WHERE id = :slot AND deleted_at IS NULL FOR UPDATE`. 2. A new statement checks `EXISTS` active appointment → 409. 3. `UPDATE slots SET deleted_at = now()`. |

- **Why this is race-free**:
  - **Two bookings of one slot:** both take `FOR SHARE`, which don't conflict, so both insert.
    The partial unique index lets exactly one commit. The other gets `23505` → 409. This is
    the acceptance test with 20 parallel requests.
  - **Booking vs. deletion:** `FOR SHARE` and `FOR UPDATE` conflict. If deletion runs first,
    the booking's `FOR SHARE` waits, then re-evaluates `deleted_at IS NULL` on the new row
    version, finds no row and returns 404. If booking runs first, deletion waits, and its
    *next* statement takes a new snapshot under `READ COMMITTED`, sees the active appointment
    and returns 409. That is why the deletion check is a separate statement after the lock,
    not a subquery inside the `UPDATE`.
  - **Same patient, two overlapping slots at once:** both lock the same `users` row, so they
    run one after the other. The second one's `EXISTS` (a new snapshot) sees the first
    appointment → 409.
  - **Deadlocks:** every flow takes locks in the order patient row → appointment row → slot
    row, and deletion only ever locks one slot row, so no cycle is possible.
- **Why `FOR NO KEY UPDATE` on `users`**: it conflicts with itself, but not with the
  `FOR KEY SHARE` lock that foreign-key checks take. Unrelated inserts that reference the user
  (refresh tokens, for example) are therefore not blocked.
- **Alternatives considered**:
  - `SERIALIZABLE` isolation: correct, but every flow needs a retry loop, and under the
    20-way burst most attempts abort and retry, which hurts p95.
  - `SELECT … FOR UPDATE` on the slot for booking: also correct, but it queues all 20
    bookings one after another, when the unique index already settles the race.
  - Advisory locks keyed by patient id: equivalent, but less visible than a row lock and
    require a hashing convention.

## B2. Enforcing "no overlapping appointments for one patient" (FR-023a)

- **Decision**: application rule, made race-free by the per-patient row lock in B1, plus an
  `EXISTS` query:
  `a.patient_id = :p AND a.status = 'active' AND a.id <> :exclude AND s.starts_at < :newEnd AND s.ends_at > :newStart`.
  Half-open intervals mean touching slots don't conflict.
- **Rationale**: slot times are a fact about the slot. Copying them onto `appointments` so an
  exclusion constraint could check them would store the same fact twice. FR-036 (third normal
  form) forbids that, and the copies could drift if slots ever became editable. The spec
  deliberately requires this rule to be concurrency-safe, but not enforced by the data store,
  unlike FR-018 and FR-023.
- **Alternatives considered**:
  - Copying `starts_at`/`ends_at` onto `appointments`, kept consistent with a composite FK
    `(slot_id, starts_at, ends_at) → slots(id, starts_at, ends_at)`, plus
    `EXCLUDE USING gist (patient_id WITH =, tstzrange(starts_at, ends_at) WITH &&) WHERE (status = 'active')`.
    This is declarative and strong, but it is a transitive dependency (a 3NF violation) and
    makes the appointments table wider. It is recorded as the upgrade path if the rule ever
    has to hold for writers that bypass the service.
  - Trigger-based check: hidden logic, and it still needs locking to be race-free.

## B3. Doctor slot overlap (FR-018)

- **Decision**: `CREATE EXTENSION IF NOT EXISTS btree_gist`, then
  `CONSTRAINT ex_slots_doctor_id_period EXCLUDE USING gist (doctor_id WITH =, tstzrange(starts_at, ends_at, '[)') WITH &&) WHERE (deleted_at IS NULL)`.
  The service maps `23P01` (`exclusion_violation`) to 409 `SLOT_OVERLAP`.
  Creation first locks the doctor row `FOR NO KEY UPDATE`: Postgres checks an exclusion
  constraint after inserting, so two simultaneous overlapping inserts could otherwise wait on
  each other and fail with `40P01` (`deadlock_detected`) instead of `23P01`.
- **Rationale**: the constraint guarantees no overlap even for writers that skip the lock, which
  is US4 scenario 6. `'[)'` lets back-to-back slots touch. The `WHERE` clause lets a doctor
  recreate a slot over one they deleted.
- **Naming**: the constitution lists `idx_`, `uq_`, `fk_` and `chk_` prefixes. Exclusion
  constraints are a kind it doesn't name, so they use `ex_<table>_<rule>`, following the same
  pattern. The plan's Constitution Check records this.
- **Alternatives considered**: an application check under a doctor-row lock. It works, but
  the constitution explicitly asks for exclusion constraints against slot overlap.

## B4. Primary keys

- **Decision**: `uuid` primary keys holding **UUIDv7** values. Repositories set them
  explicitly with Postgres 18's built-in `uuidv7()` through one helper
  (`DatabaseService.newId()` returns `knex.raw('uuidv7()')`). The column has no `DEFAULT`.
  `doctors` uses `user_id` as its primary key, a 1:1 with `users`, matching the reference
  model.
- **Rationale**:
  - UUIDv7 values are time-ordered, so B-tree inserts stay local like a sequence would.
  - The id doubles as a unique, monotonic tie-breaker for cursor pagination (B7).
  - Ids can't be guessed by counting, which complements the 404-for-non-owners rule.
  - Setting the value explicitly keeps the constitution's "no column defaults" rule.
- **Alternatives considered**:
  - `bigint GENERATED ALWAYS AS IDENTITY`: smaller, but ids can be enumerated and it is a
    disguised default.
  - UUIDv4 from `crypto.randomUUID()`: random inserts fragment the index, and the ids are
    useless as a sort tie-breaker.

## B5. Password hashing and login timing

- **Decision**: **argon2id** through the `argon2` package (prebuilt N-API binaries). Memory,
  time cost and parallelism come from config (`PASSWORD_HASH_*`; OWASP baseline
  m = 19 MiB, t = 2, p = 1).
  - At boot, `PasswordHasher` computes a **dummy hash** of a random string with the same
    parameters. Login for an unknown email verifies against it, so both paths cost one
    argon2 verify (FR-007).
  - Emails are trimmed and lower-cased before storage and lookup.
  - Passwords are 8–72 characters (spec FR-001). The 72 limit stays even though argon2 has
    no such cap, so the contract doesn't change if the algorithm does.
- **Alternatives considered**:
  - `bcrypt`: fine, but argon2id is OWASP's first choice and is memory-hard.
  - `bcryptjs` (pure JS): it blocks the event loop.

## B6. Access and refresh tokens

- **Decision**:
  - **Access token**: an HS256 JWT signed and verified with **`jose`** inside a DI class
    `AccessTokenService`. Claims are `sub` (user id), `role`, `iat` and `exp`. The secret and
    TTL come from config. Verification pins `algorithms: ['HS256']`.
  - **Refresh token**: 32 random bytes from `crypto.randomBytes`, sent to clients as
    base64url, and stored only as `sha256` (32-byte `bytea`) in `refresh_tokens` with
    `expires_at` and `revoked_at`.
  - **Rotation** is one atomic statement:
    `UPDATE refresh_tokens SET revoked_at = now() WHERE token_hash = :h AND revoked_at IS NULL AND expires_at > now() RETURNING user_id`.
    No row → 401 `INVALID_REFRESH_TOKEN`. A row → a new pair is inserted in the same
    transaction. Two concurrent refreshes with one token can't both succeed.
  - **Logout** revokes by hash and always returns 204, whether or not the token was valid,
    so it reveals nothing.
  - A fast hash (sha256) is enough for refresh tokens because they are 256-bit random values,
    unlike passwords.
- **Alternatives considered**:
  - `@nestjs/jwt` (which wraps `jsonwebtoken`, a CJS package): it works, but `jose` is ESM,
    has no dependencies and has strict algorithm handling. The DI requirement is met by the
    wrapper class.
  - Passport strategies: more abstraction than one bearer-token guard needs.
  - Token families with reuse detection (revoke the whole family on replay): stronger, but
    not required by the spec. It is listed as a follow-up.

## B7. Cursor pagination (FR-031, FR-031a)

- **Decision**:
  - **Request**: `size` (integer ≥ 1; values above 100 are clamped to 100; default 20) and an
    optional `cursor`.
  - **Response envelope**: `{ data: T[], page: { size, hasMore, nextCursor } }`.
    `nextCursor` is `null` on the last page.
  - **Keyset**: every list sorts by `(sortKey, id)`. The next page uses a row-value comparison
    `(sortKey, id) > (:k, :id)` (or `<` for descending). The query fetches `size + 1` rows to
    compute `hasMore`.
  - **Cursor format**: base64url of `payload.signature`. The payload is JSON
    `{ k: lastSortValue, id: lastId, f: sha256(canonical filters + sort) }`. The signature is
    HMAC-SHA256 with `CURSOR_SIGNING_SECRET`. A bad signature, a parse failure or a filter
    hash mismatch → 400 `INVALID_CURSOR` with `details[0].field = 'cursor'`.
  - **Shared helpers**:
    - `src/pkg/pagination/` holds the pure parts: size clamping, cursor encode and decode,
      and building the keyset predicate.
    - `src/lib/pagination/CursorCodec` is the DI wrapper that holds the secret.
    - `src/pkg/filtering/` has the allowlist helper that maps public filter and sort names to
      columns. Unknown names → 400 `VALIDATION_FAILED`.
- **Rationale**:
  - Keyset paging stays O(page) at 500k slots, while OFFSET gets slower page by page.
  - Results are stable while rows are inserted.
  - Signing the cursor stops clients from forging positions or swapping filters under a
    cursor.
  - The parameter is still called `size`, so the reference test `?size=1000` applies.
- **Alternatives considered**:
  - An unsigned base64 cursor: tamper-evidence is a spec requirement.
  - Returning totals: `COUNT(*)` on every request costs exactly what keyset paging saves, so
    the clarified spec drops it.

## B8. Idempotency (FR-027)

- **Decision**: an `IdempotencyInterceptor` applied with `@Idempotent()` to book, cancel and
  reschedule. It is backed by the cache Redis.
  - The `Idempotency-Key` header is optional. When present it must match
    `^[A-Za-z0-9_-]{8,128}$`, otherwise 400 `VALIDATION_FAILED`.
  - The Redis key comes from the shared key builder: `idem:{userId}:{routeId}:{key}`.
  - The fingerprint is `sha256(method + route template + path params + canonical JSON body)`.
  - The first request runs `SET key {state:'pending', fp} NX PX <lock ttl>`.
  - If a record exists:
    - `pending` → 409 `IDEMPOTENCY_REQUEST_IN_PROGRESS`;
    - fingerprint differs → 422 `IDEMPOTENCY_KEY_MISMATCH`;
    - otherwise the stored `{ status, body }` is replayed, with the header
      `Idempotency-Replayed: true`.
  - On completion, 2xx and 4xx results are stored with `IDEMPOTENCY_TTL_SECONDS`. On 5xx the
    key is deleted so the client can retry.
- **Rationale**:
  - Including the user id in the key stops a client from replaying another user's response.
  - Storing 4xx results makes a retried "slot already booked" answer stable.
  - Deleting on 5xx is the common pattern used by Stripe and others.
- **Lock TTL**: a code constant, `seconds(30)` from `pkg/time`. It is not a security
  parameter, so config isn't required.
- **Alternatives considered**: a Postgres idempotency table written inside the booking
  transaction. It is exactly-once across Redis loss, but it adds a write to the hot path and
  the constitution names Redis for idempotency.

## B9. Rate limiting (FR-008)

- **Decision**: a custom `RateLimitGuard` with a `@RateLimit(RateLimitPolicy.X)` decorator.
  - It uses a fixed-window counter in the cache Redis: one `MULTI` with `INCR` and
    `PEXPIRE … NX`.
  - Policies:
    - `LOGIN`: keyed by client IP and by normalized email, two counters, either one trips.
    - `REGISTER`: keyed by IP.
    - `REFRESH`: keyed by IP.
  - Limits come from `RATE_LIMIT_AUTH_MAX_ATTEMPTS` and `RATE_LIMIT_AUTH_WINDOW_SECONDS`.
  - Exceeding a limit → 429 `RATE_LIMITED` with a `Retry-After` header.
  - The client IP is `req.ip`. Express `trust proxy` is set from the new required config
    `TRUST_PROXY_HOPS` (0 locally), so `X-Forwarded-For` can't be spoofed when there is no
    proxy.
- **Rationale**: about 40 lines, no dependency, and it works across instances. The email key
  slows credential stuffing against one account from rotating IPs.
- **Alternatives considered**: `@nestjs/throttler` with a Redis storage adapter. That is two
  dependencies, and its per-route keying by email needs a custom tracker anyway.

## B10. Access control placement (Constitution IV)

- **Decision**: three guards in `src/lib/auth/guards/`, in this order:
  1. **`AuthGuard`** (global): verifies the bearer JWT and sets `req.principal = { userId, role }`.
     `@Public()` skips it.
  2. **`RolesGuard`** (global): reads `@Roles(...)`. **Deny by default**: a non-public route
     without `@Roles` → 403. A unit test lists every route and asserts each one has
     `@Public` or `@Roles`.
  3. **`OwnershipGuard`** (per route): `@Owns(OwnedResource.APPOINTMENT | OwnedResource.SLOT, 'paramName')`.
     It resolves the owner through an `OwnershipResolver` registry. Each feature module
     registers a resolver class that calls its own service's `EXISTS` query.
     - Appointment: a patient owns it through `patient_id`, a doctor through the slot's
       `doctor_id`.
     - Slot: a doctor owns it through `doctor_id`.
     - Admins bypass ownership.
     - A non-owner gets the same 404 code as a missing id.
- **List scoping** (FR-028): an `@AppointmentScope()` parameter decorator turns the principal
  into a filter (`{ patientId }`, `{ doctorId }` or none) that the controller passes to the
  service. The service only applies filters and makes no access decision. Admin-only filters
  (`doctorId`, `patientId`) are combined with the scope using AND, so a patient using them
  only narrows their own results.
- **Alternatives considered**: checks inside services. The constitution forbids that.

## B11. Zero-downtime slug change (FR-041)

- **Decision**: three migrations and one background job.
  1. Migration `add_doctors_slug`: `ALTER TABLE doctors ADD COLUMN slug varchar(120) NULL`.
     This only changes the catalog, so the lock is instant. From this release on, the app
     writes a slug for new doctors.
  2. **Backfill job** `npm run job:backfill-doctor-slugs`: a standalone, idempotent CLI job
     outside the migration. It loops over `WHERE slug IS NULL ORDER BY user_id LIMIT 500` in
     keyset batches, with one short transaction per batch. It computes `slugify(display_name)`
     and appends `-2`, `-3`, … on collision.
  3. Migration `enforce_doctors_slug` (with `config.transaction = false`):
     1. Precheck: fail if any slug `IS NULL`.
     2. `CREATE UNIQUE INDEX CONCURRENTLY uq_doctors_slug ON doctors (slug)`.
     3. `ALTER TABLE doctors ADD CONSTRAINT chk_doctors_slug_not_null CHECK (slug IS NOT NULL) NOT VALID`.
     4. `VALIDATE CONSTRAINT` (takes only a SHARE UPDATE EXCLUSIVE lock).
     5. `ALTER COLUMN slug SET NOT NULL` (Postgres uses the validated check and skips the
        table scan).
     6. Drop the redundant check.
  - The `down` migrations reverse each step.
- **Why three steps** (for the docs): one step would rewrite or scan the whole table while
  holding an ACCESS EXCLUSIVE lock, and old app versions would fail inserts that omit the new
  required column during a rolling deploy.
- **Background job vs. BullMQ**: the constitution says backfills run "as background jobs, not
  inside migrations". A one-shot CLI job meets that and stays out of the request path.
  Standing up a BullMQ worker for a one-off would add code with no benefit (Complexity
  Tracking).
- **Alternatives considered**: deriving the slug in a generated column. Rejected because
  collision suffixes need state that a generated expression can't have.

## B12. Indexes and the query-plan method (FR-040)

- **Decision**: the indexes needed for integrity ship with the tables in migration 2: the
  partial unique index on active appointments and the exclusion constraint's GiST index.
  The **read-path indexes come in a separate migration (3)**, so `docs/query-plans.md` can
  capture `EXPLAIN (ANALYZE, BUFFERS)` before and after at the reference volume. Both
  migrations ship in the same release, so no deployed version runs without FK indexes.

  | Index | Serves |
  | --- | --- |
  | `idx_slots_doctor_id_starts_at_id (doctor_id, starts_at, id)` | Free slots (equality on doctor, range on start, keyset order) and the doctor's own slots. Also the FK index for `slots.doctor_id`. |
  | `idx_appointments_patient_id_status (patient_id, status)` | The patient's appointment list and the patient time-conflict `EXISTS`. Also the FK index for `appointments.patient_id`. |
  | `idx_appointments_slot_id (slot_id)` | The doctor's and admin's appointment lists (slots → appointments join, all statuses) and the FK index for `slot_id`. |
  | `uq_appointments_slot_id_active (slot_id) WHERE status = 'active'` | The double-booking rule and the `NOT EXISTS` anti-join in free slots. Migration 2. |
  | `idx_doctors_specialty_id_display_name_user_id` | Doctor list by specialty in keyset order. Also the FK index. |
  | `idx_refresh_tokens_user_id` | FK index (migration 1). |
  | `uq_refresh_tokens_token_hash`, `uq_users_email`, `uq_specialties_name_lower` | Lookups and uniqueness (migrations 1 and 2). |

- **Considered and rejected** (written up in `docs/query-plans.md`):
  - A partial index `slots (doctor_id, starts_at) WHERE deleted_at IS NULL`. It is slightly
    smaller, but it can't serve as the FK index, and the full index is needed anyway.
    Soft-deleted rows are rare, so the extra heap filter costs almost nothing.
  - A global `idx_slots_starts_at` for the admin's unfiltered "all appointments by start
    time" list. Admin reads are rare. The plan is captured, and the index is added in a
    follow-up migration only if it misses the SC-005 budget.
- **Method**: `npm run db:generate-volume` (B13). Then `npm run db:explain`, which runs the two
  canonical queries with fixed parameters and prints the `EXPLAIN (ANALYZE, BUFFERS, FORMAT TEXT)`
  output. Run it at migration 2 (`migrate:up --to 2`), then at latest, and paste both outputs
  into the doc.

## B13. Seed, volume and concurrency scripts

- **Decision**: TypeScript scripts under `scripts/`, compiled with the app and run with
  `node dist/scripts/<name>.js`. They reuse the Zod config loader and `DatabaseService`.
  - **`db:seed`**: one admin, three doctors in three specialties, and two weeks of 30-minute
    weekday slots from 09:00 to 17:00 UTC. It is idempotent (upsert by email). The admin
    password comes from `SEED_ADMIN_PASSWORD`, validated by a *script-only* schema, so the app
    never requires it.
  - **`db:generate-volume`**: server-side `INSERT … SELECT generate_series(...)` with
    parameterized counts:
    - 200 doctors, 20,000 patients sharing one precomputed hash, and 500,000 slots
      (2,500 per doctor, 30 minutes each);
    - 200,000 appointments: for each doctor, the slots whose index `i` satisfies
      `i % 5 IN (0, 2)` (1,000 of the 2,500). Appointment number `n` goes to patient
      `floor(n / 10)`, so each patient's 10 appointments are slots of one doctor and never
      overlap (FR-023a holds for the data). About 5% are cancelled;
    - finishes with `ANALYZE`.
  - **`demo:concurrent-booking`**:
    1. Inserts 20 patients directly into the DB, which avoids the registration rate limit.
    2. Logs each in through the API. Login rate limits are per email, so they don't trip.
    3. Picks a free slot and fires 20 parallel `POST /v1/appointments` with `fetch`.
    4. Prints counts by status and the active-appointment count from the DB.
    5. Exits non-zero unless the result is 1 × 201 and 19 × 409.
  - **`bench:hot-paths`**: at the reference volume, issues 500 requests to free slots, the
    patient's appointment list, book and cancel, and prints p50/p95/p99. This is the evidence
    for SC-005 and SC-006, recorded in `docs/query-plans.md`.
- **Rationale**: generating rows on the server inserts 700k rows in seconds. A deterministic
  layout keeps the query plans reproducible.

## B14. Time handling

- **Decision**: extend `src/pkg/time` with `addMinutes`, `addDays`, `durationBetween`, a
  `periodsOverlap(aStart, aEnd, bStart, bEnd)` predicate (half-open) and `parseIsoUtc`.
  - The API accepts ISO-8601 with an offset or `Z` and rejects local times without an offset
    (`@IsISO8601({ strict: true })` plus a `requireOffset` check).
  - Responses are always `Z` UTC.
  - "Now" in services comes from an injectable `Clock` (a DI class wrapping `nowUtc()`), so
    unit tests can freeze time.
  - In SQL, "future" comparisons use a `:now` parameter bound from the same clock, so the
    application and the database agree on the boundary.
- **Alternatives considered**: date-fns or Luxon. Only UTC arithmetic is needed, so no library
  is.

## B15. Validation split

- **Decision**:
  - DTO checks (400 `VALIDATION_FAILED` with field details) cover shape and cross-field rules
    that don't depend on time:
    - `endsAt > startsAt`;
    - slot duration between 5 minutes and 8 hours;
    - free-slot range `to > from` and at most 31 days;
    - email format, password length, page `size ≥ 1`.
  - Service checks that depend on time or state return 422 with a stable code and
    `details[].field`:
    - `SLOT_IN_PAST` (field `startsAt` or `slotId`);
    - `UNKNOWN_SPECIALTY` (field `specialtyId`);
    - `RESCHEDULE_SAME_SLOT` (field `slotId`).
  - The duration and `ends_at > starts_at` rules are also enforced by `CHECK` constraints in
    the database (FR-038).
- **Rationale**: FR-035 allows 400 or 422. Keeping DTO validation pure makes it unit-testable
  without a clock.

## Resolved unknowns

Every Technical Context item in [plan.md](./plan.md) is resolved. Three items need early
verification during implementation, each with a fallback:

1. **The `argon2` prebuilt binary on Node 24, Windows and Linux CI.** Fallback: `@node-rs/argon2`.
2. **`ALTER COLUMN SET NOT NULL` skipping the scan when a validated check exists**, confirmed
   with an `EXPLAIN`-free timing test on the volume dataset. Fallback: Postgres 18's
   `NOT NULL … NOT VALID` constraint syntax.
3. **`23505`/`23P01` reaching the service as Knex/pg errors with `constraint` names**, so they
   can be mapped by name. This is covered by the double-booking and slot-overlap integration
   tests.
