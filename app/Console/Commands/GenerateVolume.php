<?php

namespace App\Console\Commands;

use App\Infrastructure\Auth\PasswordHasher;
use App\Infrastructure\Clock\Clock;
use App\Infrastructure\Constants\UserRole;
use App\Modules\Appointments\Entities\AppointmentStatus;
use App\Support\Time\IsoTime;
use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;

/**
 * Loads the reference volume (FR-043) with server-side INSERT ... SELECT generate_series, so
 * 700k rows land in seconds. Layout is deterministic, so query plans are reproducible:
 * - 200 doctors over 10 specialties, each with 2,500 consecutive 30-minute slots;
 * - 20,000 patients sharing one precomputed hash;
 * - 200,000 appointments on slots whose index i satisfies i % 5 IN (0, 2); appointment n goes
 *   to patient n / 10, so each patient's 10 appointments are one doctor's slots and never
 *   overlap (FR-023a holds for the data). About 5% are cancelled.
 * Ids use gen_random_uuid() here only: this is bulk test data, not an app write path.
 */
final class GenerateVolume extends Command
{
    protected $signature = 'db:generate-volume
        {--doctors=200} {--slots-per-doctor=2500} {--patients=20000} {--specialties=10}
        {--force : Run even if data already exists}';

    protected $description = 'Generate reference data volume for query plans and benchmarks';

    private const BOOKED_MODULUS = 5;

    private const APPOINTMENTS_PER_PATIENT = 10;

    private const CANCELLED_EVERY = 20;

    private const VOLUME_PASSWORD = 'volume-password';

    public function handle(ConnectionInterface $db, PasswordHasher $hasher, Clock $clock): int
    {
        if (! $this->option('force') && $db->table('slots')->exists()) {
            $this->error('slots is not empty; pass --force to add volume anyway.');

            return self::FAILURE;
        }
        $doctors = (int) $this->option('doctors');
        $slotsPerDoctor = (int) $this->option('slots-per-doctor');
        $patients = (int) $this->option('patients');
        $specialties = (int) $this->option('specialties');
        // Slots start tomorrow at 00:00 UTC so they are all in the future when plans are captured.
        $start = IsoTime::format($clock->now()->startOfDay()->addDay());
        $hash = $hasher->hash(self::VOLUME_PASSWORD);
        $run = substr(md5((string) microtime(true)), 0, 8);

        $hasSlug = $db->table('information_schema.columns')
            ->where('table_name', 'doctors')
            ->where('column_name', 'slug')
            ->exists();

        $db->transaction(function () use ($db, $doctors, $slotsPerDoctor, $patients, $specialties, $start, $hash, $run, $hasSlug): void {
            $db->statement('CREATE TEMP TABLE vol_specialties ON COMMIT DROP AS
                SELECT gen_random_uuid() AS id, n FROM generate_series(1, ?) AS n', [$specialties]);
            $db->statement("INSERT INTO specialties (id, name) SELECT id, 'Volume Specialty '||?||'-'||n FROM vol_specialties", [$run]);

            $db->statement('CREATE TEMP TABLE vol_doctors ON COMMIT DROP AS
                SELECT gen_random_uuid() AS id, n FROM generate_series(1, ?) AS n', [$doctors]);
            $db->statement("INSERT INTO users (id, email, password_hash, role)
                SELECT id, 'vol-doctor-'||?||'-'||n||'@volume.local', ?, ?::user_role FROM vol_doctors",
                [$run, $hash, UserRole::Doctor->value]);
            // Before migration 4 the slug column does not exist yet; the backfill job fills it later.
            if ($hasSlug) {
                $db->statement("INSERT INTO doctors (user_id, specialty_id, display_name, slug)
                    SELECT d.id, s.id, 'Volume Doctor '||d.n, 'volume-doctor-'||?||'-'||d.n
                    FROM vol_doctors d JOIN vol_specialties s ON s.n = 1 + (d.n - 1) % ?",
                    [$run, $specialties]);
            } else {
                $db->statement("INSERT INTO doctors (user_id, specialty_id, display_name)
                    SELECT d.id, s.id, 'Volume Doctor '||d.n
                    FROM vol_doctors d JOIN vol_specialties s ON s.n = 1 + (d.n - 1) % ?",
                    [$specialties]);
            }

            $db->statement('CREATE TEMP TABLE vol_patients ON COMMIT DROP AS
                SELECT gen_random_uuid() AS id, n FROM generate_series(0, ? - 1) AS n', [$patients]);
            $db->statement("INSERT INTO users (id, email, password_hash, role)
                SELECT id, 'vol-patient-'||?||'-'||n||'@volume.local', ?, ?::user_role FROM vol_patients",
                [$run, $hash, UserRole::Patient->value]);

            $db->statement('CREATE TEMP TABLE vol_slots ON COMMIT DROP AS
                SELECT gen_random_uuid() AS id, d.id AS doctor_id, d.n AS doctor_n, i,
                       ?::timestamptz + make_interval(mins => 30 * i) AS starts_at
                FROM vol_doctors d CROSS JOIN generate_series(0, ? - 1) AS i', [$start, $slotsPerDoctor]);
            $db->statement("INSERT INTO slots (id, doctor_id, starts_at, ends_at)
                SELECT id, doctor_id, starts_at, starts_at + interval '30 minutes' FROM vol_slots");

            $db->statement('INSERT INTO appointments (id, slot_id, patient_id, status, cancelled_at)
                SELECT gen_random_uuid(), b.id, p.id,
                       CASE WHEN b.rn % ? = 0 THEN ?::appointment_status ELSE ?::appointment_status END,
                       CASE WHEN b.rn % ? = 0 THEN now() END
                FROM (SELECT s.id, row_number() OVER (ORDER BY s.doctor_n, s.i) - 1 AS rn
                      FROM vol_slots s WHERE s.i % ? IN (0, 2)) b
                JOIN vol_patients p ON p.n = (b.rn / ?) % ?',
                [
                    self::CANCELLED_EVERY, AppointmentStatus::Cancelled->value, AppointmentStatus::Active->value,
                    self::CANCELLED_EVERY, self::BOOKED_MODULUS, self::APPOINTMENTS_PER_PATIENT, $patients,
                ]);
        });
        $db->statement('ANALYZE');

        foreach (['users', 'doctors', 'slots', 'appointments'] as $table) {
            $this->line(str_pad($table, 14).number_format((int) $db->table($table)->count()));
        }

        return self::SUCCESS;
    }
}
