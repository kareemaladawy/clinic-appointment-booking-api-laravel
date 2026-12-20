# Phase 1 Data Model: Clinic Booking API

**Feature**: [spec.md](./spec.md) | **Research**: [research.md](./research.md)

PostgreSQL 18. All times are `timestamptz`, stored in UTC. No column has a `DEFAULT` except
`created_at` and `updated_at` (`DEFAULT now()`), as the constitution requires. Primary keys are
UUIDv7 values supplied explicitly by repositories (research B4).

## 1. Entity diagram

```mermaid
erDiagram
    users ||--o{ refresh_tokens : "has"
    users ||--o| doctors : "is (role = doctor)"
    specialties ||--o{ doctors : "classifies"
    doctors ||--o{ slots : "offers"
    slots ||--o{ appointments : "booked by (at most 1 active)"
    users ||--o{ appointments : "books (role = patient)"

    users {
        uuid id PK
        varchar(254) email UK "lower-case"
        varchar(128) password_hash
        user_role role
        timestamptz created_at
        timestamptz updated_at
    }
    refresh_tokens {
        uuid id PK
        uuid user_id FK
        bytea token_hash UK "sha256, 32 bytes"
        timestamptz expires_at
        timestamptz revoked_at "nullable"
        timestamptz created_at
    }
    specialties {
        uuid id PK
        varchar(100) name UK "case-insensitive"
        timestamptz created_at
    }
    doctors {
        uuid user_id PK, FK
        uuid specialty_id FK
        varchar(100) display_name
        varchar(120) slug UK "added in 3 steps"
        timestamptz created_at
        timestamptz updated_at
    }
    slots {
        uuid id PK
        uuid doctor_id FK
        timestamptz starts_at
        timestamptz ends_at
        timestamptz deleted_at "nullable, soft delete"
        timestamptz created_at
    }
    appointments {
        uuid id PK
        uuid slot_id FK
        uuid patient_id FK
        appointment_status status
        timestamptz created_at
        timestamptz cancelled_at "nullable"
    }
```

## 2. Enums

| Postgres type | Values | TypeScript enum |
| --- | --- | --- |
| `user_role` | `patient`, `doctor`, `admin` | `UserRole` (`src/lib/constants/user-role.enum.ts`) |
| `appointment_status` | `active`, `cancelled` | `AppointmentStatus` (`src/app/appointments/entities/appointment-status.enum.ts`) |

## 3. Tables

### users

| Column | Type | Null | Notes |
| --- | --- | --- | --- |
| `id` | `uuid` | no | PK `pk_users` |
| `email` | `varchar(254)` | no | `uq_users_email`. `chk_users_email_lowercase CHECK (email = lower(email))` |
| `password_hash` | `varchar(128)` | no | argon2id PHC string (about 97 chars) |
| `role` | `user_role` | no | |
| `created_at` | `timestamptz` | no | `DEFAULT now()` |
| `updated_at` | `timestamptz` | no | `DEFAULT now()` |

### refresh_tokens

| Column | Type | Null | Notes |
| --- | --- | --- | --- |
| `id` | `uuid` | no | PK |
| `user_id` | `uuid` | no | `fk_refresh_tokens_user_id → users(id) ON DELETE CASCADE`. `idx_refresh_tokens_user_id` |
| `token_hash` | `bytea` | no | `uq_refresh_tokens_token_hash`. `chk_refresh_tokens_token_hash_length CHECK (octet_length(token_hash) = 32)` |
| `expires_at` | `timestamptz` | no | `chk_refresh_tokens_expiry CHECK (expires_at > created_at)` |
| `revoked_at` | `timestamptz` | yes | |
| `created_at` | `timestamptz` | no | `DEFAULT now()` |

### specialties

| Column | Type | Null | Notes |
| --- | --- | --- | --- |
| `id` | `uuid` | no | PK |
| `name` | `varchar(100)` | no | `uq_specialties_name_lower` unique index on `lower(name)`. `chk_specialties_name_not_blank CHECK (btrim(name) <> '')` |
| `created_at` | `timestamptz` | no | `DEFAULT now()` |

### doctors

| Column | Type | Null | Notes |
| --- | --- | --- | --- |
| `user_id` | `uuid` | no | PK and `fk_doctors_user_id → users(id) ON DELETE RESTRICT` |
| `specialty_id` | `uuid` | no | `fk_doctors_specialty_id → specialties(id) ON DELETE RESTRICT` |
| `display_name` | `varchar(100)` | no | `chk_doctors_display_name_not_blank` |
| `slug` | `varchar(120)` | yes → **no** | Migration 4 adds it nullable. Migration 5 adds `uq_doctors_slug` and `NOT NULL` (research B11). `chk_doctors_slug_format CHECK (slug ~ '^[a-z0-9]+(-[a-z0-9]+)*$')` |
| `created_at` | `timestamptz` | no | `DEFAULT now()` |
| `updated_at` | `timestamptz` | no | `DEFAULT now()` |

A doctor's user must have role `doctor`. `DoctorsService.create` enforces this by creating
both rows in one transaction. It is not a database rule, because enforcing it there would
store the role twice (B2 reasoning).

### slots

| Column | Type | Null | Notes |
| --- | --- | --- | --- |
| `id` | `uuid` | no | PK |
| `doctor_id` | `uuid` | no | `fk_slots_doctor_id → doctors(user_id) ON DELETE RESTRICT` |
| `starts_at` | `timestamptz` | no | |
| `ends_at` | `timestamptz` | no | `chk_slots_ends_after_starts CHECK (ends_at > starts_at)` |
| `deleted_at` | `timestamptz` | yes | Soft delete (spec Assumptions). Set only when no active appointment exists |
| `created_at` | `timestamptz` | no | `DEFAULT now()` |

Table constraints:

- `chk_slots_duration CHECK (ends_at - starts_at BETWEEN interval '5 minutes' AND interval '8 hours')`
- `ex_slots_doctor_id_period EXCLUDE USING gist (doctor_id WITH =, tstzrange(starts_at, ends_at, '[)') WITH &&) WHERE (deleted_at IS NULL)`
  (needs `btree_gist`)

### appointments

| Column | Type | Null | Notes |
| --- | --- | --- | --- |
| `id` | `uuid` | no | PK |
| `slot_id` | `uuid` | no | `fk_appointments_slot_id → slots(id) ON DELETE RESTRICT` |
| `patient_id` | `uuid` | no | `fk_appointments_patient_id → users(id) ON DELETE RESTRICT` |
| `status` | `appointment_status` | no | |
| `created_at` | `timestamptz` | no | `DEFAULT now()` |
| `cancelled_at` | `timestamptz` | yes | |

Table constraints:

- `chk_appointments_cancelled_at_matches_status CHECK ((status = 'cancelled') = (cancelled_at IS NOT NULL))`
- `uq_appointments_slot_id_active UNIQUE INDEX ON appointments (slot_id) WHERE status = 'active'`.
  This guarantees no double booking (FR-023).

## 4. Third-normal-form check (FR-036)

| Table | Candidate keys | Non-key attributes depend on… | Verdict |
| --- | --- | --- | --- |
| users | `id`, `email` | the whole key only | 3NF |
| refresh_tokens | `id`, `token_hash` | the key. `user_id` is a plain FK, nothing is derived from it | 3NF |
| specialties | `id`, `lower(name)` | the key | 3NF |
| doctors | `user_id`, `slug` | the key. The specialty *name* is not copied, only `specialty_id` | 3NF |
| slots | `id` | the key. The doctor's name and specialty aren't copied | 3NF |
| appointments | `id` | the key. Slot times and the doctor id **aren't** copied (research B2). The doctor is reached through `slot_id` | 3NF |

There are no repeating groups and no fact is stored twice. The one deliberate trade-off is
that the patient non-overlap rule is enforced by the application under a lock, not by a
constraint (research B2).

## 5. State transitions

### Appointment

```text
          book (slot free, future, no patient conflict)
 (none) ────────────────────────────────────────────► active
                                                        │
             cancel (before slot start)                 │  reschedule (before slot start):
 cancelled ◄────────────────────────────────────────────┤    old → cancelled and
                                                        │    new → active, in one transaction
```

- `active → cancelled` is the only transition. A cancelled appointment never reactivates.
- Reschedule doesn't edit the slot of an existing appointment. It cancels the old one and
  inserts a new one, so the history is kept and the partial unique index stays the only
  double-booking guard.

### Slot

```text
 (none) ──create──► live ──delete (no active appointment)──► deleted (deleted_at set)
```

- A **free** slot is live, has `starts_at > now`, and has no active appointment. This is
  computed, not stored.
- A slot can't be edited. Doctors delete it and create a new one.

### Refresh token

`issued → revoked` (on rotation or logout). A token past `expires_at` is treated as invalid
whether or not it is revoked.

## 6. Validation rules (from the spec)

| Rule | Where enforced |
| --- | --- |
| Email format, max 254 chars, unique case-insensitively | DTO, plus `uq_users_email` and the lowercase check |
| Password 8–72 chars | DTO |
| Specialty name 1–100 chars, unique case-insensitively | DTO, plus `uq_specialties_name_lower` |
| Display name 1–100 chars | DTO, plus a check |
| Slot `endsAt > startsAt`, duration 5 min to 8 h | DTO (400), plus `chk_slots_*` |
| Slot `startsAt` in the future | Service with the `Clock` (422 `SLOT_IN_PAST`) |
| Slot overlap per doctor | `ex_slots_doctor_id_period` (409 `SLOT_OVERLAP`) |
| Free-slot range `to > from`, at most 31 days | DTO (400) |
| One active appointment per slot | `uq_appointments_slot_id_active` (409 `SLOT_ALREADY_BOOKED`) |
| Patient appointments don't overlap | Service, under the patient row lock (409 `PATIENT_TIME_CONFLICT`) |
| Cancel or reschedule only active, not-started appointments | Service, under the appointment row lock (409) |
| `cancelled_at` set iff cancelled | `chk_appointments_cancelled_at_matches_status` |

## 7. Migrations (ordered, all reversible)

| # | File (`migrations/`) | Contents |
| --- | --- | --- |
| 0 | `20261220000000_baseline.ts` | Exists already (001) |
| 1 | `20261221000100_create_users_and_refresh_tokens.ts` | `user_role` enum, `users`, `refresh_tokens` with their uniques, checks and FK index |
| 2 | `20261221000200_create_scheduling_tables.ts` | `btree_gist`, `appointment_status` enum, `specialties`, `doctors`, `slots` (with the exclusion constraint), `appointments` (with the partial unique index) |
| 3 | `20261221000300_add_read_path_indexes.ts` | `idx_slots_doctor_id_starts_at_id`, `idx_appointments_patient_id_status`, `idx_appointments_slot_id`, `idx_doctors_specialty_id_display_name_user_id` (research B12) |
| 4 | `20261221000400_add_doctors_slug.ts` | `ADD COLUMN slug varchar(120) NULL` plus the format check |
| 5 | `20261221000500_enforce_doctors_slug.ts` | Runs without a transaction: null precheck → `CREATE UNIQUE INDEX CONCURRENTLY uq_doctors_slug` → check `NOT VALID` → `VALIDATE` → `SET NOT NULL` → drop the check |

Between migrations 4 and 5, the operator runs `npm run job:backfill-doctor-slugs`. On an
empty database (tests, CI) there is nothing to backfill, so migration 5 passes straight away.

## 8. Canonical read queries (for indexes and query plans)

**Free slots** (`GET /v1/doctors/{id}/slots`):

```sql
SELECT s.id, s.starts_at, s.ends_at
FROM slots s
WHERE s.doctor_id = :doctorId
  AND s.deleted_at IS NULL
  AND s.starts_at >= GREATEST(:from, :now)
  AND s.starts_at <  :to
  AND (s.starts_at, s.id) > (:cursorStartsAt, :cursorId)      -- only when a cursor is given
  AND NOT EXISTS (SELECT 1 FROM appointments a
                  WHERE a.slot_id = s.id AND a.status = 'active')
ORDER BY s.starts_at, s.id
LIMIT :size + 1;
```

Expected plan after migration 3: an Index Scan on `idx_slots_doctor_id_starts_at_id`, plus a
Nested Loop Anti Join that probes `uq_appointments_slot_id_active`.

**Patient's appointments** (`GET /v1/appointments` as a patient, default sort `startsAt` asc):

```sql
SELECT a.id, a.status, a.created_at, a.cancelled_at,
       s.id AS slot_id, s.starts_at, s.ends_at,
       d.user_id AS doctor_id, d.display_name, sp.id AS specialty_id, sp.name AS specialty_name
FROM appointments a
JOIN slots s        ON s.id = a.slot_id
JOIN doctors d      ON d.user_id = s.doctor_id
JOIN specialties sp ON sp.id = d.specialty_id
WHERE a.patient_id = :patientId
  AND (:status IS NULL OR a.status = :status)
  AND (s.starts_at, a.id) > (:cursorStartsAt, :cursorId)       -- only when a cursor is given
ORDER BY s.starts_at, a.id
LIMIT :size + 1;
```

Expected plan after migration 3: an Index Scan on `idx_appointments_patient_id_status`, then
Nested Loops on the primary keys of `slots`, `doctors` and `specialties`, then a small top-N
sort (a patient has tens of rows).

These queries use explicit columns, one round trip and no N+1. `GREATEST(:from, :now)` keeps
past slots out even when the client sends a range that starts in the past (spec edge case).
