<?php

namespace App\Console\Commands;

use App\Infrastructure\Clock\Clock;
use App\Modules\Appointments\Entities\AppointmentStatus;
use App\Support\Time\Duration;
use App\Support\Time\IsoTime;
use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;

/**
 * Prints EXPLAIN (ANALYZE, BUFFERS) for the two canonical read queries (data-model.md §8) with
 * fixed parameters: the busiest doctor's free slots over 7 days, and the patient with the most
 * appointments. Run once before and once after the read-path index migration and paste both
 * outputs into docs/query-plans.md.
 */
final class ExplainQueries extends Command
{
    protected $signature = 'db:explain {--size=20}';

    protected $description = 'EXPLAIN ANALYZE the free-slots and my-appointments queries';

    private const FREE_SLOT_RANGE_DAYS = 7;

    public function handle(ConnectionInterface $db, Clock $clock): int
    {
        $size = (int) $this->option('size') + 1;
        $now = $clock->now();
        $active = AppointmentStatus::Active->value;
        $doctorId = $db->table('slots')->select('doctor_id')->groupBy('doctor_id')->orderByRaw('count(*) DESC')->value('doctor_id');
        $patientId = $db->table('appointments')->select('patient_id')->groupBy('patient_id')->orderByRaw('count(*) DESC')->value('patient_id');
        if ($doctorId === null || $patientId === null) {
            $this->error('No data: run php artisan db:generate-volume first.');

            return self::FAILURE;
        }

        $this->explain($db, 'Free slots', '
            SELECT s.id, s.doctor_id, s.starts_at, s.ends_at
            FROM slots s
            WHERE s.doctor_id = ? AND s.deleted_at IS NULL
              AND s.starts_at >= ? AND s.starts_at > ? AND s.starts_at < ?
              AND NOT EXISTS (SELECT 1 FROM appointments a WHERE a.slot_id = s.id AND a.status = ?)
            ORDER BY s.starts_at, s.id
            LIMIT ?', [
            $doctorId,
            IsoTime::format($now),
            IsoTime::format($now),
            IsoTime::format($now->addSeconds(Duration::days(self::FREE_SLOT_RANGE_DAYS))),
            $active,
            $size,
        ]);

        $this->explain($db, 'My appointments (patient)', '
            SELECT a.id, a.status, a.created_at, a.cancelled_at,
                   s.id AS slot_id, s.starts_at, s.ends_at,
                   d.user_id AS doctor_id, d.display_name, sp.id AS specialty_id, sp.name AS specialty_name,
                   u.id AS patient_id, u.email AS patient_email
            FROM appointments a
            JOIN slots s ON s.id = a.slot_id
            JOIN doctors d ON d.user_id = s.doctor_id
            JOIN specialties sp ON sp.id = d.specialty_id
            JOIN users u ON u.id = a.patient_id
            WHERE a.patient_id = ?
            ORDER BY s.starts_at, a.id
            LIMIT ?', [$patientId, $size]);

        return self::SUCCESS;
    }

    /** @param list<mixed> $bindings */
    private function explain(ConnectionInterface $db, string $title, string $sql, array $bindings): void
    {
        $this->line("=== {$title} ===");
        // Warm-up run so both captures compare cached plans, not cold disk reads.
        $db->select($sql, $bindings);
        foreach ($db->select('EXPLAIN (ANALYZE, BUFFERS, FORMAT TEXT) '.$sql, $bindings) as $row) {
            $this->line((string) ((array) $row)['QUERY PLAN']);
        }
        $this->newLine();
    }
}
