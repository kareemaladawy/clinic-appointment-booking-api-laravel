# Adding a required column without downtime: `doctors.slug`

The goal is to give every doctor a unique, non-empty `slug` built from `display_name`, on a live
table, without blocking reads or writes and without breaking app servers during a rolling deploy.
The change takes three steps.

| Step | What | Lock | Code |
| --- | --- | --- | --- |
| 1 | `ALTER TABLE doctors ADD COLUMN slug varchar(120) NULL` plus a format check | catalog-only, instant | [migration 4](../database/migrations/2026_12_21_000400_add_doctors_slug.php) |
| 2 | Backfill slugs from `display_name` in keyset batches of 500, one short transaction per batch, adding `-2`, `-3`… on collision | row locks on one batch at a time | `php artisan doctors:backfill-slugs` ([DoctorsService::backfillSlugs](../app/Modules/Doctors/Services/DoctorsService.php)) |
| 3 | Precheck that no slug is NULL → `CREATE UNIQUE INDEX CONCURRENTLY uq_doctors_slug` → `ADD CONSTRAINT … CHECK (slug IS NOT NULL) NOT VALID` → `VALIDATE CONSTRAINT` → `SET NOT NULL` → drop the helper check | no long ACCESS EXCLUSIVE lock | [migration 5](../database/migrations/2026_12_21_000500_enforce_doctors_slug.php) (runs outside a transaction) |

From the release that ships step 1 onward, the app writes a slug for every new doctor, so the
backfill only has to cover rows that existed before that release.

## Why not one migration?

A single `ADD COLUMN slug … NOT NULL UNIQUE` with a computed backfill would:

1. **Lock the table for the whole backfill.** Adding a NOT NULL column, updating every row and
   building a unique index inside one migration transaction holds an ACCESS EXCLUSIVE lock
   throughout, which blocks every read and write of `doctors`. Because slots and appointments
   reference doctors, booking stalls too.
2. **Break the old app version during a rolling deploy.** Servers still on the previous release
   insert doctors without a slug. With `NOT NULL` already in place, those inserts fail until
   every server is upgraded.
3. **Hide a long data migration inside schema DDL.** Slug collisions need per-row logic (suffix
   `-2`, `-3`…), which belongs in a resumable, batched background job, not a migration. The
   constitution says large backfills run as background jobs, not inside migrations.

Splitting the work removes all three problems:

- Step 1 is instant.
- Step 2 runs while traffic flows. It is idempotent and resumable, since it only touches rows
  where `slug IS NULL`.
- Step 3 builds the unique index `CONCURRENTLY`. It validates the NOT NULL rule with a `NOT VALID`
  check followed by `VALIDATE`, which takes only a SHARE UPDATE EXCLUSIVE lock that doesn't block
  writes. Postgres then uses that validated check to make `SET NOT NULL` a catalog-only change
  with no table scan.

## Safety rails

- Migration 5 refuses to run while any slug is NULL and names the command to run first.
  `tests/Feature/MigrationsTest.php` checks this, and so did the volume run in
  [query-plans.md](query-plans.md).
- The backfill is tested on a populated table, including a collision (`anna-lee`, `anna-lee-2`)
  and a name with no usable characters (falls back to `doctor`).
- Every step has a `down` migration.
