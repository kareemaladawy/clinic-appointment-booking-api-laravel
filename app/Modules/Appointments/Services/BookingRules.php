<?php

namespace App\Modules\Appointments\Services;

use App\Infrastructure\Errors\AppException;
use App\Infrastructure\Errors\ErrorCode;
use App\Modules\Appointments\Entities\AppointmentStatus;
use App\Modules\Appointments\Entities\LockedAppointment;
use App\Modules\Slots\Entities\Slot;
use Carbon\CarbonImmutable;
use Symfony\Component\HttpFoundation\Response;

/** Pure booking, cancel and reschedule rules; evaluated against the transaction's "now". */
final class BookingRules
{
    public const SLOT_FIELD = 'slotId';

    /** A slot that has started (or starts right now) cannot be booked. */
    public static function assertSlotBookable(Slot $slot, CarbonImmutable $now): void
    {
        if ($slot->startsAt <= $now) {
            throw AppException::forField(ErrorCode::SLOT_IN_PAST, Response::HTTP_UNPROCESSABLE_ENTITY, self::SLOT_FIELD);
        }
    }

    /** Only active appointments whose slot has not started can be cancelled or rescheduled. */
    public static function assertChangeable(LockedAppointment $appointment, CarbonImmutable $now): void
    {
        if ($appointment->status !== AppointmentStatus::Active) {
            throw new AppException(ErrorCode::APPOINTMENT_NOT_ACTIVE, Response::HTTP_CONFLICT);
        }
        if ($appointment->startsAt <= $now) {
            throw new AppException(ErrorCode::APPOINTMENT_ALREADY_STARTED, Response::HTTP_CONFLICT);
        }
    }

    /** Rescheduling to the current slot is a validation error, not a no-op. */
    public static function assertDifferentSlot(LockedAppointment $appointment, string $newSlotId): void
    {
        if ($appointment->slotId === $newSlotId) {
            throw AppException::forField(ErrorCode::RESCHEDULE_SAME_SLOT, Response::HTTP_UNPROCESSABLE_ENTITY, self::SLOT_FIELD);
        }
    }
}
