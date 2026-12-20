<?php

namespace App\Console\Commands;

use App\Modules\Doctors\Services\DoctorsService;
use Illuminate\Console\Command;

/**
 * Step 2 of the zero-downtime slug change: run after migration 4 and before migration 5.
 * A background job outside the migration, in short keyset batches; safe to re-run.
 */
final class BackfillDoctorSlugs extends Command
{
    protected $signature = 'doctors:backfill-slugs {--batch='.DoctorsService::SLUG_BACKFILL_BATCH_SIZE.' : Rows per transaction}';

    protected $description = 'Fill doctors.slug from display_name in batches (step 2 of 3)';

    public function handle(DoctorsService $doctors): int
    {
        $updated = $doctors->backfillSlugs(max(1, (int) $this->option('batch')));
        $this->info("Backfilled {$updated} doctor slugs.");

        return self::SUCCESS;
    }
}
