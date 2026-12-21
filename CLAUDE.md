# CLAUDE.md

Guidance for Claude Code (and humans) working in this repository.

The governing document is [.specify/memory/constitution.md](.specify/memory/constitution.md).
It and the specs under `specs/` were written for the original NestJS implementation;
[docs/laravel-port.md](docs/laravel-port.md) maps every Nest concept they mention to this
Laravel code. If this file and the constitution disagree, the constitution wins: fix this file in
the same change.

## Project

Clinic Appointment Booking API. It is a production-grade, horizontally scalable backend.

- **Stack:** PHP 8.4, Laravel 13, PostgreSQL 18 (query builder + raw-SQL migrations, no
  Eloquent), Redis 8 (cache, rate limiting, idempotency, queues), PHPUnit, Pint, PHPStan
  (Larastan) level 6, Scramble (OpenAPI).
- **Workflow:** spec-driven with Spec Kit: `/speckit-specify` → `/speckit-clarify` →
  `/speckit-plan` → `/speckit-tasks` → `/speckit-implement`. Specs live under `specs/`.

## Commands

Docker is required for Postgres/Redis. Local config lives in `.env` (copy `.env.example`).

| Task | Command |
| --- | --- |
| Install | `composer install` |
| Local Postgres + Redis | `docker compose up -d` (ports 55432 / 56379; override with `LOCAL_POSTGRES_PORT` / `LOCAL_REDIS_PORT`) |
| Parallel API in Docker | `docker compose --profile app up -d --build` (http://127.0.0.1:8000) |
| Dev server | `php artisan serve` |
| Lint / fix / static analysis | `composer lint` · `composer format` · `composer analyse` |
| All tests | `composer test` (unit + feature; feature needs Docker) |
| Unit / feature only | `composer test:unit` · `composer test:feature` |
| One test file | `vendor/bin/phpunit tests/Feature/BookingTest.php` |
| Migrations | `php artisan migrate` · `migrate:rollback` · `migrate:status` · `make:migration <name>` |
| Seed / volume / plans / demo | `php artisan db:seed` · `db:generate-volume` · `db:explain` · `demo:concurrent-booking` |
| Dependency audit (CI gate) | `composer audit` |

## Folder structure

```
app/
  Modules/<Module>/          Auth, Users, Specialties, Doctors, Slots, Appointments, Health
    Controllers/             HTTP only: Request DTO in -> service call -> Resource out
    Services/                business logic, transactions, calls other modules' SERVICES
    Repositories/            query-builder data access only, explicit columns
    Entities/                readonly persistence/view shapes
    Requests/                request DTOs (FormRequest extending ApiRequest/ListRequest)
    Resources/               response DTOs (JsonResource)
  Infrastructure/            app infrastructure (the specs' `lib/`): Config, Auth, Errors,
                             Logging, Http (middleware, base requests), Pagination, RateLimit,
                             Idempotency, Health, Database, Cache, Clock, Constants
  Support/                   framework-agnostic utils (the specs' `pkg/`): Time, Pagination,
                             Filtering, Crypto, Text
database/migrations/         raw-SQL migrations; database/seeders/ for local data
tests/Unit/                  no DB/Redis; services tested with Mockery mocks
tests/Feature/               real HTTP kernel + Postgres + Redis; tests/Support has helpers
```

## Rules

### Code quality
- No magic values. Statuses, roles, error codes, cache keys, queue names and durations come from
  constants or enums (`app/Infrastructure/Constants`, module enums).
- HTTP status codes: `Symfony\Component\HttpFoundation\Response::HTTP_*`.
- Time math through `App\Support\Time\Duration` / `Period` / `IsoTime`, never `15 * 60`.
  "Now" comes from the injected `Clock`, never `now()`/`time()` in business code.
- Every request and response uses a DTO class (FormRequest / JsonResource). No inline arrays as
  signatures; entities are readonly classes.
- No `dd()`, `dump()`, `var_dump()` or `echo` in app code. No `mixed` without a reason.
- Don't overengineer. Build the simplest thing that satisfies the spec.

### Conventions
- Read config only through `AppConfig`. Add a variable to `EnvSchema`, `config/clinic.php`,
  `.env.example`, `phpunit.xml` and the CI env together. No defaults.
- Throw `AppException(ErrorCode::X, Response::HTTP_Y)` (or `AppException::forField`) for expected
  failures. `ErrorCode` is append-only.
- Log with `AppLogger::for(self::class)->info('message', ['key' => ...])`. Errors go under `err`.
  Add new sensitive keys to `app/Infrastructure/Logging/Redaction.php`.
- Wrap every write in `Transactions::run(fn () => ...)` when you catch its constraint error, so
  the failure becomes a savepoint rollback instead of aborting a caller's transaction.
- Map DB errors by constraint name with `PgError` and the `DbConstraint` constants.
- A new probed dependency implements `Pingable` and is added in `AppServiceProvider`.
- Primary keys come from `Ids::new()` (UUIDv7); columns have no defaults.

### Architecture
- Controller → Service → Repository → DB. Services never use another module's repository; they
  call that module's service. Constructor injection everywhere.
- Multi-step writes go in one `Transactions::run`. Lock order: patient row → appointment row → slot row.
  Slot creation locks the doctor row before inserting.
- Access control lives in route middleware only (`auth.jwt`, `role:`, `owns:`), never in
  services. Every authenticated route declares `RequireRole::of(...)`; ownership uses the single
  `EnsureOwnership` middleware with a resolver per resource.

### Configuration & security
- Env is validated at boot; the app refuses to start if anything is missing. No `env()` outside
  `config/`.
- Security parameters (argon2 cost, token TTLs, secrets) come only from config.
- Login always runs a hash verify (dummy hash for unknown emails). Responses never reveal whether
  an email exists.
- Redis rate limits on login (per IP and per email), register and refresh.
- Parameterized queries only; security headers, CORS allowlist, 100 KiB body limit.
- Never log secrets, tokens, password hashes or unnecessary PII.

### Data & database
- Never `SELECT *`, never N+1, `EXISTS` for existence checks.
- Status columns are Postgres enums. No column defaults except `created_at`/`updated_at`.
  Realistic string lengths. `timestamptz` in UTC.
- Index from read patterns; index every FK. Naming: `idx_`, `uq_`, `fk_`, `chk_`, `ex_`.
- Migrations are reversible. Backfills run as jobs/commands, not inside migrations.

### API behavior
- Routes are under `/v1`. OpenAPI is generated from the request/response classes (Scramble).
- Lists use `CursorCodec` + `CursorPageResource` (`size` default 20, max 100, signed cursors) and
  allowlisted filters/sorts (unknown query params are 400).
- Book, cancel and reschedule honor `Idempotency-Key` (`idempotent` middleware).

### Errors, logging, health
- Error envelope `{ statusCode, code, message, correlationId, details? }`; every 4xx has a stable
  `code`. Never leak stack traces or SQL.
- One JSON log line per record: level, ISO time, message, context, correlationId, metadata.
- `X-Request-Id` is accepted or generated and returned; it is in every log line and error body.
- `/health/live` is liveness; `/health/ready` pings Postgres, Redis and the queue Redis.

### Testing (required for every change)
- Unit tests for service business logic with mocked dependencies.
- Feature tests for every endpoint: success, validation, auth/ownership failures, error codes.
- Migration tests (up → down → up), concurrency tests for races, a regression test per bug fix.
- Tests that advance the frozen clock past 15 minutes must mint a fresh token (`tokenFor`).

## Definition of done

1. `composer lint`, `composer analyse` and `composer test` pass locally. CI runs the same gates.
2. No literals, inline array signatures, `SELECT *` or access checks inside services.
3. New queries have matching indexes. Multi-step writes are transactional.
4. `.env.example` is updated for any new required variable.
5. This file is updated if commands, structure or conventions changed.
