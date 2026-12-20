<?php

namespace App\Modules\Slots\Repositories;

use App\Infrastructure\Pagination\PageRequest;
use App\Modules\Appointments\Entities\AppointmentStatus;
use App\Modules\Slots\Entities\OwnSlot;
use App\Modules\Slots\Entities\Slot;
use App\Modules\Slots\Entities\SlotRange;
use App\Support\Time\IsoTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;

class SlotsRepository
{
    private const SLOT_COLUMNS = ['s.id', 's.doctor_id', 's.starts_at', 's.ends_at'];

    public function __construct(private readonly ConnectionInterface $db) {}

    public function insert(string $id, string $doctorId, CarbonImmutable $startsAt, CarbonImmutable $endsAt): Slot
    {
        $this->db->table('slots')->insert([
            'id' => $id,
            'doctor_id' => $doctorId,
            'starts_at' => IsoTime::format($startsAt),
            'ends_at' => IsoTime::format($endsAt),
        ]);

        return new Slot($id, $doctorId, $startsAt, $endsAt);
    }

    /** FOR UPDATE: used by deletion; conflicts with bookings' FOR SHARE (research B1). */
    public function lockLiveForUpdate(string $id): ?Slot
    {
        $row = $this->live()->where('s.id', $id)->lockForUpdate()->first();

        return $row === null ? null : self::toSlot($row);
    }

    /** FOR SHARE: bookings don't block each other here; the partial unique index settles the race. */
    public function lockLiveForShare(string $id): ?Slot
    {
        $row = $this->live()->where('s.id', $id)->sharedLock()->first();

        return $row === null ? null : self::toSlot($row);
    }

    public function hasActiveAppointment(string $slotId): bool
    {
        return $this->db->table('appointments')
            ->where('slot_id', $slotId)
            ->where('status', AppointmentStatus::Active->value)
            ->exists();
    }

    public function softDelete(string $id, CarbonImmutable $now): void
    {
        $this->db->table('slots')->where('id', $id)->update(['deleted_at' => IsoTime::format($now)]);
    }

    public function isLiveAndOwnedBy(string $slotId, string $doctorId): bool
    {
        return $this->db->table('slots')
            ->where('id', $slotId)
            ->where('doctor_id', $doctorId)
            ->whereNull('deleted_at')
            ->exists();
    }

    /**
     * Free slots: live, starting after $now and inside [from, to), with no active appointment
     * (data-model.md §8). Served by idx_slots_doctor_id_starts_at_id plus an anti-join probing
     * uq_appointments_slot_id_active.
     *
     * @return list<Slot> up to size + 1 rows, ordered by (starts_at, id)
     */
    public function listFree(string $doctorId, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $now, PageRequest $page): array
    {
        $query = $this->live()
            ->where('s.doctor_id', $doctorId)
            ->where('s.starts_at', '>=', IsoTime::format($from))
            ->where('s.starts_at', '>', IsoTime::format($now))
            ->where('s.starts_at', '<', IsoTime::format($to))
            ->whereNotExists(fn (Builder $sub) => $sub->selectRaw('1')
                ->from('appointments AS a')
                ->whereColumn('a.slot_id', 's.id')
                ->where('a.status', AppointmentStatus::Active->value))
            ->orderBy('s.starts_at')
            ->orderBy('s.id')
            ->limit($page->fetchLimit());
        self::applyAfter($query, $page);

        return array_values($query->get()->map(self::toSlot(...))->all());
    }

    /**
     * A doctor's (or every doctor's, for admins) live slots with booking state, past ones included.
     *
     * @return list<OwnSlot> up to size + 1 rows, ordered by (starts_at, id)
     */
    public function listWithBookingState(?string $doctorId, SlotRange $range, PageRequest $page): array
    {
        $query = $this->live()
            ->leftJoin('appointments AS a', function ($join): void {
                $join->on('a.slot_id', '=', 's.id')->where('a.status', '=', AppointmentStatus::Active->value);
            })
            ->addSelect('a.id AS appointment_id')
            ->orderBy('s.starts_at')
            ->orderBy('s.id')
            ->limit($page->fetchLimit());
        if ($doctorId !== null) {
            $query->where('s.doctor_id', $doctorId);
        }
        if ($range->from !== null) {
            $query->where('s.starts_at', '>=', IsoTime::format($range->from));
        }
        if ($range->to !== null) {
            $query->where('s.starts_at', '<', IsoTime::format($range->to));
        }
        self::applyAfter($query, $page);

        return array_values($query->get()->map(
            fn (object $r): OwnSlot => new OwnSlot(self::toSlot($r), $r->appointment_id),
        )->all());
    }

    private function live(): Builder
    {
        return $this->db->table('slots AS s')->select(self::SLOT_COLUMNS)->whereNull('s.deleted_at');
    }

    private static function applyAfter(Builder $query, PageRequest $page): void
    {
        if ($page->after !== null) {
            $query->whereRaw('(s.starts_at, s.id) > (?::timestamptz, ?::uuid)', [$page->after->sortValue, $page->after->id]);
        }
    }

    private static function toSlot(object $row): Slot
    {
        return new Slot(
            $row->id,
            $row->doctor_id,
            IsoTime::fromDatabase($row->starts_at),
            IsoTime::fromDatabase($row->ends_at),
        );
    }
}
