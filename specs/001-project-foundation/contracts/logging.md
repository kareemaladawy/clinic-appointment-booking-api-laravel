# Contract: Log Records

All output goes to **stdout** as newline-delimited JSON. There is one record per line, produced
only by the shared logger. `console.*` is forbidden by lint. Records never contain emojis.

## Base fields (every record)

| Field | Type | Example |
| --- | --- | --- |
| `level` | string label | `"info"` |
| `time` | ISO-8601 UTC | `"2026-12-20T10:15:30.123Z"` |
| `message` | string | `"Application started"` |
| `context` | string | `"HealthService"` |

## Request-scoped fields

| Field | When |
| --- | --- |
| `correlationId` | every record emitted while handling a request |

## Request completion record (one per request, FR-016)

```json
{"level":"info","time":"2026-12-20T10:15:30.456Z","context":"HTTP","message":"request completed","correlationId":"6f1c2a9e-1b7d-4a53-9a51-2f4f6e0c1d22","req":{"method":"GET","path":"/v1/example"},"res":{"statusCode":200},"responseTimeMs":12}
```

- `req.path` is the request URL with its query string removed. Query strings are never
  logged, because they can carry tokens or personal data (Constitution IV).
- Health routes are logged at `debug` (FR-010).
- 4xx requests are logged at `warn` and 5xx requests at `error`.

## Error record (FR-013)

```json
{"level":"error","time":"2026-12-20T10:15:31.001Z","context":"AllExceptionsFilter","message":"Unhandled error","correlationId":"6f1c2a9e-1b7d-4a53-9a51-2f4f6e0c1d22","req":{"method":"POST","path":"/v1/example"},"userId":"u_123","err":{"type":"Error","message":"connection terminated","stack":"Error: connection terminated\n    at ...","code":"INTERNAL_ERROR"}}
```

`userId` is present only when an authenticated user is attached to the request. That starts
with the auth feature.

## Redaction (FR-014)

These values are replaced with `"[REDACTED]"` before serialization:

- `req.headers.authorization`, `req.headers.cookie`, `res.headers["set-cookie"]`
- any key named `password`, `newPassword`, `currentPassword`, `token`, `accessToken`,
  `refreshToken`, `secret` or `apiKey`, at the top level or one level deep (`*.password`, ...)
- personal data: any key named `email` or `phone`, at the top level or one level deep
  (Constitution IV: "redact fields such as email and phone where they are not needed"). A log
  that genuinely needs one of these must use a differently named, purpose-specific key, and
  the PR review must justify it.

Features that add new sensitive fields MUST extend the shared redaction list in
`src/lib/logger/`.

## Lifecycle records

| Event | Level | Message |
| --- | --- | --- |
| Startup complete | info | `Application started` (with `port`, `nodeEnv`) |
| Invalid config | fatal | `Invalid environment configuration` (see [configuration.md](./configuration.md)) |
| Shutdown begin | info | `Shutdown signal received` (with `signal`) |
| Grace period exceeded | warn | `Shutdown grace period exceeded; closing remaining connections` |
| Shutdown complete | info | `Application stopped` |
| Unhandled rejection / uncaught exception | fatal | `Unhandled rejection` / `Uncaught exception` (with `err`) |
