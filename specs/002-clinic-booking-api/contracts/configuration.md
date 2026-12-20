# Contract: Configuration Added by This Feature

This extends [001 configuration](../../001-project-foundation/contracts/configuration.md). The
rules there still apply: every variable is **required**, has no default, is validated by the
Zod schema at boot (and by the migration CLI), and is listed in `.env.example`, the CI workflow
env and `test/support/test-env.ts` in the same change.

| Variable | Format / range | Example (`.env.example`) | Sensitive |
| --- | --- | --- | --- |
| `AUTH_ACCESS_TOKEN_SECRET` | string, 32–512 chars | `change-me-to-a-random-64-char-string-change-me-to-a-random-64ch` | **yes** |
| `AUTH_ACCESS_TOKEN_TTL_SECONDS` | integer 60–3600 | `900` (15 minutes, reference value) | no |
| `AUTH_REFRESH_TOKEN_TTL_SECONDS` | integer 3600–7776000 (90 days) | `1209600` (14 days) | no |
| `PASSWORD_HASH_MEMORY_KIB` | integer 19456–262144 | `19456` | no |
| `PASSWORD_HASH_TIME_COST` | integer 2–10 | `2` | no |
| `PASSWORD_HASH_PARALLELISM` | integer 1–4 | `1` | no |
| `RATE_LIMIT_AUTH_MAX_ATTEMPTS` | integer 1–1000 | `10` | no |
| `RATE_LIMIT_AUTH_WINDOW_SECONDS` | integer 1–3600 | `60` | no |
| `IDEMPOTENCY_TTL_SECONDS` | integer 60–604800 (7 days) | `86400` | no |
| `CURSOR_SIGNING_SECRET` | string, 32–512 chars, MUST differ from `AUTH_ACCESS_TOKEN_SECRET` (schema refinement) | `change-me-to-another-random-64-char-string-change-me-another-x` | **yes** |
| `TRUST_PROXY_HOPS` | integer 0–10. Passed to Express `trust proxy`. 0 means `req.ip` is the socket address. | `0` | no |

The hash and token parameters are security parameters, so they come only from config
(Constitution IV). The schema's minimums stop a weak setting from passing validation.

## Script-only variables (not required by the app)

`scripts/seed.ts` validates these with its own Zod schema. The app never reads them.

| Variable | Format | Used by |
| --- | --- | --- |
| `SEED_ADMIN_EMAIL` | email | `npm run db:seed` |
| `SEED_ADMIN_PASSWORD` | 12–72 chars | `npm run db:seed` |
| `SEED_DOCTOR_PASSWORD` | 12–72 chars | `npm run db:seed` (shared by the three seeded doctors) |
| `API_BASE_URL` | `http(s)://` URL | `npm run demo:concurrent-booking`, `npm run bench:hot-paths` |

These go in `.env.example` under a commented "scripts only" heading.

## Constants (not configuration, because they aren't security parameters)

These live in `src/lib/constants/`, with durations built through `pkg/time`:

- page size default 20 and maximum 100;
- free-slot maximum range of 31 days;
- slot duration from 5 minutes to 8 hours;
- password length 8–72;
- idempotency pending-lock TTL of 30 s;
- slug backfill batch size of 500;
- Redis key prefixes (`idem`, `rl`).
