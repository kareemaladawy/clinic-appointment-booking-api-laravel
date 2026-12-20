<?php

namespace Tests\Feature;

use App\Infrastructure\Database\Ids;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Migration tests (Constitution II): up -> down -> up on an empty database, and the three-step
 * zero-downtime slug change on a populated table. Runs outside RefreshDatabase's transaction
 * and leaves a freshly migrated schema behind.
 */
final class MigrationsTest extends TestCase
{
    private const TABLES = ['users', 'refresh_tokens', 'specialties', 'doctors', 'slots', 'appointments'];

    protected function tearDown(): void
    {
        Artisan::call('migrate:fresh', ['--drop-types' => true, '--force' => true]);
        RefreshDatabaseState::$migrated = true;
        parent::tearDown();
    }

    public function test_up_down_up_on_an_empty_database(): void
    {
        Artisan::call('db:wipe', ['--drop-types' => true, '--force' => true]);

        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->assertTablesExist(true);
        $this->assertIndexExists('uq_appointments_slot_id_active');
        $this->assertIndexExists('idx_slots_doctor_id_starts_at_id');

        $this->assertSame(0, Artisan::call('migrate:rollback', ['--step' => 99, '--force' => true]));
        $this->assertTablesExist(false);
        $this->assertSame(0, (int) DB::selectOne("SELECT count(*) AS c FROM pg_type WHERE typname IN ('user_role', 'appointment_status')")->c);

        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->assertTablesExist(true);
    }

    public function test_the_slug_change_runs_in_three_steps_on_a_populated_table(): void
    {
        Artisan::call('db:wipe', ['--drop-types' => true, '--force' => true]);
        // Step 0: schema before the slug existed, with doctors in it.
        Artisan::call('migrate', ['--force' => true, '--path' => 'database/migrations/2026_12_21_000100_create_users_and_refresh_tokens.php']);
        Artisan::call('migrate', ['--force' => true, '--path' => 'database/migrations/2026_12_21_000200_create_scheduling_tables.php']);
        Artisan::call('migrate', ['--force' => true, '--path' => 'database/migrations/2026_12_21_000300_add_read_path_indexes.php']);
        $specialtyId = Ids::new();
        DB::table('specialties')->insert(['id' => $specialtyId, 'name' => 'Cardiology']);
        foreach (['Anna Lee', 'Anna Lee', 'Bob Stone', '!!!'] as $i => $name) {
            $id = Ids::new();
            DB::table('users')->insert(['id' => $id, 'email' => "d{$i}@x.test", 'password_hash' => 'x', 'role' => 'doctor']);
            DB::table('doctors')->insert(['user_id' => $id, 'specialty_id' => $specialtyId, 'display_name' => $name]);
        }

        // Step 1: nullable column.
        Artisan::call('migrate', ['--force' => true, '--path' => 'database/migrations/2026_12_21_000400_add_doctors_slug.php']);
        // Step 3 refuses to run before the backfill.
        $this->assertThrows(
            fn () => Artisan::call('migrate', ['--force' => true, '--path' => 'database/migrations/2026_12_21_000500_enforce_doctors_slug.php']),
            \RuntimeException::class,
            'doctors:backfill-slugs',
        );

        // Step 2: batched backfill (batch of 1 exercises the keyset loop), idempotent.
        $this->assertSame(0, Artisan::call('doctors:backfill-slugs', ['--batch' => 1]));
        $this->assertSame(0, Artisan::call('doctors:backfill-slugs'));
        $slugs = DB::table('doctors')->orderBy('slug')->pluck('slug')->all();
        $this->assertSame(['anna-lee', 'anna-lee-2', 'bob-stone', 'doctor'], $slugs);

        // Step 3: required and unique.
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $column = DB::selectOne("SELECT is_nullable FROM information_schema.columns WHERE table_name = 'doctors' AND column_name = 'slug'");
        $this->assertSame('NO', $column->is_nullable);
        $this->assertIndexExists('uq_doctors_slug');
    }

    private function assertTablesExist(bool $expected): void
    {
        foreach (self::TABLES as $table) {
            $exists = DB::selectOne('SELECT to_regclass(?) IS NOT NULL AS e', ['public.'.$table])->e;
            $this->assertSame($expected, (bool) $exists, $table);
        }
    }

    private function assertIndexExists(string $name): void
    {
        $this->assertNotNull(DB::selectOne('SELECT 1 AS x FROM pg_indexes WHERE indexname = ?', [$name]), $name);
    }
}
