<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Migration 5, step 3 of the zero-downtime slug change (research B11). Runs outside a
 * transaction because CREATE INDEX CONCURRENTLY cannot run inside one.
 *
 * 1. Precheck: refuse to run while any slug is NULL (run the backfill job first).
 * 2. Build the unique index CONCURRENTLY: writes keep flowing while it builds.
 * 3. Add CHECK (slug IS NOT NULL) NOT VALID: catalog-only, instant.
 * 4. VALIDATE it: scans the table under SHARE UPDATE EXCLUSIVE, which does not block writes.
 * 5. SET NOT NULL: Postgres sees the validated check and skips its own full-table scan.
 * 6. Drop the now-redundant check.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        $missing = DB::selectOne('SELECT EXISTS (SELECT 1 FROM doctors WHERE slug IS NULL) AS missing');
        if ($missing->missing) {
            throw new RuntimeException(
                'doctors.slug has NULL values: run `php artisan doctors:backfill-slugs` before this migration.',
            );
        }

        DB::statement('CREATE UNIQUE INDEX CONCURRENTLY IF NOT EXISTS uq_doctors_slug ON doctors (slug)');
        DB::statement('ALTER TABLE doctors ADD CONSTRAINT chk_doctors_slug_not_null CHECK (slug IS NOT NULL) NOT VALID');
        DB::statement('ALTER TABLE doctors VALIDATE CONSTRAINT chk_doctors_slug_not_null');
        DB::statement('ALTER TABLE doctors ALTER COLUMN slug SET NOT NULL');
        DB::statement('ALTER TABLE doctors DROP CONSTRAINT chk_doctors_slug_not_null');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE doctors ALTER COLUMN slug DROP NOT NULL');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS uq_doctors_slug');
    }
};
