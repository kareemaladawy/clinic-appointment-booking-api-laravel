<?php

namespace App\Modules\Appointments\Repositories;

use App\Infrastructure\Pagination\PageRequest;
use App\Modules\Appointments\Entities\AppointmentFilters;
use App\Modules\Appointments\Entities\AppointmentScope;
use App\Modules\Appointments\Entities\AppointmentStatus;
use App\Modules\Appointments\Entities\AppointmentView;
use App\Modules\Appointments\Entities\LockedAppointment;
use App\Support\Pagination\Keyset;
use App\Support\Time\IsoTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;

class AppointmentsRepository
{
    private const VIEW_COLUMNS = [
        'a.id', 'a.status', 'a.created_at', 'a.cancelled_at',
        's.id AS slot_id', 's.starts_at', 's.ends_at',
        'd.user_id AS doctor_id', 'd.display_name',
        'sp.id AS specialty_id', 'sp.name AS specialty_name',
        'u.id AS patient_id', 'u.email AS patient_email',
    ];

    public function __construct(private readonly ConnectionInterface $db) {}

    /** A unique violation on uq_appointments_slot_id_active means the slot was taken. */
    public function insertActive(string $id, string $slotId, string $patientId): void
    {
        $this->db->table('appointments')->insert([
            'id' => $id,
            'slot_id' => $slotId,
            'patient_id' => $patientId,
            'status' => AppointmentStatus::Active->value,
        ]);
    }

    public function lockForUpdate(string $id): ?LockedAppointment
    {
        $row = $this->db->table('appointments AS a')
            ->join('slots AS s', 's.id', '=', 'a.slot_id')
            ->select(['a.id', 'a.patient_id', 'a.slot_id', 'a.status', 's.starts_at', 's.ends_at'])
            ->where('a.id', $id)
            ->lock('FOR UPDATE OF a')
            ->first();

        return $row === null ? null : new LockedAppointment(
            $row->id,
            $row->patient_id,
            $row->slot_id,
            AppointmentStatus::from($row->status),
            IsoTime::fromDatabase($row->starts_at),
            IsoTime::fromDatabase($row->ends_at),
        );
    }

    public function cancel(string $id, CarbonImmutable $now): void
    {
        $this->db->table('appointments')->where('id', $id)->update([
            'status' => AppointmentStatus::Cancelled->value,
            'cancelled_at' => IsoTime::format($now),
        ]);
    }

    /**
     * Does the patient hold an active appointment overlapping [startsAt, endsAt)? Half-open, so
     * touching slots don't conflict. $excludeId skips the appointment being rescheduled.
     */
    public function patientHasOverlap(string $patientId, CarbonImmutable $startsAt, CarbonImmutable $endsAt, ?string $excludeId): bool
    {
        $query = $this->db->table('appointments AS a')
            ->join('slots AS s', 's.id', '=', 'a.slot_id')
            ->where('a.patient_id', $patientId)
            ->where('a.status', AppointmentStatus::Active->value)
            ->where('s.starts_at', '<', IsoTime::format($endsAt))
            ->where('s.ends_at', '>', IsoTime::format($startsAt));
        if ($excludeId !== null) {
            $query->where('a.id', '<>', $excludeId);
        }

        return $query->exists();
    }

    public function find(string $id): ?AppointmentView
    {
        $row = $this->view()->where('a.id', $id)->first();

        return $row === null ? null : self::toView($row);
    }

    /** @return list<AppointmentView> up to size + 1 rows, ordered by (slot start, id) */
    public function list(AppointmentScope $scope, AppointmentFilters $filters, PageRequest $page): array
    {
        $direction = $filters->sort->direction();
        $query = $this->view()
            ->orderBy('s.starts_at', $direction)
            ->orderBy('a.id', $direction)
            ->limit($page->fetchLimit());

        foreach ([$scope->patientId, $filters->patientId] as $patientId) {
            if ($patientId !== null) {
                $query->where('a.patient_id', $patientId);
            }
        }
        foreach ([$scope->doctorId, $filters->doctorId] as $doctorId) {
            if ($doctorId !== null) {
                $query->where('s.doctor_id', $doctorId);
            }
        }
        if ($filters->status !== null) {
            $query->where('a.status', $filters->status->value);
        }
        if ($filters->from !== null) {
            $query->where('s.starts_at', '>=', IsoTime::format($filters->from));
        }
        if ($filters->to !== null) {
            $query->where('s.starts_at', '<', IsoTime::format($filters->to));
        }
        if ($page->after !== null) {
            $query->whereRaw(
                '(s.starts_at, a.id) '.Keyset::comparator($filters->sort->descending).' (?::timestamptz, ?::uuid)',
                [$page->after->sortValue, $page->after->id],
            );
        }

        return array_values($query->get()->map(self::toView(...))->all());
    }

    public function isOwnedByPatient(string $id, string $patientId): bool
    {
        return $this->db->table('appointments')->where('id', $id)->where('patient_id', $patientId)->exists();
    }

    public function isOnDoctorSlots(string $id, string $doctorId): bool
    {
        return $this->db->table('appointments AS a')
            ->join('slots AS s', 's.id', '=', 'a.slot_id')
            ->where('a.id', $id)
            ->where('s.doctor_id', $doctorId)
            ->exists();
    }

    private function view(): Builder
    {
        return $this->db->table('appointments AS a')
            ->join('slots AS s', 's.id', '=', 'a.slot_id')
            ->join('doctors AS d', 'd.user_id', '=', 's.doctor_id')
            ->join('specialties AS sp', 'sp.id', '=', 'd.specialty_id')
            ->join('users AS u', 'u.id', '=', 'a.patient_id')
            ->select(self::VIEW_COLUMNS);
    }

    private static function toView(object $row): AppointmentView
    {
        return new AppointmentView(
            $row->id,
            AppointmentStatus::from($row->status),
            IsoTime::fromDatabase($row->created_at),
            $row->cancelled_at === null ? null : IsoTime::fromDatabase($row->cancelled_at),
            $row->slot_id,
            IsoTime::fromDatabase($row->starts_at),
            IsoTime::fromDatabase($row->ends_at),
            $row->doctor_id,
            $row->display_name,
            $row->specialty_id,
            $row->specialty_name,
            $row->patient_id,
            $row->patient_email,
        );
    }
}
