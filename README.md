# Clinic Appointment Booking API (Laravel)

[![CI](https://github.com/kareemaladawy/clinic-appointment-booking-api-laravel/actions/workflows/ci.yml/badge.svg)](https://github.com/kareemaladawy/clinic-appointment-booking-api-laravel/actions/workflows/ci.yml)
![PHP 8.4](https://img.shields.io/badge/PHP-8.4-777BB4?logo=php&logoColor=white)
![Laravel 13](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![PostgreSQL 18](https://img.shields.io/badge/PostgreSQL-18-4169E1?logo=postgresql&logoColor=white)
![Redis 8](https://img.shields.io/badge/Redis-8-DC382D?logo=redis&logoColor=white)

The backend for a small clinic chain, built with PHP 8.4, Laravel 13, PostgreSQL 18 and Redis 8:

- Patients register, log in, browse doctors and their free slots, and book, cancel or
  reschedule appointments.
- Doctors manage their availability.
- Admins manage doctors and see everything.

The API is versioned REST (`/v1`). Two simultaneous bookings of the same slot always result in
exactly one booking.

This is a Laravel port of the NestJS project `clinic-appointment-booking-api`. It has the same
specs, contracts and rules; [docs/laravel-port.md](docs/laravel-port.md) maps each Nest concept
in the specs to the code here.

## Setup

Requirements: PHP 8.4 with `pdo_pgsql`, `redis` and argon2 support, Composer 2, and Docker.

```bash
composer install
cp .env.example .env              # every variable is required; the app won't start otherwise
docker compose up -d              # Postgres on 55432 (dbs: clinic, clinic_test), Redis on 56379
php artisan migrate               # schema comes only from ordered migrations
php artisan db:seed               # 1 admin, 3 doctors, 2 weeks of weekday slots
php artisan serve                 # http://127.0.0.1:8000
```

`php artisan serve` handles one request at a time on Windows. For parallel serving, run the
containerized API: `docker compose --profile app up -d --build`.

OpenAPI, generated from the request and response classes, is served at
<http://127.0.0.1:8000/docs/api> outside production.

## Commands

| Task | Command |
| --- | --- |
| All tests (unit + integration + migration + concurrency) | `composer test` |
| Unit tests only (no Docker needed) | `composer test:unit` |
| Integration tests only | `composer test:feature` |
| Lint (format check) / fix | `composer lint` / `composer format` |
| Static analysis (PHPStan level 6) | `composer analyse` |
| Migrations | `php artisan migrate` · `migrate:rollback` · `migrate:status` |
| Seed local data | `php artisan db:seed` |
| Slug backfill (step 2 of 3) | `php artisan doctors:backfill-slugs` |
| Reference volume (200 doctors, 500k slots, 200k appointments) | `php artisan db:generate-volume` |
| Query plans for the two hot reads | `php artisan db:explain` |
| 20 parallel bookings for one slot | `API_BASE_URL=http://127.0.0.1:8000 php artisan demo:concurrent-booking` |
| Dependency audit | `composer audit` |

The test suite uses the `clinic_test` database and Redis DBs 14/15, configured in
`phpunit.xml`. Each test runs in a rolled-back transaction with Redis flushed. The concurrency
tests commit real data and truncate after themselves.

## How it works

### Booking without double-booking

Each booking runs in one database transaction:

1. Lock the patient's row, so one patient's bookings run one at a time.
2. Lock the slot with a shared lock, so it can't be deleted midway. It must exist and start in
   the future.
3. Reject the booking if it overlaps another of the patient's active appointments.
4. Insert the appointment.

When two patients race for one slot, both can reach step 4. A partial unique index lets only one
insert succeed; the other request gets `409 SLOT_ALREADY_BOOKED`.

Rescheduling cancels the old appointment and books the new slot in one transaction, so a failed
move leaves the original booking active. Slot creation locks the doctor's row, and an exclusion
constraint rejects overlapping slots.

### Supporting pieces

- **Login tokens:** login returns a short-lived access token (JWT) and a longer-lived refresh
  token; `.env.example` sets 15 minutes and 14 days. Each refresh token works once, and only its
  hash is stored.
- **Safe retries:** book, cancel and reschedule accept an optional `Idempotency-Key` header.
  Repeating a request with the same key replays the stored response (for 24 hours in
  `.env.example`). Reusing the key for a different request returns `422`, and retrying while the
  first request is still running returns `409`. Server errors (5xx) are not stored.
- **Rate limits:** login, register and refresh are limited per IP address, and login also per
  email. The counters live in Redis, so all API instances share them.
- **Pagination:** lists return a signed cursor for the next page instead of page numbers. See
  [docs/pagination.md](docs/pagination.md).
- **Configuration:** environment variables are checked at startup. If any are missing or invalid,
  the app logs every problem and refuses to start.

## Entity diagram

```mermaid
erDiagram
    users ||--o{ refresh_tokens : "has"
    users ||--o| doctors : "is (role = doctor)"
    specialties ||--o{ doctors : "classifies"
    doctors ||--o{ slots : "offers"
    slots ||--o{ appointments : "booked by (at most 1 active)"
    users ||--o{ appointments : "books (role = patient)"

    users { uuid id PK
        varchar email UK
        varchar password_hash
        user_role role
        timestamptz created_at }
    refresh_tokens { uuid id PK
        uuid user_id FK
        bytea token_hash UK
        timestamptz expires_at
        timestamptz revoked_at }
    specialties { uuid id PK
        varchar name UK }
    doctors { uuid user_id PK
        uuid specialty_id FK
        varchar display_name
        varchar slug UK }
    slots { uuid id PK
        uuid doctor_id FK
        timestamptz starts_at
        timestamptz ends_at
        timestamptz deleted_at }
    appointments { uuid id PK
        uuid slot_id FK
        uuid patient_id FK
        appointment_status status
        timestamptz created_at
        timestamptz cancelled_at }
```

The third-normal-form check and the database integrity rules are in
[docs/data-model.md](docs/data-model.md). In short: a partial unique index allows only one
active appointment per slot, and a GiST exclusion constraint stops a doctor's slots from
overlapping.

## Main flow with curl

```bash
API=http://127.0.0.1:8000
# 1. Register and log in.
curl -s -X POST $API/v1/auth/register -H 'Content-Type: application/json' \
  -d '{"email":"pat@example.com","password":"a-long-password"}'
TOKEN=$(curl -s -X POST $API/v1/auth/login -H 'Content-Type: application/json' \
  -d '{"email":"pat@example.com","password":"a-long-password"}' | jq -r .accessToken)

# 2. Find a doctor (filter by specialty with ?specialtyId=...).
DOCTOR=$(curl -s "$API/v1/doctors?size=5" -H "Authorization: Bearer $TOKEN" | jq -r '.data[0].id')

# 3. List the doctor's free slots for the next 7 days.
FROM=$(date -u +%Y-%m-%dT%H:%M:%SZ); TO=$(date -u -d '+7 days' +%Y-%m-%dT%H:%M:%SZ)
SLOT=$(curl -s "$API/v1/doctors/$DOCTOR/slots?from=$FROM&to=$TO" \
  -H "Authorization: Bearer $TOKEN" | jq -r '.data[0].id')

# 4. Book it. Retrying with the same Idempotency-Key replays the result instead of booking twice.
APPT=$(curl -s -X POST $API/v1/appointments -H "Authorization: Bearer $TOKEN" \
  -H 'Content-Type: application/json' -H 'Idempotency-Key: book-0001-abcd' \
  -d "{\"slotId\":\"$SLOT\"}" | jq -r .id)

# 5. Reschedule (atomic) or cancel.
curl -s -X POST $API/v1/appointments/$APPT/reschedule -H "Authorization: Bearer $TOKEN" \
  -H 'Content-Type: application/json' -d '{"slotId":"<another-free-slot-id>"}'
curl -s -X POST $API/v1/appointments/$APPT/cancel -H "Authorization: Bearer $TOKEN"

# My appointments (patients see their own, doctors those on their slots, admins all).
curl -s "$API/v1/appointments?status=active&sort=-startsAt" -H "Authorization: Bearer $TOKEN"
```

Every error has the same shape, with a stable `code` clients can localize:

```json
{ "statusCode": 409, "code": "SLOT_ALREADY_BOOKED", "message": "This slot has already been booked",
  "correlationId": "6f1c2a9e-...", "details": [{ "field": "slotId", "message": "..." }] }
```

## Layout

```
app/
  Modules/<Module>/        Auth, Users, Specialties, Doctors, Slots, Appointments, Health
    Controllers/           HTTP only: request DTO in -> service -> resource out
    Services/              business rules, transactions; call other modules' services
    Repositories/          query builder only, explicit columns, row locks
    Entities/              readonly persistence and view shapes
    Requests/              request DTOs (FormRequest, unknown fields rejected)
    Resources/             response DTOs (JsonResource)
  Infrastructure/          config, auth, errors, logging, middleware, pagination, rate limit,
                           idempotency, health, constants
  Support/                 framework-agnostic helpers: time, pagination, filtering, crypto, text
  Console/Commands/        backfill, volume, explain, concurrency demo
database/migrations/       ordered, reversible schema migrations
database/seeders/          local development data (separate from migrations)
tests/Unit/                pure logic and services with mocked dependencies
tests/Feature/             HTTP API, migrations and concurrency against real Postgres + Redis
docs/                      API reference, data model, ADR, pagination, query plans, slug change,
                           API styles, Laravel port notes
specs/, .specify/          the spec-kit specifications and constitution this was built from
```

## Documentation

- [docs/api.md](docs/api.md): every endpoint with roles, request, response and status codes
- [docs/data-model.md](docs/data-model.md): entity diagram, 3NF check, integrity rules
- [docs/adr-001-sql-vs-nosql.md](docs/adr-001-sql-vs-nosql.md): why relational, and where a document/KV store fits
- [docs/pagination.md](docs/pagination.md): cursor pagination decision
- [docs/query-plans.md](docs/query-plans.md): EXPLAIN ANALYZE before and after the index migration (31× and 21×)
- [docs/zero-downtime-slug.md](docs/zero-downtime-slug.md): why the slug change takes three steps
- [docs/api-styles.md](docs/api-styles.md): REST vs GraphQL vs gRPC
- [docs/laravel-port.md](docs/laravel-port.md): how the Nest-era specs map to this code
