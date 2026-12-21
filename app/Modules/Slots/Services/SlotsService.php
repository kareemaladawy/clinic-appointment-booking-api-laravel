<?php

namespace App\Modules\Slots\Services;

use App\Infrastructure\Clock\Clock;
use App\Infrastructure\Constants\DbConstraint;
use App\Infrastructure\Database\Ids;
use App\Infrastructure\Database\PgError;
use App\Infrastructure\Database\Transactions;
use App\Infrastructure\Errors\AppException;
use App\Infrastructure\Errors\ErrorCode;
use App\Infrastructure\Pagination\CursorCodec;
use App\Infrastructure\Pagination\CursorPage;
use App\Infrastructure\Pagination\PageRequest;
use App\Modules\Doctors\Services\DoctorsService;
use App\Modules\Slots\Entities\OwnSlot;
use App\Modules\Slots\Entities\Slot;
use App\Modules\Slots\Entities\SlotRange;
use App\Modules\Slots\Repositories\SlotsRepository;
use App\Support\Pagination\KeysetPosition;
use App\Support\Time\IsoTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Symfony\Component\HttpFoundation\Response;

class SlotsService
{
    public const STARTS_AT_FIELD = 'startsAt';

    private const LIST_SORT = 'startsAt';

    public function __construct(
        private readonly SlotsRepository $slots,
        private readonly DoctorsService $doctors,
        private readonly CursorCodec $cursors,
        private readonly Transactions $transactions,
        private readonly Clock $clock,
    ) {}

    /**
     * Shape rules (end after start, 5 min to 8 h) are checked by the request DTO; this checks the
     * time-dependent rule. Overlap is decided by the exclusion constraint, so two concurrent
     * overlapping creations can never both succeed (FR-018). The doctor row is locked first:
     * exclusion constraints check for conflicts after inserting, so two unserialized overlapping
     * inserts can wait on each other and deadlock instead of one failing cleanly (research B3).
     *
     * @throws AppException 422 SLOT_IN_PAST, 409 SLOT_OVERLAP
     */
    public function create(string $doctorId, CarbonImmutable $startsAt, CarbonImmutable $endsAt): Slot
    {
        if ($startsAt <= $this->clock->now()) {
            throw AppException::forField(ErrorCode::SLOT_IN_PAST, Response::HTTP_UNPROCESSABLE_ENTITY, self::STARTS_AT_FIELD);
        }
        try {
            // Own transaction (a savepoint when nested), so a constraint error never aborts a caller's transaction.
            return $this->transactions->run(function () use ($doctorId, $startsAt, $endsAt): Slot {
                $this->doctors->lockForSlotCreation($doctorId);

                return $this->slots->insert(Ids::new(), $doctorId, $startsAt, $endsAt);
            });
        } catch (QueryException $e) {
            if (PgError::isExclusionViolation($e, DbConstraint::SLOTS_NO_OVERLAP)) {
                throw AppException::forField(ErrorCode::SLOT_OVERLAP, Response::HTTP_CONFLICT, self::STARTS_AT_FIELD);
            }
            throw $e;
        }
    }

    /**
     * Soft delete, so cancelled booking history stays viewable. The active-booking check is a
     * separate statement AFTER the row lock: under READ COMMITTED it takes a fresh snapshot and
     * sees a booking that committed while we waited for the lock (research B1).
     *
     * @throws AppException 404 SLOT_NOT_FOUND, 409 SLOT_HAS_ACTIVE_BOOKING
     */
    public function delete(string $slotId): void
    {
        $this->transactions->run(function () use ($slotId): void {
            if ($this->slots->lockLiveForUpdate($slotId) === null) {
                throw new AppException(ErrorCode::SLOT_NOT_FOUND, Response::HTTP_NOT_FOUND);
            }
            if ($this->slots->hasActiveAppointment($slotId)) {
                throw new AppException(ErrorCode::SLOT_HAS_ACTIVE_BOOKING, Response::HTTP_CONFLICT);
            }
            $this->slots->softDelete($slotId, $this->clock->now());
        });
    }

    /**
     * Must run inside a transaction. Null => unknown or deleted slot.
     */
    public function lockForBooking(string $slotId): ?Slot
    {
        return $this->slots->lockLiveForShare($slotId);
    }

    public function isOwnedBy(string $slotId, string $doctorId): bool
    {
        return $this->slots->isLiveAndOwnedBy($slotId, $doctorId);
    }

    /**
     * Free future slots of one doctor, ordered by start. Past slots in the range are simply
     * excluded, not an error.
     *
     * @return CursorPage<Slot>
     *
     * @throws AppException 404 DOCTOR_NOT_FOUND
     */
    public function listFree(string $doctorId, CarbonImmutable $from, CarbonImmutable $to, ?int $size, ?string $cursor): CursorPage
    {
        if (! $this->doctors->exists($doctorId)) {
            throw new AppException(ErrorCode::DOCTOR_NOT_FOUND, Response::HTTP_NOT_FOUND);
        }
        $page = $this->cursors->pageRequest($size, $cursor, [
            'doctorId' => $doctorId,
            'from' => IsoTime::format($from),
            'to' => IsoTime::format($to),
            'sort' => self::LIST_SORT,
        ]);

        return $this->cursors->page(
            $this->slots->listFree($doctorId, $from, $to, $this->clock->now(), $page),
            $page,
            fn (Slot $s): KeysetPosition => self::position($s),
        );
    }

    /**
     * Slots with booking state. $scopeDoctorId comes from the caller's identity (a doctor sees
     * only their own); $doctorIdFilter is the optional query filter. Both apply (AND), so a
     * filter can only narrow the scope.
     *
     * @return CursorPage<OwnSlot>
     */
    public function listWithBookingState(?string $scopeDoctorId, ?string $doctorIdFilter, SlotRange $range, ?int $size, ?string $cursor): CursorPage
    {
        $page = $this->cursors->pageRequest($size, $cursor, [
            'scope' => $scopeDoctorId,
            'doctorId' => $doctorIdFilter,
            'from' => IsoTime::formatNullable($range->from),
            'to' => IsoTime::formatNullable($range->to),
            'sort' => self::LIST_SORT,
        ]);
        if ($scopeDoctorId !== null && $doctorIdFilter !== null && $scopeDoctorId !== $doctorIdFilter) {
            return self::emptyPage($page);
        }

        return $this->cursors->page(
            $this->slots->listWithBookingState($scopeDoctorId ?? $doctorIdFilter, $range, $page),
            $page,
            fn (OwnSlot $s): KeysetPosition => self::position($s->slot),
        );
    }

    private static function position(Slot $slot): KeysetPosition
    {
        return new KeysetPosition(IsoTime::format($slot->startsAt), $slot->id);
    }

    /** @return CursorPage<OwnSlot> */
    private static function emptyPage(PageRequest $page): CursorPage
    {
        return new CursorPage([], $page->size, false, null);
    }
}
