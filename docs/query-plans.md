# Query plans and indexes

Captured on 2026-12-20, PostgreSQL 18.7 (Docker, `postgres:18-alpine`), on a Windows 10
developer machine. Raw output:
[before](query-plans/before-index-migration.txt) ·
[after](query-plans/after-index-migration.txt).

## Method

1. Fresh database `clinic_volume`, migrated **up to migration 2**: tables and integrity
   constraints only, no read-path indexes.
2. `php artisan db:generate-volume`: 200 doctors, 20,000 patients, **500,000 slots** (2,500 per
   doctor, 30 minutes each, all in the future) and **200,000 appointments** (about 5% cancelled),
   then `ANALYZE`.
3. `php artisan db:explain`: `EXPLAIN (ANALYZE, BUFFERS)` of the two canonical queries with fixed
   parameters. Free slots uses the busiest doctor over a 7-day window, page size 20 (`LIMIT 21`).
   My appointments uses the patient with the most appointments, page size 20. Each query runs
   once to warm the cache before the measured run.
4. Applied migration 3 (`add_read_path_indexes`), then migration 4, the slug backfill job and
   migration 5, then `ANALYZE` and `db:explain` again.

Table sizes: `slots` 40 MB, `appointments` 18 MB.

## Results

| Query | Before (migration 2) | After (migration 3) | Speed-up |
| --- | --- | --- | --- |
| Free slots (`GET /v1/doctors/{id}/slots`) | 9.52 ms, 2,704 buffers | **0.30 ms**, 140 buffers | **31×** |
| My appointments (`GET /v1/appointments` as a patient) | 18.77 ms, 2,377 buffers | **0.88 ms**, 97 buffers | **21×** |

### Free slots

```sql
SELECT s.id, s.doctor_id, s.starts_at, s.ends_at
FROM slots s
WHERE s.doctor_id = :doctor AND s.deleted_at IS NULL
  AND s.starts_at >= :from AND s.starts_at > :now AND s.starts_at < :to
  AND NOT EXISTS (SELECT 1 FROM appointments a WHERE a.slot_id = s.id AND a.status = 'active')
ORDER BY s.starts_at, s.id
LIMIT 21;
```

**Before:** a Parallel Bitmap Heap Scan driven by `ex_slots_doctor_id_period`, the GiST index
behind the overlap exclusion constraint. It can match `doctor_id` but not the time range or the
order, so it fetches all 2,500 of the doctor's slots (2,500 heap blocks), filters out 2,181 by
time, then sorts. Even without migration 3 there is no full table scan, because the integrity
index happens to cover the doctor.

```
-> Parallel Bitmap Heap Scan on slots s ... rows=159.50 loops=2
     Filter: ((starts_at >= ...) AND (starts_at > ...) AND (starts_at < ...))
     Rows Removed by Filter: 1090
     -> Bitmap Index Scan on ex_slots_doctor_id_period ... rows=2500.00
Execution Time: 9.519 ms
```

**After:** an **Index Scan on `idx_slots_doctor_id_starts_at_id`** with the whole predicate as
the index condition, already in `ORDER BY` order. There is no sort, and the scan stops after
34 rows (21 free plus 13 booked). The anti-join probes `uq_appointments_slot_id_active` as an
index-only scan.

```
-> Nested Loop Anti Join ... rows=21.00
   -> Index Scan using idx_slots_doctor_id_starts_at_id on slots s ... rows=34.00
        Index Cond: ((doctor_id = ...) AND (starts_at >= ...) AND (starts_at > ...) AND (starts_at < ...))
   -> Index Only Scan using uq_appointments_slot_id_active on appointments a ... Heap Fetches: 0
Execution Time: 0.304 ms
```

### My appointments

**Before:** a **Parallel Seq Scan on `appointments`** reads all 200,000 rows to find one
patient's 10 (`Rows Removed by Filter: 99995` per worker), then joins by primary keys.

**After:** a **Bitmap Index Scan on `idx_appointments_patient_id_status`** finds the 10 rows in
3 buffers, then nested loops on `pk_slots`, `pk_doctors` and `pk_specialties`, with a 10-row
top-N sort. A patient has tens of appointments, so sorting after the lookup is cheaper than
indexing the slot start time on `appointments`, which would mean copying it there and breaking
3NF.

## Indexes and what they cost

| Index | Serves | Size at volume |
| --- | --- | --- |
| `idx_slots_doctor_id_starts_at_id (doctor_id, starts_at, id)` | free slots, a doctor's own slots, FK on `slots.doctor_id` | 28 MB |
| `idx_appointments_patient_id_status (patient_id, status)` | patient's list, patient time-conflict `EXISTS`, FK | 2.5 MB |
| `idx_appointments_slot_id (slot_id)` | doctor/admin lists (all statuses), FK | 6.0 MB |
| `idx_doctors_specialty_id_display_name_user_id` | doctor list by specialty in keyset order, FK | 40 kB |
| `uq_appointments_slot_id_active` (partial, migration 2) | no double booking, free-slot anti-join | 8.1 MB |
| `ex_slots_doctor_id_period` (GiST, migration 2) | no overlapping slots | 65 MB |

**What indexes cost.** Every index is extra storage: the four read-path indexes add about
37 MB to 58 MB of table data, and the GiST exclusion index alone is larger than the `slots`
table. Every index also makes writes slower, because each `INSERT` into `slots` now updates
three B-trees and one GiST tree, and each booking updates three indexes on `appointments`. The
bookings still stay far inside the 200 ms budget, since they are single-row writes. Indexes also
add vacuum and planner work, so each one here maps to a named query, and none exists "just in
case".

**The uniqueness rule is index-backed.** `uq_appointments_slot_id_active` *is* the index, so the
rule costs one B-tree probe per booking, and the free-slot anti-join reuses it as an index-only
scan with `Heap Fetches: 0`.

## Considered and rejected

- **Partial `slots (doctor_id, starts_at) WHERE deleted_at IS NULL`.** It would be slightly
  smaller, but it can't serve as the FK index for `slots.doctor_id`, because FK checks also
  touch deleted rows. The full index is needed anyway, and soft-deleted rows are rare enough that
  the `Filter: (deleted_at IS NULL)` step costs almost nothing.
- **A global `slots (starts_at)` index** for the admin's unfiltered "all appointments by date"
  list. Admin reads are rare, and the planner can walk `idx_appointments_slot_id` instead. It
  would add about 11 MB and slow every slot insert, so it is deferred until that query misses
  its budget.

## Reproduce

```bash
docker compose exec postgres psql -U clinic -d clinic -c "CREATE DATABASE clinic_volume"
export DB_URL=postgres://clinic:clinic@127.0.0.1:55432/clinic_volume
php artisan migrate --path=database/migrations/2026_12_21_000100_create_users_and_refresh_tokens.php
php artisan migrate --path=database/migrations/2026_12_21_000200_create_scheduling_tables.php
php artisan db:generate-volume && php artisan db:explain       # before
php artisan migrate --path=database/migrations/2026_12_21_000300_add_read_path_indexes.php
php artisan migrate --path=database/migrations/2026_12_21_000400_add_doctors_slug.php
php artisan doctors:backfill-slugs && php artisan migrate        # step 2 and 3 of the slug change
php artisan db:explain                                           # after
```
