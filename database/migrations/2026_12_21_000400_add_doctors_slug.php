<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Migration 4, step 1 of the zero-downtime slug change (research B11): add the column as
 * nullable. This changes only the catalog, so the lock is instant. From this release on, the app
 * writes a slug for every new doctor. Existing rows are filled by
 * `php artisan doctors:backfill-slugs`, and migration 5 then makes the column required and unique.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE doctors ADD COLUMN slug varchar(120) NULL');
        DB::statement("
            ALTER TABLE doctors ADD CONSTRAINT chk_doctors_slug_format
              CHECK (slug ~ '^[a-z0-9]+(-[a-z0-9]+)*$')");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE doctors DROP COLUMN slug');
    }
};
