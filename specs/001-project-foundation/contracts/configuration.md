# Contract: Runtime Configuration

The service reads **only** these environment variables. All of them are **required**, and none
has a default.

On startup:

- If any variable is missing or invalid, the process writes one `fatal` log record to stdout
  and exits with code `1`.
- That record lists every problem as `{ variable, expected }`. It never includes the received
  value.

The same validation runs for the migration CLI.

`.env.example` at the repository root MUST list every variable below, with a comment and a
placeholder value. Real `.env` files are gitignored.

| Variable | Format / range | Example (`.env.example`) | Sensitive |
| --- | --- | --- | --- |
| `NODE_ENV` | `development` \| `test` \| `production` | `development` | no |
| `PORT` | integer 1–65535 | `3000` | no |
| `LOG_LEVEL` | `fatal` \| `error` \| `warn` \| `info` \| `debug` \| `trace` | `info` | no |
| `CORS_ALLOWED_ORIGINS` | comma-separated origins (`scheme://host[:port]`), at least 1 | `http://localhost:5173` | no |
| `DATABASE_URL` | `postgres://user:pass@host:port/db[?sslmode=...]` | `postgres://clinic:clinic@localhost:5432/clinic` | **yes** |
| `DATABASE_POOL_MIN` | integer ≥ 0 | `2` | no |
| `DATABASE_POOL_MAX` | integer ≥ 1, ≥ `DATABASE_POOL_MIN` | `10` | no |
| `REDIS_URL` | `redis://` or `rediss://` URL (cache) | `redis://localhost:6379/0` | **yes** |
| `QUEUE_REDIS_URL` | `redis://` or `rediss://` URL (BullMQ; production instance needs `noeviction`) | `redis://localhost:6379/1` | **yes** |
| `HEALTH_CHECK_TIMEOUT_MS` | integer 50–900 | `800` | no |
| `SHUTDOWN_GRACE_PERIOD_MS` | integer 1000–120000 | `10000` | no |

## Failure output example

The values were not printed:

```json
{"level":"fatal","time":"2026-12-20T10:00:00.000Z","context":"Bootstrap","message":"Invalid environment configuration","errors":[{"variable":"DATABASE_URL","expected":"required postgres:// URL"},{"variable":"PORT","expected":"integer between 1 and 65535"}]}
```

## Change rules

- Adding a variable: update the Zod schema, `.env.example`, this table, the CI workflow env, and
  the integration test environment, all in the same change.
- Security parameters introduced later (hashing cost, token TTLs, secrets) MUST be added here.
  They MUST NOT be added as code constants (Constitution IV).
