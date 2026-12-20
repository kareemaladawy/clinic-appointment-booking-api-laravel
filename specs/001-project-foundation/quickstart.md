# Quickstart & Validation Guide: Project Foundation

This guide checks that the foundation meets [spec.md](./spec.md), with one section per user
story. Shapes are defined in [contracts/](./contracts/). Configuration is defined in
[contracts/configuration.md](./contracts/configuration.md).

## Prerequisites

- Node.js 24 LTS (see `.nvmrc`), npm 12 or newer
- Docker with Compose v2 or newer, for local Postgres and Redis and for Testcontainers
- Free ports 3000, 5432 and 6379, or adjust `.env`

## Setup (US6, target under 15 minutes, SC-007)

```bash
npm ci
cp .env.example .env              # placeholder values work for local compose
docker compose up -d              # postgres:18-alpine + redis:8-alpine
npm run build
npm run migrate:latest            # applies the baseline migration
npm run start:dev                 # loads .env via --env-file-if-exists
```

**Expected**: one JSON line containing `"message":"Application started"`, with `port` and
`nodeEnv`.

## Validation scenarios

### US1: Configuration validation (FR-001 to FR-005, SC-001)

```bash
# Missing settings: the start must fail and name them
env -u DATABASE_URL -u PORT node dist/src/main.js ; echo "exit=$?"
# Invalid value: the start must fail and must not print the value
PORT=abc node --env-file=.env dist/src/main.js ; echo "exit=$?"
```

**Expected**:

- `exit=1` both times.
- One `fatal` record whose `errors` array lists **every** offending variable.
- The string `abc` does not appear anywhere in the output.

### US2: Health checks (FR-006 to FR-010, SC-002, SC-003)

```bash
curl -i localhost:3000/health/live       # 200 {"status":"ok"}
curl -i localhost:3000/health/ready      # 200, all checks "up"
docker compose stop postgres
curl -i localhost:3000/health/ready      # 503, database "down", cache/queue "up", returns in < 1 s
curl -i localhost:3000/health/live       # still 200
docker compose start postgres
curl -i localhost:3000/health/ready      # 200 again, without restarting the app
```

**Expected**: responses match the `ReadinessResponse` and `LivenessResponse` schemas in
[openapi.yaml](./contracts/openapi.yaml). They contain no hostnames, URLs or error text.

### US3: Structured logs and correlation (FR-011 to FR-016, SC-004)

```bash
curl -i -H "X-Request-Id: test-123" localhost:3000/v1/nope   # response header X-Request-Id: test-123
curl -i localhost:3000/v1/nope                               # response header X-Request-Id: <uuid>
curl -i -H "X-Request-Id: $(printf 'x%.0s' {1..200})" localhost:3000/v1/nope   # replaced by a uuid
```

**Expected**:

- Every app log line for each request is valid JSON (check with `| jq -c .`).
- Each line carries the matching `correlationId`.
- Each line has `level`, `time` (ISO UTC), `message` and `context`.

### US4: Error envelope (FR-017 to FR-020, SC-005)

```bash
curl -s localhost:3000/v1/nope | jq                          # 404, code ROUTE_NOT_FOUND
```

**Expected**: the body matches `ErrorResponse` in [openapi.yaml](./contracts/openapi.yaml), and
`correlationId` equals the `X-Request-Id` header.

The foundation exposes no body-accepting route. Validation (`VALIDATION_FAILED`), malformed JSON
(`MALFORMED_REQUEST_BODY`), oversized body (`PAYLOAD_TOO_LARGE`) and internal error
(`INTERNAL_ERROR`) are therefore checked by the integration suite. It uses a test-only fixture
controller that is registered only in the test module, never in `AppModule`.

### Graceful shutdown (FR-023, SC-008)

The slow routes exist only in the test fixture, so the drain is checked by the integration
suite:

```bash
npm run test:integration -- shutdown
```

**Expected** (asserted by `test/integration/shutdown.e2e-spec.ts`):

- An in-flight request that is using the database completes with 200.
- Readiness reports `error` from the moment shutdown begins. Once the listener closes, new
  connections are refused.
- The logs show `Shutdown signal received`, then `Application stopped`.

Manual check of the real process: start it with `npm run start:prod`, then send SIGTERM with
`kill -TERM <pid>` (or press Ctrl+C). Both lifecycle records appear and the exit code is 0.

## Automated checks (US5, FR-027, FR-028, SC-006)

```bash
npm audit --omit=dev --audit-level=high   # no high/critical runtime advisories
npm run lint              # oxlint --type-aware
npm run format:check      # prettier --check
npm run typecheck         # tsc --noEmit
npm test                  # unit (vitest)
npm run test:integration  # Testcontainers Postgres + Redis; includes migration up/down/up
npm run build
```

**Expected**: everything passes locally. The GitHub Actions workflow
`.github/workflows/ci.yml` runs the same stages on push and on PR and finishes in under 10
minutes.

**Merge blocking**: in the GitHub repository settings, add a branch-protection rule (or ruleset)
on `main` that requires the `quality` and `integration` checks to pass. A workflow file cannot
enforce this on its own.

## Measured timings

Filled in by tasks T061 and T062.

| Measurement | Budget | Measured |
| --- | --- | --- |
| Local gates (audit, lint, format, typecheck, unit, integration, build) | < 6 min | 87 s (2026-12-20, Windows 10, Docker Desktop) |
| First CI run (both jobs) | < 10 min (SC-006) | _pending: record after the first push_ |
| Fresh clone to running service with passing tests | < 15 min (SC-007) | 63 s to a ready service, 132 s including both test suites (images already cached) |

## Done when

- [x] Every scenario above behaves as expected (verified 2026-12-20 against docker-compose).
- [ ] CI is green on a clean change and red on a deliberately broken test.
- [x] `CLAUDE.md` "Commands" section lists the real npm scripts.
- [ ] Every row in "Measured timings" is filled in and within budget.
