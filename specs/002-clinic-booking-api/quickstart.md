# Quickstart: Validating the Clinic Booking API

**Feature**: [spec.md](./spec.md) | **Contracts**: [contracts/](./contracts/) | **Data model**: [data-model.md](./data-model.md)

This guide proves the feature works from end to end. Base setup (Node 24, Docker, `.env`,
`docker compose up -d`) is the same as
[001 quickstart](../001-project-foundation/quickstart.md). This feature only adds the variables
in [contracts/configuration.md](./contracts/configuration.md).

## 1. Prepare

```bash
cp .env.example .env            # then set the new AUTH_*, PASSWORD_HASH_*, CURSOR_SIGNING_SECRET, SEED_* values
docker compose up -d            # postgres:18 + redis:8
npm ci && npm run build
npm run migrate:latest          # applies migrations 1-5 (data-model.md section 7)
npm run db:seed                 # 1 admin, 3 doctors, two weeks of slots
npm run start:prod
```

**Expected**: `npm run migrate:status` lists all 5 new migrations as applied, and
`GET /health/ready` returns 200.

## 2. Automated gates (the definition of done)

| Command | Proves |
| --- | --- |
| `npm run lint && npm run typecheck` | Constitution I (no `any`, no `console`) |
| `npm test` | Unit tests: overlap predicate, cursor codec and size clamping, filter allowlist, token expiry, role guard deny-by-default, booking/cancel/reschedule rules with a frozen `Clock` (FR-046) |
| `npm run test:integration` | Every endpoint against real Postgres and Redis containers, the scenarios in section 3, and migration up → down → up (FR-047) |
| `npm run test:all` | Both suites with one command, with the database reset between tests (FR-048, SC-009) |

## 3. Scenario checklist (each one is an integration test, and can also be run by hand with curl)

Use `$API=http://localhost:3000/v1`. Payload shapes are in
[contracts/endpoints.md](./contracts/endpoints.md).

| # | Scenario | Expected |
| --- | --- | --- |
| 1 | Register a patient, then log in | 201 without a password field. 200 with an access token whose `sub` is the user id, `role` is `patient` and lifetime is `exp - iat = 900` |
| 2 | Log in with a wrong password, then with an unknown email | Both 401 `INVALID_CREDENTIALS` with byte-identical bodies apart from `correlationId` |
| 3 | Refresh, then reuse the old refresh token | 200 with a new pair, then 401 `INVALID_REFRESH_TOKEN` |
| 4 | Log in 11 times in 60 s with one email | The 11th gets 429 `RATE_LIMITED` with `Retry-After` |
| 5 | Patient token on `POST /v1/slots` and `POST /v1/doctors`. No token on `GET /v1/doctors` | 403 `INSUFFICIENT_ROLE`, then 401 `AUTHENTICATION_REQUIRED` |
| 6 | Patient A does a GET, cancel or reschedule on patient B's appointment | 404 `APPOINTMENT_NOT_FOUND`, with no data in the body |
| 7 | Admin creates a specialty and a doctor. The doctor logs in | 201 and 201. The token's role is `doctor` |
| 8 | Doctor creates a slot, then an overlapping one, then one that only touches it | 201, then 409 `SLOT_OVERLAP`, then 201 |
| 9 | `GET /v1/doctors?size=1000` | At most 100 items. `page.size = 100`, plus `hasMore` and `nextCursor` |
| 10 | Follow `nextCursor` to the end. Then edit one character of a cursor | No duplicates or gaps and the last page has `nextCursor: null`. The edited cursor gets 400 `INVALID_CURSOR` |
| 11 | Free slots for a doctor with booked, deleted and past slots | Only future, unbooked, live slots, ordered by `startsAt` |
| 12 | **20 parallel bookings of one slot** (`npm run demo:concurrent-booking`) | Prints `201: 1, 409: 19, active appointments for slot: 1` and exits 0 (SC-001) |
| 13 | The same patient books two overlapping slots with different doctors, sequentially and in parallel | Exactly one 201. The other gets 409 `PATIENT_TIME_CONFLICT` (SC-002a) |
| 14 | Repeat a booking with the same `Idempotency-Key`. Then send the same key with a different `slotId` | The same 201 body with `Idempotency-Replayed: true` and one appointment in the DB. Then 422 `IDEMPOTENCY_KEY_MISMATCH` |
| 15 | Cancel, then cancel again | 200 with `status: cancelled`. Then 409 `APPOINTMENT_NOT_ACTIVE`. The slot is back in the free list |
| 16 | Reschedule to a free slot | 200 `{ cancelled, booked }`. The old slot is free and the new one is booked |
| 17 | Reschedule to a slot someone else holds | 409 `SLOT_ALREADY_BOOKED`. `GET` on the original appointment shows it still `active` (SC-002) |
| 18 | Doctor deletes a booked slot, then a free one | 409 `SLOT_HAS_ACTIVE_BOOKING`, then 204 |
| 19 | `GET /v1/appointments` as patient, doctor and admin | Each sees exactly their own scope, with doctor, specialty and slot details embedded |

## 4. Schema, index and performance evidence (FR-040, FR-041, FR-043, SC-005 to SC-007)

```bash
npm run migrate:rollback -- --to 2   # leaves only the integrity indexes (data-model section 7)
npm run db:generate-volume           # 200 doctors, 500k slots, 200k appointments, then ANALYZE
npm run db:explain > before.txt      # EXPLAIN (ANALYZE, BUFFERS) of the two canonical queries
npm run migrate:latest               # adds the read-path indexes and the slug steps
npm run job:backfill-doctor-slugs    # needed before migration 5 when doctors already exist; see note
npm run db:explain > after.txt
npm run bench:hot-paths              # p50/p95/p99 for free slots, my appointments, book, cancel
```

Note: on a populated database, run `migrate:latest` up to migration 4, then the backfill job,
then `migrate:latest` again. Migration 5 refuses to run while any slug is null. That refusal
is part of the demonstration.

**Expected**, recorded in `docs/query-plans.md`:

- **After the index migration**, the free-slots plan shows `Index Scan using
  idx_slots_doctor_id_starts_at_id` and a nested-loop anti-join on
  `uq_appointments_slot_id_active`. The timing is at least 10× lower than before (SC-007).
- **The my-appointments plan** uses `idx_appointments_patient_id_status`.
- **The bench** shows list p95 under 300 ms (SC-005) and book/cancel p95 under 200 ms
  (SC-006).
- **The slug backfill** leaves `SELECT count(*) FROM doctors WHERE slug IS NULL` at 0, and
  migration 5 succeeds.

## 5. Documentation deliverables (FR-045)

The following files exist and are linked from the README:

- `docs/api.md` (from contracts/endpoints.md)
- `docs/erd.md` (the diagram and 3NF table from data-model.md)
- `docs/adr-001-sql-vs-nosql.md`
- `docs/adr-002-pagination.md`
- `docs/query-plans.md` (plans, timings, index costs and the rejected index)
- `docs/schema-changes.md` (why the slug change takes three steps)
- `docs/api-styles.md` (REST vs. GraphQL vs. gRPC)

The README has the setup steps, the entity diagram and curl examples for register → login →
list doctors → free slots → book (SC-010).
