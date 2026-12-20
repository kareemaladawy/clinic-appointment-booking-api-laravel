<?php

namespace App\Modules\Appointments\Services;

use App\Infrastructure\Auth\Principal;
use App\Infrastructure\Clock\Clock;
use App\Infrastructure\Constants\DbConstraint;
use App\Infrastructure\Constants\UserRole;
use App\Infrastructure\Database\Ids;
use App\Infrastructure\Database\PgError;
use App\Infrastructure\Database\Transactions;
use App\Infrastructure\Errors\AppException;
use App\Infrastructure\Errors\ErrorCode;
use App\Infrastructure\Pagination\CursorCodec;
use App\Infrastructure\Pagination\CursorPage;
use App\Modules\Appointments\Entities\AppointmentFilters;
use App\Modules\Appointments\Entities\AppointmentScope;
use App\Modules\Appointments\Entities\AppointmentView;
use App\Modules\Appointments\Entities\Rescheduled;
use App\Modules\Appointments\Repositories\AppointmentsRepository;
use App\Modules\Slots\Entities\Slot;
use App\Modules\Slots\Services\SlotsService;
use App\Modules\Users\Services\UsersService;
use App\Support\Pagination\KeysetPosition;
use App\Support\Time\IsoTime;
use Illuminate\Database\QueryException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Booking, cancellation and rescheduling (research B1). Each runs in ONE transaction under
 * READ COMMITTED, with row locks always taken in the order patient row -> appointment row ->
 * slot row (no lock cycles, so no deadlocks), and database constraints as the final authority.
 */
class AppointmentsService
{
    public function __construct(
        private readonly AppointmentsRepository $appointments,
        private readonly SlotsService $slots,
        private readonly UsersService $users,
        private readonly CursorCodec $cursors,
        private readonly Transactions $transactions,
        private readonly Clock $clock,
    ) {}

    /**
     * 1. Lock the patient row: serializes this patient's bookings, so the overlap check below
     *    cannot race with another booking by the same patient.
     * 2. Lock the slot FOR SHARE (missing or deleted => 404). Concurrent bookings of one slot all
     *    get here; the partial unique index lets exactly one insert commit.
     *
     * @throws AppException 404 SLOT_NOT_FOUND, 422 SLOT_IN_PAST, 409 PATIENT_TIME_CONFLICT, 409 SLOT_ALREADY_BOOKED
     */
    public function book(string $patientId, string $slotId): AppointmentView
    {
        $id = $this->transactions->run(function () use ($patientId, $slotId): string {
            $this->users->lockForBooking($patientId);
            $slot = $this->lockBookableSlot($slotId);
            $this->assertNoPatientOverlap($patientId, $slot, null);

            return $this->insertActive($slotId, $patientId);
        });

        return $this->get($id);
    }

    /**
     * Ownership was already checked by middleware.
     *
     * @throws AppException 404 APPOINTMENT_NOT_FOUND, 409 APPOINTMENT_NOT_ACTIVE, 409 APPOINTMENT_ALREADY_STARTED
     */
    public function cancel(string $appointmentId): AppointmentView
    {
        $this->transactions->run(function () use ($appointmentId): void {
            $appointment = $this->appointments->lockForUpdate($appointmentId)
                ?? throw new AppException(ErrorCode::APPOINTMENT_NOT_FOUND, Response::HTTP_NOT_FOUND);
            BookingRules::assertChangeable($appointment, $this->clock->now());
            $this->appointments->cancel($appointmentId, $this->clock->now());
        });

        return $this->get($appointmentId);
    }

    /**
     * Cancel the old appointment and book the new slot as one step: if any check or the insert
     * fails, the whole transaction rolls back and the original stays active (FR-026). Overlap
     * with the appointment being replaced does not count.
     *
     * @throws AppException 404, 409 and 422 codes as listed in contracts/endpoints.md
     */
    public function reschedule(string $patientId, string $appointmentId, string $newSlotId): Rescheduled
    {
        $newId = $this->transactions->run(function () use ($patientId, $appointmentId, $newSlotId): string {
            $this->users->lockForBooking($patientId);
            $old = $this->appointments->lockForUpdate($appointmentId)
                ?? throw new AppException(ErrorCode::APPOINTMENT_NOT_FOUND, Response::HTTP_NOT_FOUND);
            BookingRules::assertDifferentSlot($old, $newSlotId);
            BookingRules::assertChangeable($old, $this->clock->now());
            $slot = $this->lockBookableSlot($newSlotId);
            $this->assertNoPatientOverlap($patientId, $slot, $old->id);
            $this->appointments->cancel($old->id, $this->clock->now());

            return $this->insertActive($newSlotId, $patientId);
        });

        return new Rescheduled($this->get($appointmentId), $this->get($newId));
    }

    /** @throws AppException 404 APPOINTMENT_NOT_FOUND */
    public function get(string $appointmentId): AppointmentView
    {
        return $this->appointments->find($appointmentId)
            ?? throw new AppException(ErrorCode::APPOINTMENT_NOT_FOUND, Response::HTTP_NOT_FOUND);
    }

    /** @return CursorPage<AppointmentView> */
    public function list(AppointmentScope $scope, AppointmentFilters $filters, ?int $size, ?string $cursor): CursorPage
    {
        $page = $this->cursors->pageRequest($size, $cursor, $scope->toArray() + $filters->toArray());

        return $this->cursors->page(
            $this->appointments->list($scope, $filters, $page),
            $page,
            fn (AppointmentView $a): KeysetPosition => new KeysetPosition(IsoTime::format($a->startsAt), $a->id),
        );
    }

    /** A patient owns their bookings; a doctor owns the bookings on their slots. */
    public function isOwner(Principal $principal, string $appointmentId): bool
    {
        return match ($principal->role) {
            UserRole::Patient => $this->appointments->isOwnedByPatient($appointmentId, $principal->userId),
            UserRole::Doctor => $this->appointments->isOnDoctorSlots($appointmentId, $principal->userId),
            UserRole::Admin => true,
        };
    }

    private function lockBookableSlot(string $slotId): Slot
    {
        $slot = $this->slots->lockForBooking($slotId)
            ?? throw new AppException(ErrorCode::SLOT_NOT_FOUND, Response::HTTP_NOT_FOUND);
        BookingRules::assertSlotBookable($slot, $this->clock->now());

        return $slot;
    }

    private function assertNoPatientOverlap(string $patientId, Slot $slot, ?string $excludeAppointmentId): void
    {
        if ($this->appointments->patientHasOverlap($patientId, $slot->startsAt, $slot->endsAt, $excludeAppointmentId)) {
            throw AppException::forField(ErrorCode::PATIENT_TIME_CONFLICT, Response::HTTP_CONFLICT, BookingRules::SLOT_FIELD);
        }
    }

    private function insertActive(string $slotId, string $patientId): string
    {
        $id = Ids::new();
        try {
            $this->appointments->insertActive($id, $slotId, $patientId);
        } catch (QueryException $e) {
            if (PgError::isUniqueViolation($e, DbConstraint::APPOINTMENTS_ONE_ACTIVE_PER_SLOT)) {
                throw AppException::forField(ErrorCode::SLOT_ALREADY_BOOKED, Response::HTTP_CONFLICT, BookingRules::SLOT_FIELD);
            }
            throw $e;
        }

        return $id;
    }
}
