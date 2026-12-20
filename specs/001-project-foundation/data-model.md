# Data Model: Project Foundation

**Feature**: [spec.md](./spec.md) | **Plan**: [plan.md](./plan.md)

This feature creates **no business tables**. The only database artifact is the migration
history table that Knex manages (`knex_migrations`, `knex_migrations_lock`), established by a
no-op baseline migration (research R7).

The entities below are runtime and contract shapes. Each is implemented as a TypeScript type,
enum, DTO class or Zod schema, never as a database table.

## 1. Configuration (`AppConfig`)

- **Source**: process environment.
- **Validation**: Zod schema, parsed once at bootstrap (research R4).
- **Contract**: [contracts/configuration.md](./contracts/configuration.md).

| Field | Type | Rule | Sensitive |
| --- | --- | --- | --- |
| `nodeEnv` | `NodeEnv` enum | `development` \| `test` \| `production` | no |
| `port` | int | 1–65535 | no |
| `logLevel` | `LogLevel` enum | `fatal` \| `error` \| `warn` \| `info` \| `debug` \| `trace` | no |
| `corsAllowedOrigins` | string[] | at least 1; each a valid `http(s)://host[:port]` origin, no path | no |
| `database.url` | string | `postgres://` or `postgresql://` URL | **yes** |
| `database.poolMin` | int | ≥ 0 | no |
| `database.poolMax` | int | ≥ 1 and ≥ `poolMin` | no |
| `cache.redisUrl` | string | `redis://` or `rediss://` URL | **yes** |
| `queue.redisUrl` | string | `redis://` or `rediss://` URL | **yes** |
| `health.checkTimeoutMs` | int | 50–900 (keeps readiness under 1 s, SC-002) | no |
| `shutdown.gracePeriodMs` | int | 1000–120000 | no |

Rules:

- Every field is required. The schema contains no defaults (Constitution IV, FR-003).
- Validation failures report the variable name and expected format, never the received value
  (FR-002).
- Cross-field rule: `poolMax ≥ poolMin`.

## 2. Health status

**Enums** (in `src/lib/constants/`):

- `HealthStatus`: `ok` | `error` (overall result).
- `DependencyStatus`: `up` | `down`.
- `DependencyName`: `database` | `cache` | `queue`.

**`DependencyCheckResult`**:

| Field | Type | Notes |
| --- | --- | --- |
| `status` | `DependencyStatus` | `down` on error **or** timeout |
| `responseTimeMs` | int | Wall time of the probe, capped at the timeout |

**`ReadinessResponse`**:

| Field | Type | Notes |
| --- | --- | --- |
| `status` | `HealthStatus` | `ok` only if every dependency is `up` and the service is not shutting down |
| `checks` | `Record<DependencyName, DependencyCheckResult>` | Omitted while shutting down |

**`LivenessResponse`**: `{ status: HealthStatus.OK }`. It never reflects dependencies.

The full shapes are in [contracts/openapi.yaml](./contracts/openapi.yaml).

**State**: readiness is derived on every call, with no caching. `isShuttingDown` is a one-way
flag (`false → true`) set by the shutdown signal handler.

## 3. Log record

- **Producer**: the shared pino logger (research R5).
- **Contract**: [contracts/logging.md](./contracts/logging.md).

| Field | Type | Presence |
| --- | --- | --- |
| `level` | `LogLevel` label | always |
| `time` | ISO-8601 UTC string | always |
| `message` | string | always |
| `context` | string (module or class name) | always for application logs |
| `correlationId` | string | when request-scoped |
| `req` / `res` / `responseTimeMs` | `{method, path}` (path has no query string) / `{statusCode}` / int | request-completion and error records (`req`); request-completion records only (`res`, `responseTimeMs`) |
| `err` | `{ type, message, stack, code }` | error records only |
| `userId` | string | error records, when an authenticated user exists |
| any other key | metadata | optional |

Redaction runs before serialization. See the redaction list in the logging contract.

## 4. Error response envelope

**`ErrorResponseDto`** (class, used by the Swagger documentation):

| Field | Type | Rule |
| --- | --- | --- |
| `statusCode` | int | HTTP status, taken from `HttpStatus` |
| `code` | `ErrorCode` | Stable identifier for client localization (FR-018) |
| `message` | string | Human-readable and safe. For 5xx it is always the generic text |
| `correlationId` | string | Same value as the `X-Request-Id` response header |
| `details` | `ErrorDetailDto[]` | Optional, present for validation errors |

**`ErrorDetailDto`**: `{ field: string; constraint: string; message: string }`. The `field`
uses dot notation for nested paths.

**`ErrorCode` enum** (initial catalogue; features append to it and never rename or remove):

| Code | HTTP | When |
| --- | --- | --- |
| `VALIDATION_FAILED` | 400 | DTO validation failed, including unknown fields |
| `MALFORMED_REQUEST_BODY` | 400 | Body is not parseable JSON |
| `ROUTE_NOT_FOUND` | 404 | No route matched |
| `PAYLOAD_TOO_LARGE` | 413 | Body exceeds the limit |
| `INTERNAL_ERROR` | 500 | Any unhandled error |
| `SERVICE_UNAVAILABLE` | 503 | Reserved for explicit unavailability, for example during shutdown |

## 5. Correlation identifier

- **Accepted from**: the `X-Request-Id` request header, if it matches `^[A-Za-z0-9._-]{1,128}$`.
- **Otherwise**: a newly generated UUID v4.
- **Lifecycle**: assigned at request start and immutable for the request. It appears in every
  log record, the `X-Request-Id` response header and the error envelope. Later it will be
  copied into background-job payloads.
